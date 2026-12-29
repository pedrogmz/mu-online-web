<?php

namespace App\Game\OpenMu;

use Closure;
use Illuminate\Contracts\Cache\Repository as CacheRepository;

/**
 * Shares public OpenMU answers between visitors and remembers a failure briefly, so pages do not all wait for it.
 */
final readonly class OpenMuPublicDataCache
{
    private const int ANSWER_SECONDS = 60;

    private const int FAILURE_SECONDS = 15;

    /**
     * Creates the cache on the application's shared store.
     */
    public function __construct(private CacheRepository $cache) {}

    /**
     * Returns the cached answer or reads it; answers are arrays because the cache does not accept objects.
     *
     * @param  Closure(): array<mixed>  $read
     * @return array<mixed>
     *
     * @throws OpenMuApiUnavailable When OpenMU did not answer now or a moment ago.
     */
    public function remember(string $key, Closure $read): array
    {
        $cacheKey = 'openmu-public:v1:'.$key;
        $stored = $this->cache->get($cacheKey);

        if (is_array($stored) && array_key_exists('answer', $stored)) {
            return $stored['answer'] ?? throw new OpenMuApiUnavailable('The OpenMU API did not answer a moment ago.');
        }

        try {
            $answer = $read();
        } catch (OpenMuApiUnavailable $exception) {
            $this->cache->put($cacheKey, ['answer' => null], self::FAILURE_SECONDS);

            throw $exception;
        }

        $this->cache->put($cacheKey, ['answer' => $answer], self::ANSWER_SECONDS);

        return $answer;
    }
}
