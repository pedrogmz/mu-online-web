<?php

namespace App\Game\Repositories;

use App\Game\Contracts\EventRankingRepository;
use App\Game\Data\EventRankingEntry;
use App\Game\Data\EventRankingPage;
use App\Game\Data\EventRankingQuery;
use App\Game\OpenMu\OpenMuCharacterClasses;
use App\Game\OpenMu\OpenMuPublicDataCache;
use App\Game\OpenMu\OpenMuWebsiteApi;
use App\Game\Rankings\EventRankingEvent;

/**
 * Reads the mini game leaderboards of OpenMU, which hold the hundred best characters of each event.
 */
final readonly class OpenMuEventRankingRepository implements EventRankingRepository
{
    /**
     * Creates the reader with the API, the shared cache and the class catalog.
     */
    public function __construct(
        private OpenMuWebsiteApi $websiteApi,
        private OpenMuPublicDataCache $cache,
        private OpenMuCharacterClasses $classes,
    ) {}

    /**
     * Returns one searched page of an event; the online filter does not apply, because OpenMU hides presence.
     */
    public function rankings(EventRankingQuery $query): EventRankingPage
    {
        $miniGame = $this->miniGame($query->event);

        if ($miniGame === null) {
            return new EventRankingPage([], 0, 1, $query->perPage, 1);
        }

        $scores = $this->cache->remember(
            'minigame:'.$miniGame.':'.($query->level ?? 'all'),
            fn (): array => $this->websiteApi->miniGameRanking($miniGame, $query->level),
        );
        $matches = array_values(array_filter(
            $scores,
            static fn (array $score): bool => $query->search === ''
                || mb_stripos($score['name'], $query->search) !== false,
        ));
        $total = count($matches);
        $lastPage = max(1, (int) ceil($total / $query->perPage));
        $page = min($query->page, $lastPage);

        return new EventRankingPage(
            entries: array_map(
                $this->entry(...),
                array_slice($matches, ($page - 1) * $query->perPage, $query->perPage),
            ),
            total: $total,
            page: $page,
            perPage: $query->perPage,
            lastPage: $lastPage,
        );
    }

    /**
     * Returns the OpenMU name of an event, or null when OpenMU keeps no leaderboard for it.
     */
    private function miniGame(EventRankingEvent $event): ?string
    {
        return match ($event) {
            EventRankingEvent::BloodCastle => 'BloodCastle',
            EventRankingEvent::DevilSquare => 'DevilSquare',
            EventRankingEvent::ChaosCastle => 'ChaosCastle',
            EventRankingEvent::IllusionTemple => 'IllusionTemple',
            default => null,
        };
    }

    /**
     * Maps one leaderboard score to the version-neutral entry.
     *
     * @param  array{name: string, className: string, points: int, bestScore: int, plays: int}  $score
     */
    private function entry(array $score): EventRankingEntry
    {
        $class = $this->classes->forName($score['className']);

        return new EventRankingEntry(
            name: $score['name'],
            classCode: $class?->code ?? -1,
            className: $class?->name ?? $score['className'],
            classAbbreviation: $class?->abbreviation ?? '??',
            image: $class?->image ?? '/images/characters/muonline-web-dark-knight.png',
            wins: null,
            points: $score['points'],
            plays: $score['plays'],
            online: null,
            bestScore: $score['bestScore'],
        );
    }
}
