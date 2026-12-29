<?php

namespace App\EventSchedules;

use App\CastleSiege\CastleSiegeEventProvider;
use App\Game\Events\EventDefinition;
use App\Game\Events\EventSchedule;
use App\Game\Events\UpcomingEvent;
use App\Game\OpenMu\OpenMuEventProvider;
use DateTimeImmutable;

/**
 * Combines configured recurring events with version-owned dynamic realm events.
 */
final readonly class RealmEventSchedule
{
    /**
     * Creates the aggregate schedule from static, Castle Siege and OpenMU sources.
     */
    public function __construct(
        private EventSchedule $eventSchedule,
        private CastleSiegeEventProvider $castleSiegeEventProvider,
        private OpenMuEventProvider $openMuEventProvider,
    ) {}

    /**
     * Returns every available event ordered by its nearest future occurrence.
     *
     * @param  list<EventDefinition>  $definitions
     * @return list<UpcomingEvent>
     */
    public function upcoming(array $definitions, DateTimeImmutable $now): array
    {
        $events = $this->eventSchedule->upcoming($definitions, $now);
        $castleSiege = $this->castleSiegeEventProvider->upcoming($now);

        if ($castleSiege !== null) {
            $events[] = $castleSiege;
        }

        $configuredKeys = array_column($events, 'key');

        foreach ($this->openMuEventProvider->upcoming($now) as $event) {
            // A schedule the administrator entered knows more than the next start.
            if (! in_array($event->key, $configuredKeys, true)) {
                $events[] = $event;
            }
        }

        usort(
            $events,
            static fn (UpcomingEvent $left, UpcomingEvent $right): int => [
                $left->nextOccurrence()->getTimestamp(),
                $left->key,
            ] <=> [
                $right->nextOccurrence()->getTimestamp(),
                $right->key,
            ],
        );

        return $events;
    }
}
