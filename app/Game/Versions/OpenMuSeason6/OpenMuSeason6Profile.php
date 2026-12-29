<?php

namespace App\Game\Versions\OpenMuSeason6;

use App\Game\Contracts\AccountReadRepository;
use App\Game\Contracts\AccountRegistrationRepository;
use App\Game\Contracts\EventRankingRepository;
use App\Game\Contracts\RealmReadRepository;
use App\Game\OpenMu\OpenMuCharacterClasses;
use App\Game\Rankings\EventRankingEvent;
use App\Game\Rankings\RankingBoard;
use App\Game\Repositories\OpenMuAccountRegistrationRepository;
use App\Game\Repositories\OpenMuEventRankingRepository;
use App\Game\Repositories\OpenMuRealmReadRepository;
use App\Game\Repositories\UnavailableAccountReadRepository;
use App\Game\Versions\CharacterClassDefinition;
use App\Game\Versions\Contracts\GameVersionProfile;
use App\Game\Versions\GameVersionCapabilities;
use App\Game\Versions\MuEmuSeason6\MuEmuSeason6Profile;
use App\Modules\ServerModule;
use App\Stats\CharacterStats;

/**
 * Selects the OpenMU website API for accounts, rankings and events of a Season 6 OpenMU server.
 *
 * There is no game database connection. The route and module allow-lists keep every feature without an
 * OpenMU adapter unavailable; stats and items come from the Season 6 catalog.
 */
final readonly class OpenMuSeason6Profile implements GameVersionProfile
{
    /**
     * Creates the profile with the shared Season 6 catalog and the OpenMU classes.
     */
    public function __construct(
        private MuEmuSeason6Profile $seasonSixCatalog,
        private OpenMuCharacterClasses $classes,
    ) {}

    /**
     * Returns the stable profile key used by environment configuration.
     */
    public function key(): string
    {
        return 'openmu_season_6';
    }

    /**
     * Returns the reviewed surface of the OpenMU adapter.
     */
    public function capabilities(): GameVersionCapabilities
    {
        return new GameVersionCapabilities(
            grandResets: false,
            characterVip: false,
            billingRecord: false,
            itemGenerator: false,
            accountsThroughApi: true,
            accountPasswordMaximumLength: 20,
            eventsThroughApi: true,
            characterPresence: false,
            eventWins: false,
            rankingsByClassLine: true,
            standardRankingBoards: [RankingBoard::Overall],
            eventRanking: true,
            eventRankingLevels: [
                EventRankingEvent::BloodCastle->value => range(1, 8),
                EventRankingEvent::DevilSquare->value => range(1, 7),
                EventRankingEvent::ChaosCastle->value => range(1, 7),
                EventRankingEvent::IllusionTemple->value => range(1, 6),
            ],
            availableModules: [
                ServerModule::Registration,
                ServerModule::AccountSecurity,
            ],
            availableRoutes: [
                'home', 'ready', 'server.status', 'locale.update',
                'rankings', 'rankings.data', 'events.index', 'characters.show',
                'news.*', 'guides.*', 'pages.*', 'downloads.*',
                'register', 'register.store', 'login', 'login.store', 'logout', 'account.dashboard',
                'account.security.index', 'account.password.update',
                'game.ticket',
                'admin.login', 'admin.login.store', 'admin.logout', 'admin.dashboard',
                'admin.audit-log', 'admin.support', 'admin.modules.*', 'admin.website-settings.*',
                'admin.social-links.*', 'admin.game-servers.*', 'admin.news-posts.*',
                'admin.downloads.*', 'admin.event-schedules.*',
            ],
        );
    }

    /**
     * Returns the OpenMU class catalog.
     *
     * @return list<CharacterClassDefinition>
     */
    public function classes(): array
    {
        return $this->classes->all();
    }

    /**
     * Resolves one OpenMU class number or returns null when unsupported.
     */
    public function classForCode(int $classCode): ?CharacterClassDefinition
    {
        return $this->classes->forNumber($classCode);
    }

    /**
     * Resolves one public class-filter key or returns null when unsupported.
     */
    public function classForKey(string $classKey): ?CharacterClassDefinition
    {
        return $this->classes->forKey($classKey);
    }

    /**
     * Returns the Season 6 character-family filters.
     */
    public function shopClassScopes(): array
    {
        return $this->seasonSixCatalog->shopClassScopes();
    }

    /**
     * Returns every Season 6 attribute.
     */
    public function stats(): array
    {
        return $this->seasonSixCatalog->stats();
    }

    /**
     * Returns the attributes available to one class; the newer lines share the four of a Dark Wizard.
     */
    public function statsForClass(int $classCode): array
    {
        return $this->seasonSixCatalog->statsForClass($this->classes->seasonSixCode($classCode) ?? 0);
    }

    /**
     * Returns the level-one attributes for one class family.
     */
    public function baseStatsForClass(int $classCode): CharacterStats
    {
        return $this->classes->newerBaseStats($classCode)
            ?? $this->seasonSixCatalog->baseStatsForClass($this->classes->seasonSixCode($classCode) ?? $classCode);
    }

    /**
     * Returns the Season 6 item services.
     *
     * @return array<class-string, class-string>
     */
    public function itemServiceBindings(): array
    {
        return $this->seasonSixCatalog->itemServiceBindings();
    }

    /**
     * Returns the adapters that call the OpenMU website API.
     *
     * @return array<class-string, class-string>
     */
    public function repositoryBindings(): array
    {
        return [
            RealmReadRepository::class => OpenMuRealmReadRepository::class,
            AccountReadRepository::class => UnavailableAccountReadRepository::class,
            EventRankingRepository::class => OpenMuEventRankingRepository::class,
            AccountRegistrationRepository::class => OpenMuAccountRegistrationRepository::class,
        ];
    }
}
