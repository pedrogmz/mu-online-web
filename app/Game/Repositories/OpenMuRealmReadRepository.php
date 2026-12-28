<?php

namespace App\Game\Repositories;

use App\Game\Contracts\RealmReadRepository;
use App\Game\Data\CharacterRankingPage;
use App\Game\Data\CharacterRankingQuery;
use App\Game\Data\GuildRankingPage;
use App\Game\Data\GuildRankingQuery;
use App\Game\Data\PublicCharacterProfile;
use App\Game\Data\PublicGuildProfile;
use App\Game\Data\RealmAnalytics;
use App\Game\Data\RealmOverview;
use App\Game\OpenMu\OpenMuGameServerStatus;

/**
 * Publishes the live OpenMU population; rankings and public profiles have no OpenMU adapter yet.
 */
final readonly class OpenMuRealmReadRepository implements RealmReadRepository
{
    /**
     * Creates the reader with the shared server status.
     */
    public function __construct(private OpenMuGameServerStatus $serverStatus) {}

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
     * Returns no characters until rankings have an OpenMU adapter.
     */
    public function topCharacters(int $limit): array
    {
        return [];
    }

    /**
     * Returns an empty page until rankings have an OpenMU adapter.
     */
    public function characterRankings(CharacterRankingQuery $query): CharacterRankingPage
    {
        return new CharacterRankingPage([], 0, 1, $query->perPage, 1);
    }

    /**
     * Returns no guilds until rankings have an OpenMU adapter.
     */
    public function topGuilds(int $limit): array
    {
        return [];
    }

    /**
     * Returns an empty page until rankings have an OpenMU adapter.
     */
    public function guildRankings(GuildRankingQuery $query): GuildRankingPage
    {
        return new GuildRankingPage([], 0, 1, $query->perPage, 1);
    }

    /**
     * Returns no profile until public profiles have an OpenMU adapter.
     */
    public function publicCharacter(string $characterName): ?PublicCharacterProfile
    {
        return null;
    }

    /**
     * Returns no profile until public profiles have an OpenMU adapter.
     */
    public function publicGuild(string $guildName): ?PublicGuildProfile
    {
        return null;
    }
}
