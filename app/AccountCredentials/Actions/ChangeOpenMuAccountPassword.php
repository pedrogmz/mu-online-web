<?php

namespace App\AccountCredentials\Actions;

use App\AccountCredentials\AccountCredentialBlockReason;
use App\AccountCredentials\AccountCredentialStatus;
use App\AccountCredentials\Exceptions\AccountCredentialUpdateRejected;
use App\Auth\Exceptions\AccountLoginUnavailable;
use App\Game\OpenMu\OpenMuPasswordChange;
use App\Game\OpenMu\OpenMuWebsiteApi;
use App\Models\AccountCredentialOperation;
use SensitiveParameter;
use Throwable;

/**
 * Changes one password through the OpenMU API and records the attempt without any password.
 */
final readonly class ChangeOpenMuAccountPassword
{
    /**
     * Creates the action with the website API.
     */
    public function __construct(private OpenMuWebsiteApi $websiteApi) {}

    /**
     * Replaces the password after OpenMU verified the current one.
     *
     * @throws AccountCredentialUpdateRejected When the change is not allowed now.
     * @throws AccountLoginUnavailable When the account is locked after too many wrong passwords.
     */
    public function handle(
        string $accountId,
        #[SensitiveParameter] string $currentPassword,
        #[SensitiveParameter] string $newPassword,
    ): void {
        if (! (bool) config('game.writes_enabled', false)) {
            throw new AccountCredentialUpdateRejected(AccountCredentialBlockReason::WritesDisabled, 503);
        }

        $operation = AccountCredentialOperation::query()->create([
            'account_id' => $accountId,
            'status' => AccountCredentialStatus::Pending,
            'settings_snapshot' => [
                'game_profile' => (string) config('game.profile.version'),
                'password_scheme' => 'openmu_api',
            ],
        ]);

        try {
            $result = $this->websiteApi->changePassword($accountId, $currentPassword, $newPassword);
            $this->ensureChanged($result);
        } catch (Throwable $exception) {
            $operation->update([
                'status' => AccountCredentialStatus::Failed,
                'failure_code' => $this->failureCode($exception),
                'completed_at' => now(),
            ]);

            throw $exception;
        }

        $operation->update([
            'status' => AccountCredentialStatus::Completed,
            'after_snapshot' => ['password_changed' => true],
            'completed_at' => now(),
        ]);
    }

    /**
     * Turns every refusal of OpenMU into its safe reason.
     */
    private function ensureChanged(OpenMuPasswordChange $result): void
    {
        $reason = match ($result) {
            OpenMuPasswordChange::Changed => null,
            OpenMuPasswordChange::CurrentPasswordWrong => AccountCredentialBlockReason::CurrentPasswordInvalid,
            OpenMuPasswordChange::AccountOnline => AccountCredentialBlockReason::AccountOnline,
            OpenMuPasswordChange::OfflineLeveling => AccountCredentialBlockReason::OfflineLeveling,
        };

        if ($reason !== null) {
            throw new AccountCredentialUpdateRejected($reason);
        }
    }

    /**
     * Returns the audit code of one failure.
     */
    private function failureCode(Throwable $exception): string
    {
        return match (true) {
            $exception instanceof AccountCredentialUpdateRejected => $exception->reason->value,
            $exception instanceof AccountLoginUnavailable => 'account_locked',
            default => 'service_unavailable',
        };
    }
}
