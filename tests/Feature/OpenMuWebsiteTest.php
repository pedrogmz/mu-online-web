<?php

namespace Tests\Feature;

use App\AccountCredentials\AccountCredentialStatus;
use App\AccountRegistration\AccountRegistrationStatus;
use App\Auth\GameAccount;
use App\Game\Contracts\GameServerStatus;
use App\Game\Contracts\RealmReadRepository;
use App\Game\OpenMu\OpenMuEvent;
use App\Game\Versions\Contracts\GameVersionProfile;
use App\Models\AccountCredentialOperation;
use App\Models\AccountRegistrationOperation;
use App\Models\Administrator;
use App\Models\NewsPost;
use App\Models\WebsiteSetting;
use App\Modules\ModuleManager;
use App\Providers\AppServiceProvider;
use App\Website\WebsiteSettingsManager;
use Database\Seeders\ContentPageSeeder;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Exercises the OpenMU profile through real website requests against a fake OpenMU API.
 */
final class OpenMuWebsiteTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const string API_URL = 'http://openmu.test:8080/api/website';

    private const string API_KEY = 'test-website-key';

    private const string BLOOD_CASTLE_ID = '95e68c14-ad87-4b3c-af46-45b8f1c3bc2a';

    private const string TICKET_KEY = 'test-ticket-key';

    private const string CLIENT_ORIGIN = 'https://play.example.test';

    private const string TICKET_URL = 'http://openmu.test:8080/api/accounts/Owner/login-tickets';

    /**
     * Selects the OpenMU bundle and forbids every request that no test faked.
     */
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('game.profile.key', 'openmu_season_6');
        config()->set('game.event_profile', 'openmu_season_6');
        config()->set('game.data_source', 'api');
        config()->set('game.writes_enabled', true);
        config()->set('services.recaptcha.enabled', false);
        config()->set('cors.allowed_origins', [self::CLIENT_ORIGIN]);
        config()->set('services.openmu', [
            'url' => 'http://openmu.test:8080/',
            'website_key' => self::API_KEY,
            'login_ticket_key' => self::TICKET_KEY,
            'client_origin' => self::CLIENT_ORIGIN,
            'timeout_seconds' => 5,
        ]);
        // The application booted with the default profile, whose adapters would hide a missing OpenMU binding.
        foreach (array_keys($this->app->make(GameVersionProfile::class)->repositoryBindings()) as $contract) {
            $this->app->offsetUnset($contract);
        }

        $this->app->forgetInstance(GameVersionProfile::class);
        $this->app->forgetInstance(ModuleManager::class);
        $this->app->forgetInstance(RealmReadRepository::class);
        $this->app->forgetInstance(GameServerStatus::class);

        (new AppServiceProvider($this->app))->register();

        Cache::flush();
        Http::preventStrayRequests();
    }

    /**
     * Signs in with the name OpenMU returns and restores that account on the next request.
     */
    public function test_login_keeps_the_openmu_account_in_the_session(): void
    {
        $this->fakeApi(['login' => Http::response(['loginName' => 'Owner', 'state' => 'Normal', 'characters' => []])]);

        $this->login('owner', 'a-longer-password')->assertRedirect(route('account.dashboard'));

        Http::assertSent(static fn (Request $request): bool => $request->url() === self::API_URL.'/login'
            && $request->hasHeader('X-Api-Key', self::API_KEY)
            && $request->data() === ['loginName' => 'owner', 'password' => 'a-longer-password']);

        Auth::forgetGuards();
        $this->get('/account')
            ->assertOk()
            ->assertViewIs('account.overview')
            ->assertSee('Owner');
        $this->assertStringNotContainsString('a-longer-password', serialize(session()->all()));
    }

    /**
     * Shows the same message for a wrong password and for a banned account.
     *
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('refusedLogins')]
    public function test_refused_credentials_do_not_sign_in(array $body, int $status): void
    {
        $this->fakeApi(['login' => Http::response($body, $status)]);

        $this->login('owner', 'password')->assertSessionHasErrors(['username' => __('ui.auth.failed')]);

        $this->assertGuest('web');
    }

    /**
     * Returns the answers that refuse one player.
     *
     * @return array<string, array{array<string, mixed>, int}>
     */
    public static function refusedLogins(): array
    {
        return [
            'wrong password' => [['status' => 'Failed'], 401],
            'banned' => [['loginName' => 'owner', 'state' => 'Banned'], 200],
            'temporarily banned' => [['loginName' => 'owner', 'state' => 'TemporarilyBanned'], 200],
        ];
    }

    /**
     * Never blames the player's password for a broken API or a rejected API key.
     */
    #[DataProvider('brokenAnswers')]
    public function test_api_failure_is_reported_as_unavailable(int $status): void
    {
        $this->fakeApi(['login' => Http::response('', $status)]);

        $this->login('owner', 'password')->assertSessionHasErrors(['username' => __('ui.auth.unavailable')]);

        $this->assertGuest('web');
    }

    /**
     * Returns the HTTP statuses that say nothing about the credentials.
     *
     * @return array<string, array{int}>
     */
    public static function brokenAnswers(): array
    {
        return [
            'rejected key' => [401],
            'missing permission' => [403],
            'server error' => [500],
            'success without an account' => [200],
        ];
    }

    /**
     * Reports an unreachable API and an unconfigured one the same way.
     */
    public function test_unreachable_or_unconfigured_api_is_reported_as_unavailable(): void
    {
        $this->fakeApi(['login' => Http::failedConnection()]);
        $this->login('owner', 'password')->assertSessionHasErrors(['username' => __('ui.auth.unavailable')]);

        config()->set('services.openmu.website_key', null);
        $this->login('owner', 'password')->assertSessionHasErrors(['username' => __('ui.auth.unavailable')]);

        Http::assertSentCount(1);
    }

    /**
     * Tells the player how long OpenMU keeps the account locked.
     */
    public function test_locked_account_shows_the_remaining_minutes(): void
    {
        $this->fakeApi(['login' => Http::response(['status' => 'LockedOut'], 429, ['Retry-After' => '61'])]);

        $this->login('owner', 'password')
            ->assertSessionHasErrors(['username' => __('ui.auth.locked', ['minutes' => 2])]);
    }

    /**
     * Creates and audits an account without a game database or an email check.
     */
    public function test_registration_creates_the_account_through_the_api(): void
    {
        $this->fakeApi(['accounts' => Http::response(null, 201)]);

        $this->register('NewPlayer', 'a-longer-password')
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', __('ui.registration.completed'));

        Http::assertSent(static fn (Request $request): bool => $request->url() === self::API_URL.'/accounts'
            && $request->data() === [
                'loginName' => 'NewPlayer',
                'password' => 'a-longer-password',
                'eMail' => 'player@example.test',
            ]);
        $operation = AccountRegistrationOperation::query()->sole();
        $this->assertSame(AccountRegistrationStatus::Completed, $operation->status);
        $this->assertStringNotContainsString('a-longer-password', $operation->toJson());
    }

    /**
     * Explains a taken name on the form.
     */
    public function test_registration_reports_a_taken_name(): void
    {
        $this->fakeApi(['accounts' => Http::response('', 409)]);

        $this->register('NewPlayer', 'password')
            ->assertSessionHasErrors(['username' => __('ui.registration.account_exists')]);

        $this->assertNotSame(
            AccountRegistrationStatus::Completed,
            AccountRegistrationOperation::query()->sole()->status,
        );
    }

    /**
     * Never reports success when OpenMU did not confirm the account.
     */
    public function test_registration_is_unavailable_while_the_api_fails(): void
    {
        $this->fakeApi(['accounts' => Http::response('', 500)]);

        $this->register('NewPlayer', 'password')->assertServiceUnavailable();

        $this->assertNotSame(
            AccountRegistrationStatus::Completed,
            AccountRegistrationOperation::query()->sole()->status,
        );
    }

    /**
     * Rejects a password the game client cannot send before calling OpenMU.
     */
    public function test_registration_rejects_a_password_over_twenty_characters(): void
    {
        $this->register('NewPlayer', str_repeat('a', 21))->assertSessionHasErrors('password');

        Http::assertNothingSent();
    }

    /**
     * Keeps the write switch effective for accounts created through the API.
     */
    public function test_registration_respects_disabled_writes(): void
    {
        config()->set('game.writes_enabled', false);

        $this->register('NewPlayer', 'password')->assertServiceUnavailable();

        Http::assertNothingSent();
    }

    /**
     * Issues a ticket for the session's own account and ignores a name in the request.
     */
    public function test_game_client_receives_a_ticket_for_the_signed_in_account(): void
    {
        Http::fake([self::TICKET_URL => Http::response(['token' => 'one-time', 'expiresAt' => '2026-12-28T20:00:00Z'], 201)]);

        $this->actingAs($this->account())
            ->post('/game/ticket', ['username' => 'Victim'], ['Origin' => self::CLIENT_ORIGIN])
            ->assertCreated()
            ->assertExactJson(['token' => 'one-time', 'expiresAt' => '2026-12-28T20:00:00Z'])
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Access-Control-Allow-Origin', self::CLIENT_ORIGIN)
            ->assertHeader('Access-Control-Allow-Credentials', 'true');

        Http::assertSentCount(1);
        Http::assertSent(static fn (Request $request): bool => $request->url() === self::TICKET_URL
            && $request->hasHeader('X-Api-Key', self::TICKET_KEY));
    }

    /**
     * Answers a guest with a readable 401 instead of a redirect the game cannot follow.
     */
    public function test_ticket_requires_a_website_session(): void
    {
        $this->post('/game/ticket', [], ['Origin' => self::CLIENT_ORIGIN])
            ->assertUnauthorized()
            ->assertHeader('Access-Control-Allow-Origin', self::CLIENT_ORIGIN);

        Http::assertNothingSent();
    }

    /**
     * Refuses every page other than the configured game client.
     */
    #[DataProvider('foreignOrigins')]
    public function test_ticket_is_refused_for_another_origin(?string $origin, string $clientOrigin): void
    {
        config()->set('services.openmu.client_origin', $clientOrigin);

        $this->actingAs($this->account())
            ->post('/game/ticket', [], $origin === null ? [] : ['Origin' => $origin])
            ->assertForbidden();

        Http::assertNothingSent();
    }

    /**
     * Returns origins that must not receive a ticket, with the configured client origin.
     *
     * @return array<string, array{string|null, string}>
     */
    public static function foreignOrigins(): array
    {
        return [
            'missing' => [null, self::CLIENT_ORIGIN],
            'sibling subdomain' => ['https://other.example.test', self::CLIENT_ORIGIN],
            'lookalike' => ['https://play.example.test.evil.test', self::CLIENT_ORIGIN],
            'insecure scheme' => ['http://play.example.test', self::CLIENT_ORIGIN],
            'client not configured' => ['https://play.example.test', ''],
        ];
    }

    /**
     * Tells the game apart whether to wait or to report an outage.
     */
    #[DataProvider('failedTickets')]
    public function test_failed_ticket_has_a_distinct_status(int $apiStatus, int $expectedStatus): void
    {
        Http::fake([self::TICKET_URL => Http::response('', $apiStatus)]);

        $this->actingAs($this->account())
            ->post('/game/ticket', [], ['Origin' => self::CLIENT_ORIGIN])
            ->assertStatus($expectedStatus)
            ->assertHeader('Content-Type', 'application/json');
    }

    /**
     * Returns OpenMU answers and the status the game client sees.
     *
     * @return array<string, array{int, int}>
     */
    public static function failedTickets(): array
    {
        return [
            'too many tickets' => [429, 429],
            'rejected key' => [401, 503],
            'unknown account' => [404, 503],
            'server error' => [500, 503],
            'success without a token' => [201, 503],
        ];
    }

    /**
     * Stops a client that keeps asking before it reaches OpenMU.
     */
    public function test_ticket_requests_are_limited_per_account(): void
    {
        Http::fake([self::TICKET_URL => Http::response(['token' => 'one-time', 'expiresAt' => '2026-12-28T20:00:00Z'], 201)]);
        $this->actingAs($this->account());

        // A foreign page must not spend the player's allowance.
        $this->post('/game/ticket', [], ['Origin' => 'https://other.example.test'])->assertForbidden();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('/game/ticket', [], ['Origin' => self::CLIENT_ORIGIN])->assertCreated();
        }

        $this->post('/game/ticket', [], ['Origin' => self::CLIENT_ORIGIN])
            ->assertTooManyRequests()
            ->assertHeader('Retry-After');
        Http::assertSentCount(5);
    }

    /**
     * Shows live population and never the fixture's invented totals or players.
     */
    public function test_public_pages_show_only_real_openmu_data(): void
    {
        $this->fakeApi(['status' => Http::response([
            'players' => 7,
            'servers' => [
                ['id' => 0, 'name' => 'One', 'isOnline' => true, 'players' => 7, 'maximumPlayers' => 300],
                ['id' => 1, 'name' => 'Two', 'isOnline' => false, 'players' => 0, 'maximumPlayers' => 500],
            ],
        ]), 'ranking*' => Http::response([]), 'events' => Http::response([])]);

        $server = $this->get('/')->assertOk()->viewData('server');
        $this->assertSame(7, $server['online']);
        $this->assertNull($server['accounts']);
        $this->get('/rankings')->assertOk();
        $this->get('/events')->assertOk();
        $this->get('/login')->assertOk()->assertSee('maxlength="20"', false);
        $this->get('/register')->assertOk()->assertSee('maxlength="20"', false)->assertSee('—');

        // One request per kind of data: the pages share the answers.
        Http::assertSentCount(3);
    }

    /**
     * Keeps every theme usable while OpenMU is unreachable.
     */
    #[DataProvider('themes')]
    public function test_pages_survive_an_unreachable_api(string $theme): void
    {
        $settings = $this->app->make(WebsiteSettingsManager::class);
        WebsiteSetting::query()->updateOrCreate(['id' => 1], ['theme_slug' => $theme]);
        $settings->forget();
        $this->fakeApi(['*' => Http::failedConnection()]);

        $this->get('/')->assertOk();
        $this->get('/login')->assertOk()->assertSee(__('ui.auth.server_offline'));
        $this->get('/events')->assertOk()->assertSee(__('ui.events.empty'));
        $this->get('/rankings')->assertStatus(503);
        $this->getJson('/rankings/data')->assertStatus(503);
        $this->get('/characters/Hero')->assertStatus(503);
        $this->actingAs($this->account())->get('/account')->assertOk()->assertSee('Owner');
    }

    /**
     * Waits for one timeout at most, however many blocks of a page need OpenMU.
     */
    public function test_a_page_tries_an_unreachable_api_only_once(): void
    {
        $this->fakeApi(['*' => Http::failedConnection()]);

        $this->get('/')->assertOk();

        Http::assertSentCount(1);
    }

    /**
     * Skips the scheduled tasks that need game data OpenMU does not offer.
     */
    public function test_scheduled_tasks_without_an_adapter_are_skipped(): void
    {
        $dueCommands = collect($this->app->make(Schedule::class)->events())
            ->filter(fn (Event $event): bool => $event->filtersPass($this->app))
            ->map(fn (Event $event): string => Str::afterLast((string) $event->command, ' '))
            ->values()
            ->all();

        $this->assertSame(['invites:settle'], $dueCommands);
    }

    /**
     * Keeps a deleted legal page deleted when a deployment seeds the pages again.
     */
    public function test_seeding_again_keeps_deleted_pages_deleted(): void
    {
        $this->seed(ContentPageSeeder::class);
        NewsPost::query()->where('slug', 'cookies')->firstOrFail()->delete();

        $this->seed(ContentPageSeeder::class);

        $this->assertFalse(NewsPost::query()->where('slug', 'cookies')->exists());
        $this->assertTrue(NewsPost::query()->where('slug', 'terms-of-use')->exists());
    }

    /**
     * Returns every bundled theme.
     *
     * @return array<string, array{string}>
     */
    public static function themes(): array
    {
        return [
            'muonline' => ['muonline'],
            'aether' => ['aether'],
            'devias' => ['devias'],
            'noria' => ['noria'],
        ];
    }

    /**
     * Builds the controller of every allowed route, so none needs a game database adapter.
     */
    public function test_every_allowed_route_can_build_its_controller(): void
    {
        $capabilities = $this->app->make(GameVersionProfile::class)->capabilities();
        $builtControllers = 0;

        foreach (Route::getRoutes() as $route) {
            if ($route->getControllerClass() === null || ! $capabilities->allowsRoute($route->getName() ?? '')) {
                continue;
            }

            $this->assertIsObject($route->getController());
            $builtControllers++;
        }

        $this->assertGreaterThan(20, $builtControllers);
    }

    /**
     * Hides features that have no OpenMU adapter instead of failing on them.
     */
    #[DataProvider('unsupportedPages')]
    public function test_features_without_an_adapter_are_not_found(string $path): void
    {
        $this->actingAs($this->account())->get($path)->assertNotFound();
    }

    /**
     * Returns pages that need game data this profile cannot read.
     *
     * @return array<string, array{string}>
     */
    public static function unsupportedPages(): array
    {
        return [
            'market' => ['/market'],
            'shop' => ['/shop'],
            'guild' => ['/guilds/Kryon'],
            'hall of fame' => ['/rankings/hall-of-fame'],
            'recovery' => ['/forgot-password'],
        ];
    }

    /**
     * Opens the administrator overview with unknown totals.
     */
    public function test_administrator_overview_opens_without_a_game_database(): void
    {
        $this->fakeApi(['status' => Http::response(['players' => 0, 'servers' => []])]);

        $this->actingAs(Administrator::factory()->create(), 'admin')
            ->get('/admin')
            ->assertOk();
    }

    /**
     * Ranks the OpenMU characters without inventing the values OpenMU does not publish.
     */
    #[DataProvider('themes')]
    public function test_home_shows_the_best_characters_in_every_theme(string $theme): void
    {
        WebsiteSetting::query()->updateOrCreate(['id' => 1], ['theme_slug' => $theme]);
        $this->app->make(WebsiteSettingsManager::class)->forget();
        $this->fakeApi([
            'status' => Http::response(['players' => 0, 'servers' => []]),
            'ranking*' => Http::response([$this->ranked('Lancer', 'Shining Lancer'), $this->ranked('Knight', 'Dark Knight')]),
            'events' => Http::response([$this->serverEvents([self::BLOOD_CASTLE_ID => '+30 minutes'])]),
        ]);

        $this->get('/')
            ->assertOk()
            ->assertSeeInOrder(['Lancer', 'Knight'])
            ->assertSee('Blood Castle')
            ->assertDontSee(__('ui.home.top_guilds'))
            ->assertDontSee('>'.__('ui.home.grand').'<', false);
    }

    /**
     * Searches and pages the hundred ranked characters that one cached request returned.
     */
    public function test_ranking_searches_and_pages_the_openmu_characters(): void
    {
        $this->fakeApi(['ranking*' => Http::response([
            $this->ranked('Alpha', 'Grand Master', masterLevel: 50, resets: 9),
            $this->ranked('Bravo', 'Dark Knight'),
            $this->ranked('Alphonse', 'Renamed Class'),
        ])]);

        $this->getJson('/rankings/data?per_page=2&page=2')
            ->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('items.0.rank', 3)
            ->assertJsonPath('items.0.class', 'Renamed Class');
        $this->getJson('/rankings/data?search=alph&online=1')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('items.0.name', 'Alpha')
            ->assertJsonPath('items.0.class_abbreviation', 'GM')
            ->assertJsonPath('items.0.displayLevel', 450)
            ->assertJsonPath('items.0.resets', 9)
            ->assertJsonPath('items.0.grand_resets', null)
            ->assertJsonPath('items.0.pk_level', null)
            ->assertJsonPath('items.0.online', null);

        Http::assertSentCount(1);
        Http::assertSent(static fn (Request $request): bool => $request->url() === self::API_URL.'/ranking?count=100');
    }

    /**
     * Filters by class line with the class numbers of OpenMU, which differ from other servers.
     */
    #[DataProvider('classFilters')]
    public function test_class_filter_uses_the_openmu_class_number(string $filter, int $classNumber): void
    {
        $this->fakeApi(['ranking*' => Http::response([])]);

        $this->getJson('/rankings/data?class='.$filter)->assertOk()->assertJsonPath('class_filter', $filter);

        Http::assertSent(static fn (Request $request): bool => $request->url() === self::API_URL.'/ranking?count=100&class='.$classNumber);
    }

    /**
     * Returns class filters with their OpenMU numbers.
     *
     * @return array<string, array{string, int}>
     */
    public static function classFilters(): array
    {
        return [
            'Dark Wizard' => ['dw', 0],
            'Fairy Elf' => ['fe', 8],
            'Rage Fighter' => ['rf', 24],
            'Rune Wizard' => ['rw', 32],
            'Illusion Knight' => ['ik', 36],
        ];
    }

    /**
     * Offers only the boards and one filter per class line that OpenMU can answer.
     */
    public function test_ranking_page_offers_only_the_available_boards(): void
    {
        $this->fakeApi(['ranking*' => Http::response([])]);

        $response = $this->get('/rankings')
            ->assertOk()
            ->assertSee(__('ui.rankings.heading_players'))
            ->assertDontSee(__('ui.rankings.online_only'));

        $this->assertSame(['overall', 'events'], array_keys($response->viewData('rankingBoards')));
        $this->assertSame(
            ['dw', 'dk', 'fe', 'mg', 'dl', 'su', 'rf', 'gl', 'rw', 'ik'],
            array_column($response->viewData('classFilters'), 'value'),
        );
        $this->assertSame(
            ['bc', 'ds', 'cc', 'it'],
            array_column($response->viewData('eventRankingEvents'), 'value'),
        );
        $this->getJson('/rankings/data?board=pk')->assertUnprocessable();
        $this->getJson('/rankings/data?board=events&event=quiz')->assertUnprocessable();
    }

    /**
     * Reads the leaderboard of the chosen event and level.
     */
    public function test_event_ranking_reads_the_mini_game_leaderboard(): void
    {
        $this->fakeApi(['minigames/ranking*' => Http::response(['level' => 7, 'entries' => [[
            'rank' => 1, 'characterName' => 'Alpha', 'className' => 'Duel Master',
            'totalScore' => 5000, 'bestScore' => 900, 'gameCount' => 12,
        ]]])]);

        $this->getJson('/rankings/data?board=events&event=cc&level=7')
            ->assertOk()
            ->assertJsonPath('level', 7)
            ->assertJsonPath('items.0.name', 'Alpha')
            ->assertJsonPath('items.0.class_abbreviation', 'DM')
            ->assertJsonPath('items.0.points', 5000)
            ->assertJsonPath('items.0.best_score', 900)
            ->assertJsonPath('items.0.plays', 12)
            ->assertJsonPath('items.0.wins', null);

        Http::assertSent(static fn (Request $request): bool => $request->url() === self::API_URL.'/minigames/ranking?type=ChaosCastle&level=7');
    }

    /**
     * Never shows the scores of all levels as those of the chosen one, which an older OpenMU returns.
     */
    public function test_event_ranking_refuses_an_answer_without_the_level(): void
    {
        $this->fakeApi(['minigames/ranking*' => Http::response(['entries' => []])]);

        $this->getJson('/rankings/data?board=events&event=bc&level=2')->assertStatus(503);
        $this->getJson('/rankings/data?board=events&event=bc')->assertOk();
    }

    /**
     * Shows the public character with its guild name, and nothing OpenMU keeps private.
     */
    public function test_character_profile_shows_the_public_openmu_data(): void
    {
        $this->fakeApi([
            'characters/Hero' => Http::response([...$this->ranked('Hero', 'Lord Emperor', resets: 3), 'guildName' => 'Kryon', 'equippedItems' => []]),
            'characters/Nobody' => Http::response('', 404),
        ]);

        $this->get('/characters/Hero')
            ->assertOk()
            ->assertSee('Lord Emperor')
            ->assertSee('Kryon')
            ->assertDontSee('/guilds/Kryon')
            ->assertDontSee(__('ui.rankings.offline'))
            ->assertDontSee(__('ui.profiles.location'))
            ->assertDontSee(__('ui.profiles.pk_level'));
        $this->get('/characters/Nobody')->assertNotFound();
    }

    /**
     * Lists each event once at its earliest start and leaves out one that already began.
     */
    public function test_events_show_the_next_start_of_every_server(): void
    {
        $this->travelTo('2026-12-29 12:00:00 UTC');
        config()->set('game.event_timezone', 'Europe/Madrid');
        $this->fakeApi(['events' => Http::response([
            $this->serverEvents([self::BLOOD_CASTLE_ID => '+3 hours', 'a-new-event' => '+2 hours']),
            $this->serverEvents([self::BLOOD_CASTLE_ID => '+1 hour', 'finished-event' => '-1 minute']),
        ])]);

        $response = $this->get('/events')
            ->assertOk()
            ->assertSee(__('ui.home.next_start', ['time' => '2026-12-29 14:00']))
            ->assertDontSee(__('ui.home.every_day'))
            ->assertDontSee('progressPercent', false);
        $events = $response->viewData('events');

        $this->assertSame(['blood-castle', 'openmu-a-new-event'], array_column($events, 'key'));
        $this->assertSame(['Blood Castle', 'Event a-new-event'], array_column($events, 'name'));
        $this->assertSame(['2026-12-29T14:00:00+01:00'], $events[0]['occurrences']);
        $this->assertNull($events[0]['previousOccurrence']);
    }

    /**
     * Names every known event in both languages.
     */
    public function test_every_known_event_has_a_name_in_both_languages(): void
    {
        foreach (OpenMuEvent::cases() as $event) {
            foreach (['en', 'bg'] as $locale) {
                $this->assertTrue(Lang::hasForLocale('ui.events.server_events.'.$event->key().'.name', $locale));
                $this->assertTrue(Lang::hasForLocale('ui.events.server_events.'.$event->key().'.location', $locale));
            }
        }
    }

    /**
     * Gives every class its attributes, including the class lines that only OpenMU has.
     */
    public function test_every_class_has_attributes(): void
    {
        $profile = $this->app->make(GameVersionProfile::class);
        $classes = $profile->classes();

        $this->assertCount(27, array_unique(array_column($classes, 'code')));
        $this->assertCount(27, array_unique(array_column($classes, 'key')));

        foreach ($classes as $class) {
            $baseStats = $profile->baseStatsForClass($class->code)->toArray();

            foreach ($profile->statsForClass($class->code) as $attribute) {
                $this->assertArrayHasKey($attribute->key, $baseStats);
            }
        }
    }

    /**
     * Shows the characters of the sign-in on the account page.
     */
    public function test_account_lists_the_characters_of_the_sign_in(): void
    {
        $this->fakeApi(['login' => Http::response(['loginName' => 'Owner', 'state' => 'Normal', 'characters' => [
            [...$this->ranked('Hero', 'Rune Wizard', masterLevel: 10), 'money' => 123456789, 'mapName' => 'Lorencia'],
        ]])]);

        $this->login('owner', 'password');

        $this->get('/account')
            ->assertOk()
            ->assertSee('Hero')
            ->assertSee('Rune Wizard · Lorencia')
            ->assertSee('410')
            ->assertDontSee('123456789');
    }

    /**
     * Changes the password through OpenMU and never records it.
     */
    public function test_password_is_changed_through_the_api(): void
    {
        $this->fakeApi(['accounts/Owner/password' => Http::response('', 204)]);
        $this->actingAs($this->account());

        $this->get('/account/security')->assertOk()->assertSee('maxlength="20"', false);
        $this->changePassword('old-password', 'a-longer-password')
            ->assertRedirect(route('account.security.index'))
            ->assertSessionHas('accountStatus', __('ui.account.password_updated'));

        Http::assertSent(static fn (Request $request): bool => $request->method() === 'PUT'
            && $request->data() === ['currentPassword' => 'old-password', 'newPassword' => 'a-longer-password']);
        $operation = AccountCredentialOperation::query()->sole();
        $this->assertSame(AccountCredentialStatus::Completed, $operation->status);
        $this->assertStringNotContainsString('old-password', $operation->toJson());
        $this->assertStringNotContainsString('a-longer-password', $operation->toJson());
    }

    /**
     * Explains each refusal and records its reason.
     *
     * @param  array<string, string>  $headers
     */
    #[DataProvider('refusedPasswordChanges')]
    public function test_refused_password_change_is_explained(
        int $status,
        ?string $apiStatus,
        array $headers,
        string $message,
        string $failureCode,
    ): void {
        $this->fakeApi(['accounts/Owner/password' => Http::response($apiStatus === null ? '' : ['status' => $apiStatus], $status, $headers)]);

        $this->actingAs($this->account());
        $this->changePassword('old-password', 'new-password')
            ->assertSessionHasErrors(['currentPassword' => __($message, ['minutes' => 15])]);

        $this->assertSame($failureCode, AccountCredentialOperation::query()->sole()->failure_code);
    }

    /**
     * Returns the answers that leave the password unchanged.
     *
     * @return array<string, array{int, string|null, array<string, string>, string, string}>
     */
    public static function refusedPasswordChanges(): array
    {
        return [
            'wrong password' => [401, 'Failed', [], 'ui.account.credentials_current_password_incorrect', 'current_password_invalid'],
            'in the game' => [409, 'AccountOnline', [], 'ui.account.password_account_online', 'account_online'],
            'offline leveling' => [409, 'OfflineLeveling', [], 'ui.account.password_offline_leveling', 'offline_leveling'],
            'locked' => [429, 'LockedOut', ['Retry-After' => '900'], 'ui.auth.locked', 'account_locked'],
            'rejected key' => [401, null, [], 'ui.account.credentials_unavailable', 'service_unavailable'],
            'no game server' => [503, 'GameServerUnavailable', [], 'ui.account.credentials_unavailable', 'service_unavailable'],
        ];
    }

    /**
     * Rejects an invalid password, disabled writes and guests before calling OpenMU.
     */
    public function test_password_change_is_validated_before_the_api(): void
    {
        $this->changePassword('old-password', 'new-password')->assertRedirect(route('login'));
        $this->actingAs($this->account());
        $this->changePassword('old-password', str_repeat('a', 21))->assertSessionHasErrors('password');
        config()->set('game.writes_enabled', false);
        $this->changePassword('old-password', 'new-password')->assertSessionHasErrors('currentPassword');

        Http::assertNothingSent();
    }

    /**
     * Submits the password form.
     */
    private function changePassword(string $currentPassword, string $newPassword): TestResponse
    {
        return $this->put('/account/password', [
            'currentPassword' => $currentPassword,
            'password' => $newPassword,
            'password_confirmation' => $newPassword,
        ]);
    }

    /**
     * Builds one character as the ranking returns it.
     *
     * @return array<string, mixed>
     */
    private function ranked(string $name, string $className, int $masterLevel = 0, int $resets = 0): array
    {
        return [
            'name' => $name,
            'className' => $className,
            'level' => 400,
            'masterLevel' => $masterLevel,
            'resets' => $resets,
            'guildName' => null,
        ];
    }

    /**
     * Builds the schedule of one game server from event ids and start offsets.
     *
     * @param  array<string, string>  $starts
     * @return array<string, mixed>
     */
    private function serverEvents(array $starts): array
    {
        $events = [];

        foreach ($starts as $eventId => $offset) {
            $events[] = [
                'id' => $eventId,
                'name' => 'Event '.$eventId,
                'nextStartUtc' => now('UTC')->modify($offset)->format('Y-m-d\TH:i:s\Z'),
            ];
        }

        return ['serverId' => 0, 'serverName' => 'Server', 'events' => $events];
    }

    /**
     * Submits the public login form.
     */
    private function login(string $username, string $password): TestResponse
    {
        return $this->post('/login', ['username' => $username, 'password' => $password]);
    }

    /**
     * Submits the public registration form.
     */
    private function register(string $username, string $password): TestResponse
    {
        return $this->post('/register', [
            'username' => $username,
            'email' => 'player@example.test',
            'password' => $password,
            'password_confirmation' => $password,
        ]);
    }

    /**
     * Fakes the named website API endpoints.
     *
     * @param  array<string, mixed>  $endpoints
     */
    private function fakeApi(array $endpoints): void
    {
        foreach ($endpoints as $path => $answer) {
            Http::fake([self::API_URL.'/'.$path => $answer]);
        }
    }

    /**
     * Creates the identity a signed-in OpenMU player has.
     */
    private function account(): GameAccount
    {
        return new GameAccount(
            guid: null,
            username: 'Owner',
            displayName: 'Owner',
            email: null,
            blocked: false,
            vip: false,
            password: '',
        );
    }
}
