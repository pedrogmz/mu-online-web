<?php

namespace App\Game\OpenMu;

/**
 * Carries the account identity OpenMU returns after it verified a password.
 */
final readonly class OpenMuAccount
{
    /**
     * Creates one immutable verified account.
     */
    public function __construct(
        public string $loginName,
        public string $state,
    ) {}

    /**
     * Reports whether the game server would refuse this account.
     */
    public function isBanned(): bool
    {
        return in_array($this->state, ['Banned', 'TemporarilyBanned'], true);
    }
}
