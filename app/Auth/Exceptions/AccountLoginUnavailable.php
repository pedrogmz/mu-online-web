<?php

namespace App\Auth\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Reports a login that ended without a decision about the supplied credentials.
 */
final class AccountLoginUnavailable extends RuntimeException
{
    /**
     * Creates the failure; a retry delay means the account is locked after too many attempts.
     */
    public function __construct(
        public readonly ?int $retryAfterSeconds = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct('The game account login is unavailable.', previous: $previous);
    }

    /**
     * Returns the localized message for the login form.
     */
    public function userMessage(): string
    {
        if ($this->retryAfterSeconds === null) {
            return __('ui.auth.unavailable');
        }

        $minutes = max(1, (int) ceil($this->retryAfterSeconds / 60));

        return __('ui.auth.locked', ['minutes' => $minutes]);
    }
}
