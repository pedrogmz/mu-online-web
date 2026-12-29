<?php

namespace App\Http\Requests\Account;

use App\Auth\GameAccount;
use App\Game\Versions\Contracts\GameVersionProfile;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates a password change against the limits of the active game version.
 */
final class UpdateAccountPasswordRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() instanceof GameAccount;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'currentPassword' => [
                'required',
                'string',
                'max:'.$this->passwordMaximumLength(),
            ],
            'password' => [
                'required',
                'string',
                'min:4',
                'max:'.$this->passwordMaximumLength(),
                'regex:/\A[A-Za-z0-9_-]+\z/',
                'confirmed',
            ],
        ];
    }

    /**
     * Returns the localized messages of the password form.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        $lengthMessage = __('ui.registration.password_length', ['maximum' => $this->passwordMaximumLength()]);

        return [
            'currentPassword.required' => __('ui.account.credentials_current_password_required'),
            'currentPassword.max' => __('ui.account.credentials_current_password_incorrect'),
            'password.required' => __('ui.registration.password_required'),
            'password.min' => $lengthMessage,
            'password.max' => $lengthMessage,
            'password.regex' => __('ui.account.credentials_legacy_characters'),
            'password.confirmed' => __('ui.account.credentials_password_confirmation'),
        ];
    }

    /**
     * Returns the validated current password.
     */
    public function currentPassword(): string
    {
        return (string) $this->validated('currentPassword');
    }

    /**
     * Returns the validated new password.
     */
    public function newPassword(): string
    {
        return (string) $this->validated('password');
    }

    /**
     * Returns the longest password the game client can send.
     */
    private function passwordMaximumLength(): int
    {
        return app(GameVersionProfile::class)->capabilities()->accountPasswordMaximumLength;
    }
}
