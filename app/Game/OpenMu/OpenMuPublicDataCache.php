<?php

namespace App\Game\OpenMu;

use Closure;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\Client\ConnectionException;

/**
 * Shares public OpenMU answers between visitors and remembers a failure briefly, so pages do not all wait for it.
 */
final readonly class OpenMuPublicDataCache
{
    private const int ANSWER_SECONDS = 60;

    private const int FAILURE_SECONDS = 15;

    private const string UNREACHABLE_KEY = 'openmu-public:v1:unreachable';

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
            $answer = $this->whileReachable($read);
        } catch (OpenMuApiUnavailable $exception) {
            $this->cache->put($cacheKey, ['answer' => null], self::FAILURE_SECONDS);

            throw $exception;
        }

        $this->cache->put($cacheKey, ['answer' => $answer], self::ANSWER_SECONDS);

        return $answer;
    }

    /**
     * Runs a read unless OpenMU was unreachable a moment ago, so one page never waits for several timeouts.
     *
     * @template TAnswer
     *
     * @param  Closure(): TAnswer  $read
     * @return TAnswer
     *
     * @throws OpenMuApiUnavailable When OpenMU did not answer now or a moment ago.
     */
    public function whileReachable(Closure $read): mixed
    {
        if ($this->cache->has(self::UNREACHABLE_KEY)) {
            throw new OpenMuApiUnavailable('The OpenMU API was unreachable a moment ago.');
        }

        try {
            return $read();
        } catch (OpenMuApiUnavailable $exception) {
            if ($exception->getPrevious() instanceof ConnectionException) {
                $this->cache->put(self::UNREACHABLE_KEY, true, self::FAILURE_SECONDS);
            }

            throw $exception;
        }
    }
}
