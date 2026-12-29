<?php

namespace App\Http\Controllers\Account;

use App\AccountCredentials\AccountCredentialBlockReason;
use App\AccountCredentials\Actions\ChangeOpenMuAccountPassword;
use App\AccountCredentials\Exceptions\AccountCredentialUpdateRejected;
use App\Auth\Exceptions\AccountLoginUnavailable;
use App\Auth\GameAccount;
use App\Game\OpenMu\OpenMuApiUnavailable;
use App\Game\Versions\Contracts\GameVersionProfile;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\UpdateAccountPasswordRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

/**
 * Changes the password of accounts the game server API owns.
 */
final class AccountPasswordController extends Controller
{
    /**
     * Changes the password, then rotates the session identifier.
     *
     * @throws ValidationException When the password was not changed.
     */
    public function update(
        UpdateAccountPasswordRequest $request,
        ChangeOpenMuAccountPassword $changePassword,
        GameVersionProfile $versionProfile,
    ): RedirectResponse {
        abort_unless($versionProfile->capabilities()->accountsThroughApi, 404);

        $account = $request->user();

        abort_unless($account instanceof GameAccount, 403);

        try {
            $changePassword->handle(
                accountId: $account->username,
                currentPassword: $request->currentPassword(),
                newPassword: $request->newPassword(),
            );
        } catch (AccountCredentialUpdateRejected $exception) {
            throw $this->failure($this->rejectionMessage($exception->reason));
        } catch (AccountLoginUnavailable $exception) {
            throw $this->failure($exception->userMessage());
        } catch (OpenMuApiUnavailable) {
            throw $this->failure(__('ui.account.credentials_unavailable'));
        }

        $request->session()->regenerate();

        return redirect()
            ->route('account.security.index')
            ->with('accountStatus', __('ui.account.password_updated'));
    }

    /**
     * Returns the player's message for one refusal.
     */
    private function rejectionMessage(AccountCredentialBlockReason $reason): string
    {
        return match ($reason) {
            AccountCredentialBlockReason::CurrentPasswordInvalid => __('ui.account.credentials_current_password_incorrect'),
            AccountCredentialBlockReason::AccountOnline => __('ui.account.password_account_online'),
            AccountCredentialBlockReason::OfflineLeveling => __('ui.account.password_offline_leveling'),
            default => __('ui.account.credentials_unavailable'),
        };
    }

    /**
     * Shows one message beside the current password, where the form is confirmed.
     */
    private function failure(string $message): ValidationException
    {
        return ValidationException::withMessages(['currentPassword' => $message]);
    }
}
