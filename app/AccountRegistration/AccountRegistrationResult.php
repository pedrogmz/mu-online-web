<?php

namespace App\AccountRegistration;

/**
 * Carries the non-sensitive identifiers produced by a completed registration.
 */
final readonly class AccountRegistrationResult
{
    /**
     * Creates an immutable result without retaining the submitted password.
     *
     * @param  int|null  $accountGuid  Legacy MEMB_INFO identifier; null when the game server API owns the accounts.
     */
    public function __construct(
        public ?int $accountGuid,
        public string $accountId,
        public bool $billingRecordCreated,
        public bool $requiresEmailVerification = true,
    ) {}

    /**
     * Returns the safe audit snapshot for the completed game mutation.
     *
     * @return array{account_guid: int|null, account_id: string, memb_info_created: bool, vi_curr_info_created: bool, require_email_verification: bool}
     */
    public function toAuditSnapshot(): array
    {
        return [
            'account_guid' => $this->accountGuid,
            'account_id' => $this->accountId,
            'memb_info_created' => $this->accountGuid !== null,
            'vi_curr_info_created' => $this->billingRecordCreated,
            'require_email_verification' => $this->requiresEmailVerification,
        ];
    }
}
