<?php

namespace App\Game\OpenMu;

use SensitiveParameter;

/**
 * Carries one single-use token that logs the game client in without a password.
 */
final readonly class OpenMuLoginTicket
{
    /**
     * Creates one immutable issued ticket.
     */
    public function __construct(
        #[SensitiveParameter] public string $token,
        public string $expiresAt,
    ) {}
}
