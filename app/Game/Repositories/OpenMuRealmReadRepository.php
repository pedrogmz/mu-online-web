<?php

namespace App\Game\Repositories;

use App\Game\Contracts\RealmReadRepository;
use App\Game\Data\CharacterRankingEntry;
use App\Game\Data\CharacterRankingPage;
use App\Game\Data\CharacterRankingQuery;
use App\Game\Data\GuildRankingPage;
use App\Game\Data\GuildRankingQuery;
use App\Game\Data\PublicCharacterProfile;
use App\Game\Data\PublicGuildProfile;
use App\Game\Data\RealmAnalytics;
use App\Game\Data\RealmOverview;
use App\Game\OpenMu\OpenMuApiUnavailable;
use App\Game\OpenMu\OpenMuCharacter;
use App\Game\OpenMu\OpenMuCharacterClasses;
use App\Game\OpenMu\OpenMuGameServerStatus;
use App\Game\OpenMu\OpenMuPublicDataCache;
use App\Game\OpenMu\OpenMuWebsiteApi;

/**
 * Publishes the population, character ranking and public characters of OpenMU, which has no guild data for websites.
 */
final readonly class OpenMuRealmReadRepository implements RealmReadRepository
{
    private const string UNKNOWN_CLASS_IMAGE = '/images/characters/muonline-web-dark-knight.png';

    /**
     * Creates the reader with the shared server status, the API, its cache and the class catalog.
     */
    public function __construct(
        private OpenMuGameServerStatus $serverStatus,
        private OpenMuWebsiteApi $websiteApi,
        private OpenMuPublicDataCache $cache,
        private OpenMuCharacterClasses $classes,
    ) {}

    /**
     * Returns the live population; totals OpenMU does not publish stay unknown.
     */
    public function overview(): RealmOverview
    {
        $status = $this->serverStatus->current();

        return new RealmOverview(
            name: (string) config('game.profile.name'),
            version: (string) config('game.profile.version'),
            experience: (string) config('game.profile.experience'),
            drop: (string) config('game.profile.drop'),
            online: $status->players,
            capacity: $status->capacity > 0 ? $status->capacity : (int) config('game.profile.capacity'),
            accounts: null,
            characters: null,
            guilds: null,
            dataSource: 'api',
        );
    }

    /**
     * Returns the live population with unknown totals and no distributions.
     */
    public function analytics(): RealmAnalytics
    {
        return new RealmAnalytics(
            accounts: null,
            characters: null,
            guilds: null,
            onlinePlayers: $this->serverStatus->current()->players,
            classes: [],
            maps: [],
        );
    }

    /**
     * Returns the best characters, or none while OpenMU does not answer, so the home page stays usable.
     */
    public function topCharacters(int $limit): array
    {
        try {
            $characters = $this->rankedCharacters(null);
        } catch (OpenMuApiUnavailable) {
            return [];
        }

        return array_map($this->rankingEntry(...), array_slice($characters, 0, $limit));
    }

    /**
     * Returns one page of the hundred best characters; a class filter ranks its whole class line.
     *
     * The online filter does not apply, because OpenMU does not publish who is online.
     */
    public function characterRankings(CharacterRankingQuery $query): CharacterRankingPage
    {
        $matches = array_values(array_filter(
            $this->rankedCharacters($query->classFilter?->code),
            static fn (OpenMuCharacter $character): bool => $query->search === ''
                || mb_stripos($character->name, $query->search) !== false,
        ));
        $total = count($matches);
        $lastPage = max(1, (int) ceil($total / $query->perPage));
        $page = min($query->page, $lastPage);

        return new CharacterRankingPage(
            entries: array_map(
                $this->rankingEntry(...),
                array_slice($matches, ($page - 1) * $query->perPage, $query->perPage),
            ),
            total: $total,
            page: $page,
            perPage: $query->perPage,
            lastPage: $lastPage,
        );
    }

    /**
     * Returns no guilds, because OpenMU publishes no guild ranking.
     */
    public function topGuilds(int $limit): array
    {
        return [];
    }

    /**
     * Returns an empty page, because OpenMU publishes no guild ranking.
     */
    public function guildRankings(GuildRankingQuery $query): GuildRankingPage
    {
        return new GuildRankingPage([], 0, 1, $query->perPage, 1);
    }

    /**
     * Returns the public character without the map, PK state and presence OpenMU keeps private.
     */
    public function publicCharacter(string $characterName): ?PublicCharacterProfile
    {
        $character = $this->websiteApi->character($characterName);

        if ($character === null) {
            return null;
        }

        $class = $this->classes->forName($character->className);

        return new PublicCharacterProfile(
            name: $character->name,
            className: $class?->name ?? $character->className,
            image: $class?->image ?? self::UNKNOWN_CLASS_IMAGE,
            level: $character->level,
            resets: $character->resets,
            grandResets: null,
            map: null,
            pkLevel: null,
            guildName: $character->guildName,
            online: null,
            vip: false,
            masterLevel: $character->masterLevel,
        );
    }

    /**
     * Returns no profile, because OpenMU publishes no guild details.
     */
    public function publicGuild(string $guildName): ?PublicGuildProfile
    {
        return null;
    }

    /**
     * Returns the cached ranking of every class or of one class line.
     *
     * @return list<OpenMuCharacter>
     *
     * @throws OpenMuApiUnavailable When OpenMU did not return a ranking.
     */
    private function rankedCharacters(?int $classNumber): array
    {
        $characters = $this->cache->remember(
            'ranking:'.($classNumber ?? 'all'),
            fn (): array => $this->websiteApi->ranking($classNumber),
        );

        return array_map(
            static fn (array $character): OpenMuCharacter => new OpenMuCharacter(...$character),
            $characters,
        );
    }

    /**
     * Maps one ranked character to the version-neutral entry.
     */
    private function rankingEntry(OpenMuCharacter $character): CharacterRankingEntry
    {
        $class = $this->classes->forName($character->className);

        return new CharacterRankingEntry(
            name: $character->name,
            classCode: $class?->code ?? -1,
            className: $class?->name ?? $character->className,
            classAbbreviation: $class?->abbreviation ?? '??',
            image: $class?->image ?? self::UNKNOWN_CLASS_IMAGE,
            level: $character->level,
            resets: $character->resets,
            grandResets: null,
            pkCount: null,
            pkLevel: null,
            online: null,
            masterLevel: $character->masterLevel,
        );
    }
}
