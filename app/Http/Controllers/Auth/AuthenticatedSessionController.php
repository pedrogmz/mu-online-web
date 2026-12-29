<?php

namespace App\Http\Controllers\Auth;

use App\Auth\Exceptions\AccountLoginUnavailable;
use App\Auth\GameAccount;
use App\Game\OpenMu\OpenMuSignInCharacters;
use App\Game\Versions\Contracts\GameVersionProfile;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Referrals\Actions\RecordAccountAddress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Creates and destroys secure player sessions backed by MuOnline accounts.
 */
final class AuthenticatedSessionController extends Controller
{
    /**
     * Displays the bilingual player login screen.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Authenticates a game account and rotates the session identifier.
     *
     * @throws ValidationException When the credentials or account state are invalid.
     */
    public function store(
        LoginRequest $request,
        RecordAccountAddress $recordAccountAddress,
        GameVersionProfile $versionProfile,
        OpenMuSignInCharacters $signInCharacters,
    ): RedirectResponse {
        $credentials = $request->safe()->only([
            'username',
            'password',
        ]);

        try {
            $authenticated = Auth::attempt($credentials);
        } catch (AccountLoginUnavailable $exception) {
            throw ValidationException::withMessages([
                'username' => $exception->userMessage(),
            ]);
        }

        if (! $authenticated) {
            throw ValidationException::withMessages([
                'username' => __('ui.auth.failed'),
            ]);
        }

        $request->session()->regenerate();
        $account = Auth::user();

        if ($account instanceof GameAccount && $versionProfile->capabilities()->accountsThroughApi) {
            $signInCharacters->store($account->signInCharacters);
        }

        rescue(fn () => $recordAccountAddress->handle(
            accountId: (string) Auth::id(),
            ipAddress: $request->ip(),
        ));

        return redirect()->intended(route('account.dashboard', absolute: false));
    }

    /**
     * Ends the player session and rotates the cross-site request forgery token.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
