<?php

namespace Tests\Feature;

use App\AccountRegistration\AccountRegistrationStatus;
use App\Auth\GameAccount;
use App\Game\Contracts\GameServerStatus;
use App\Game\Contracts\RealmReadRepository;
use App\Game\Versions\Contracts\GameVersionProfile;
use App\Models\AccountRegistrationOperation;
use App\Models\Administrator;
use App\Models\WebsiteSetting;
use App\Modules\ModuleManager;
use App\Providers\AppServiceProvider;
use App\Website\WebsiteSettingsManager;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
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
        ])]);

        $server = $this->get('/')->assertOk()->viewData('server');
        $this->assertSame(7, $server['online']);
        $this->assertNull($server['accounts']);
        $this->get('/rankings')->assertOk();
        $this->get('/events')->assertOk();
        $this->get('/login')->assertOk()->assertSee('maxlength="20"', false);
        $this->get('/register')->assertOk()->assertSee('maxlength="20"', false)->assertSee('—');

        Http::assertSentCount(1);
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
        $this->fakeApi(['status' => Http::failedConnection()]);

        $this->get('/')->assertOk();
        $this->get('/login')->assertOk()->assertSee(__('ui.auth.server_offline'));
        $this->actingAs($this->account())->get('/account')->assertOk()->assertSee('Owner');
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
            'credentials' => ['/account/security'],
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
