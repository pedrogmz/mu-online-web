<?php

namespace App\Game\Data;

/**
 * Carries one public event ranking row: a character's wins, points and finished events.
 */
final readonly class EventRankingEntry
{
    /**
     * Creates an immutable public event ranking entry; null marks a value the game version does not record.
     */
    public function __construct(
        public string $name,
        public int $classCode,
        public string $className,
        public string $classAbbreviation,
        public string $image,
        public ?int $wins,
        public int $points,
        public int $plays,
        public ?bool $online,
        public ?int $bestScore = null,
    ) {}

    /**
     * Converts the entry to the stable shape consumed by the ranking view.
     *
     * @return array{name: string, class_code: int, class: string, class_abbreviation: string, image: string, wins: int|null, best_score: int|null, points: int, plays: int, online: bool|null}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'class_code' => $this->classCode,
            'class' => $this->className,
            'class_abbreviation' => $this->classAbbreviation,
            'image' => $this->image,
            'wins' => $this->wins,
            'best_score' => $this->bestScore,
            'points' => $this->points,
            'plays' => $this->plays,
            'online' => $this->online,
        ];
    }
}
