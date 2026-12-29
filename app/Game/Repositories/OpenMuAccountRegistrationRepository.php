<?php

namespace App\Game\Repositories;

use App\AccountRegistration\AccountRegistrationBlockReason;
use App\AccountRegistration\AccountRegistrationResult;
use App\AccountRegistration\Exceptions\AccountRegistrationRejected;
use App\Game\Contracts\AccountRegistrationRepository;
use App\Game\OpenMu\OpenMuApiUnavailable;
use App\Game\OpenMu\OpenMuWebsiteApi;
use LogicException;
use SensitiveParameter;

/**
 * Creates game accounts through the OpenMU website API.
 */
final readonly class OpenMuAccountRegistrationRepository implements AccountRegistrationRepository
{
    /**
     * Creates the repository with the OpenMU API client.
     */
    public function __construct(private OpenMuWebsiteApi $websiteApi) {}

    /**
     * Creates one active account; OpenMU has no state for an account that waits for its email check.
     *
     * @throws AccountRegistrationRejected When the name is taken or OpenMU is unavailable.
     */
    public function register(
        string $username,
        #[SensitiveParameter] string $password,
        string $email,
        bool $requiresEmailVerification = true,
    ): AccountRegistrationResult {
        if ($requiresEmailVerification) {
            throw new LogicException('OpenMU accounts do not support email verification.');
        }

        try {
            $created = $this->websiteApi->register($username, $password, $email);
        } catch (OpenMuApiUnavailable) {
            throw new AccountRegistrationRejected(AccountRegistrationBlockReason::GameServerUnavailable, 503);
        }

        if (! $created) {
            throw new AccountRegistrationRejected(AccountRegistrationBlockReason::AccountAlreadyExists);
        }

        return new AccountRegistrationResult(
            accountGuid: null,
            accountId: $username,
            billingRecordCreated: false,
            requiresEmailVerification: false,
        );
    }
}
