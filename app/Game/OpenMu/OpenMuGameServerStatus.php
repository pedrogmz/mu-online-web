<?php

namespace App\Game\OpenMu;

use App\Game\Contracts\GameServerStatus;
use Illuminate\Contracts\Cache\Repository as CacheRepository;

/**
 * Shares one short-lived OpenMU status between every page that shows it.
 */
final readonly class OpenMuGameServerStatus implements GameServerStatus
{
    /**
     * Creates the reader with the API client and the shared caches.
     */
    public function __construct(
        private OpenMuWebsiteApi $websiteApi,
        private CacheRepository $cache,
        private OpenMuPublicDataCache $publicData,
    ) {}

    /**
     * Reports whether at least one game server is started.
     */
    public function isOnline(): bool
    {
        return $this->current()->isOnline;
    }

    /**
     * Returns the cached status; an unreachable API counts as offline.
     */
    public function current(): OpenMuServerStatus
    {
        $cacheSeconds = max(1, (int) config('game.server_status.cache_seconds'));

        /** @var array{isOnline: bool, players: int, capacity: int} $status */
        $status = $this->cache->remember(
            'openmu-server-status:v1',
            $cacheSeconds,
            fn (): array => $this->read(),
        );

        return new OpenMuServerStatus(...$status);
    }

    /**
     * Reads the live status as cacheable scalars.
     *
     * @return array{isOnline: bool, players: int, capacity: int}
     */
    private function read(): array
    {
        try {
            $status = $this->publicData->whileReachable(
                fn (): OpenMuServerStatus => $this->websiteApi->status(),
            );
        } catch (OpenMuApiUnavailable) {
            return ['isOnline' => false, 'players' => 0, 'capacity' => 0];
        }

        return [
            'isOnline' => $status->isOnline,
            'players' => $status->players,
            'capacity' => $status->capacity,
        ];
    }
}
