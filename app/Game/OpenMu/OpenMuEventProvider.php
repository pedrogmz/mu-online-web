<?php

namespace App\Game\OpenMu;

use App\Game\Events\UpcomingEvent;
use App\Game\Versions\Contracts\GameVersionProfile;
use DateTimeImmutable;
use Throwable;

/**
 * Lists the next start of every event the OpenMU servers have scheduled.
 *
 * OpenMU publishes only that next start, so the events carry no daily times, duration or previous start.
 */
final readonly class OpenMuEventProvider
{
    /**
     * Creates the provider with the active version, the API and the shared cache.
     */
    public function __construct(
        private GameVersionProfile $versionProfile,
        private OpenMuWebsiteApi $websiteApi,
        private OpenMuPublicDataCache $cache,
    ) {}

    /**
     * Returns the future events, or none for another game version or while OpenMU does not answer.
     *
     * @return list<UpcomingEvent>
     */
    public function upcoming(DateTimeImmutable $now): array
    {
        if (! $this->versionProfile->capabilities()->eventsThroughApi) {
            return [];
        }

        try {
            $servers = $this->cache->remember('events', fn (): array => $this->websiteApi->events());
        } catch (OpenMuApiUnavailable) {
            return [];
        }

        $events = [];

        foreach ($this->nextStarts($servers, $now) as $eventId => $event) {
            $events[] = $this->upcomingEvent($eventId, $event['name'], $event['start']);
        }

        return $events;
    }

    /**
     * Keeps the earliest future start of each event, because every game server repeats the same events.
     *
     * @param  array<mixed>  $servers
     * @return array<string, array{name: string, start: DateTimeImmutable}>
     */
    private function nextStarts(array $servers, DateTimeImmutable $now): array
    {
        $nextStarts = [];

        foreach ($servers as $server) {
            foreach ((array) ($server['events'] ?? []) as $event) {
                $eventId = strtolower((string) ($event['id'] ?? ''));
                $start = $this->startTime((string) ($event['nextStartUtc'] ?? ''), $now);

                if ($eventId === '' || $start === null || $start <= $now) {
                    continue;
                }

                if (isset($nextStarts[$eventId]) && $nextStarts[$eventId]['start'] <= $start) {
                    continue;
                }

                $nextStarts[$eventId] = [
                    'name' => (string) ($event['name'] ?? ''),
                    'start' => $start,
                ];
            }
        }

        return $nextStarts;
    }

    /**
     * Converts an API time to the server time zone of the website, or returns null when it is not a time.
     */
    private function startTime(string $startUtc, DateTimeImmutable $now): ?DateTimeImmutable
    {
        if ($startUtc === '') {
            return null;
        }

        try {
            return (new DateTimeImmutable($startUtc))->setTimezone($now->getTimezone());
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Names a known event in the visitor's language; an event added to OpenMU later keeps its own name.
     */
    private function upcomingEvent(string $eventId, string $name, DateTimeImmutable $start): UpcomingEvent
    {
        $knownEvent = OpenMuEvent::tryFrom($eventId);

        return new UpcomingEvent(
            key: $knownEvent?->key() ?? 'openmu-'.$eventId,
            name: $knownEvent === null ? $name : __('ui.events.server_events.'.$knownEvent->key().'.name'),
            location: $knownEvent === null ? '' : __('ui.events.server_events.'.$knownEvent->key().'.location'),
            accent: $knownEvent?->accent() ?? 'violet',
            previousOccurrence: null,
            occurrences: [$start],
            dailyTimes: [],
            daysOfWeek: [],
            intervalMinutes: null,
            durationMinutes: 0,
        );
    }
}
