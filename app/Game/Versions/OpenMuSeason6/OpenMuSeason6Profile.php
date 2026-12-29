<?php

namespace App\Game\Versions\OpenMuSeason6;

use App\Game\Contracts\AccountReadRepository;
use App\Game\Contracts\AccountRegistrationRepository;
use App\Game\Contracts\RealmReadRepository;
use App\Game\Repositories\OpenMuAccountRegistrationRepository;
use App\Game\Repositories\OpenMuRealmReadRepository;
use App\Game\Repositories\UnavailableAccountReadRepository;
use App\Game\Versions\CharacterClassDefinition;
use App\Game\Versions\Contracts\GameVersionProfile;
use App\Game\Versions\GameVersionCapabilities;
use App\Game\Versions\MuEmuSeason6\MuEmuSeason6Profile;
use App\Modules\ServerModule;
use App\Stats\CharacterStats;

/**
 * Selects the OpenMU website API for accounts of a Season 6 OpenMU server.
 *
 * There is no game database connection. The route and module allow-lists keep every feature without an
 * OpenMU adapter unavailable; classes, stats and items come from the Season 6 catalog.
 */
final readonly class OpenMuSeason6Profile implements GameVersionProfile
{
    /**
     * Creates the profile with the shared Season 6 catalog.
     */
    public function __construct(private MuEmuSeason6Profile $seasonSixCatalog) {}

    /**
     * Returns the stable profile key used by environment configuration.
     */
    public function key(): string
    {
        return 'openmu_season_6';
    }

    /**
     * Returns the reviewed account surface of the OpenMU adapter.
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
            availableModules: [
                ServerModule::Registration,
            ],
            availableRoutes: [
                'home', 'ready', 'server.status', 'locale.update',
                'rankings', 'rankings.data', 'events.index',
                'news.*', 'guides.*', 'pages.*', 'downloads.*',
                'register', 'register.store', 'login', 'login.store', 'logout', 'account.dashboard',
                'game.ticket',
                'admin.login', 'admin.login.store', 'admin.logout', 'admin.dashboard',
                'admin.audit-log', 'admin.support', 'admin.modules.*', 'admin.website-settings.*',
                'admin.social-links.*', 'admin.game-servers.*', 'admin.news-posts.*',
                'admin.downloads.*', 'admin.event-schedules.*',
            ],
        );
    }

    /**
     * Returns the Season 6 class catalog.
     *
     * @return list<CharacterClassDefinition>
     */
    public function classes(): array
    {
        return $this->seasonSixCatalog->classes();
    }

    /**
     * Resolves one Season 6 class code or returns null when unsupported.
     */
    public function classForCode(int $classCode): ?CharacterClassDefinition
    {
        return $this->seasonSixCatalog->classForCode($classCode);
    }

    /**
     * Resolves one public class-filter key or returns null when unsupported.
     */
    public function classForKey(string $classKey): ?CharacterClassDefinition
    {
        return $this->seasonSixCatalog->classForKey($classKey);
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
     * Returns the attributes available to one Season 6 class.
     */
    public function statsForClass(int $classCode): array
    {
        return $this->seasonSixCatalog->statsForClass($classCode);
    }

    /**
     * Returns the level-one attributes for one Season 6 class family.
     */
    public function baseStatsForClass(int $classCode): CharacterStats
    {
        return $this->seasonSixCatalog->baseStatsForClass($classCode);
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
            AccountRegistrationRepository::class => OpenMuAccountRegistrationRepository::class,
        ];
    }
}
