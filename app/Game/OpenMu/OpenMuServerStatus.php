<?php

namespace App\Game\OpenMu;

/**
 * Carries the public state of all game servers behind one OpenMU API.
 */
final readonly class OpenMuServerStatus
{
    /**
     * Creates one immutable status snapshot.
     */
    public function __construct(
        public bool $isOnline,
        public int $players,
        public int $capacity,
    ) {}
}
