<?php

namespace App\Game\Repositories;

use App\Game\Contracts\AccountReadRepository;
use App\Game\Data\AccountCharacter;
use LogicException;

/**
 * Stops private character reads for profiles without an adapter.
 *
 * An empty answer would look like an account without characters, so every read fails instead.
 */
final class UnavailableAccountReadRepository implements AccountReadRepository
{
    /**
     * Rejects the read because the selected profile has no character adapter.
     */
    public function charactersFor(string $accountId): array
    {
        throw new LogicException('The selected game version cannot read account characters.');
    }

    /**
     * Rejects the read because the selected profile has no character adapter.
     */
    public function characterFor(string $accountId, string $characterName): ?AccountCharacter
    {
        throw new LogicException('The selected game version cannot read account characters.');
    }
}
