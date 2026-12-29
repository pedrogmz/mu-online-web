<?php

namespace App\Auth;

use App\Auth\Exceptions\AccountLoginUnavailable;
use App\Game\OpenMu\OpenMuApiUnavailable;
use App\Game\OpenMu\OpenMuCharacter;
use App\Game\OpenMu\OpenMuWebsiteApi;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\UserProvider;
use SensitiveParameter;

/**
 * Authenticates players through the OpenMU website API instead of a game database.
 */
final readonly class OpenMuAccountUserProvider implements UserProvider
{
    /**
     * Creates the provider with the OpenMU API client.
     */
    public function __construct(private OpenMuWebsiteApi $websiteApi) {}

    /**
     * Restores the account named by the server-side session.
     *
     * The website API has no account lookup without a password, so a later ban or password change does not
     * end this session. OpenMU checks bans itself whenever the account enters the game.
     */
    public function retrieveById(mixed $identifier): ?Authenticatable
    {
        $loginName = (string) $identifier;

        return $loginName === '' ? null : $this->account($loginName, blocked: false);
    }

    /**
     * Declines persistent-cookie authentication because OpenMU stores no such token.
     */
    public function retrieveByToken(mixed $identifier, #[SensitiveParameter] mixed $token): ?Authenticatable
    {
        return null;
    }

    /**
     * Ignores persistent-cookie token updates because remember-me login is disabled.
     */
    public function updateRememberToken(Authenticatable $user, #[SensitiveParameter] mixed $token): void {}

    /**
     * Returns the account only after OpenMU accepted its password.
     *
     * @param  array<string, mixed>  $credentials
     *
     * @throws AccountLoginUnavailable When OpenMU did not decide about the credentials.
     */
    public function retrieveByCredentials(#[SensitiveParameter] array $credentials): ?Authenticatable
    {
        $username = $credentials['username'] ?? null;
        $password = $credentials['password'] ?? null;

        if (! is_string($username) || $username === '' || ! is_string($password) || $password === '') {
            return null;
        }

        try {
            $account = $this->websiteApi->login($username, $password);
        } catch (OpenMuApiUnavailable $exception) {
            throw new AccountLoginUnavailable(previous: $exception);
        }

        return $account === null
            ? null
            : $this->account($account->loginName, $account->isBanned(), $account->characters);
    }

    /**
     * Rejects banned accounts; the password was already verified by retrieveByCredentials().
     *
     * @param  array<string, mixed>  $credentials
     */
    public function validateCredentials(Authenticatable $user, #[SensitiveParameter] array $credentials): bool
    {
        return $user instanceof GameAccount && ! $user->blocked;
    }

    /**
     * Performs no rehash because OpenMU owns the password hash.
     *
     * @param  array<string, mixed>  $credentials
     */
    public function rehashPasswordIfRequired(
        Authenticatable $user,
        #[SensitiveParameter] array $credentials,
        bool $force = false,
    ): void {}

    /**
     * Builds the session identity, which never carries a password or an email address.
     *
     * @param  list<OpenMuCharacter>  $characters
     */
    private function account(string $loginName, bool $blocked, array $characters = []): GameAccount
    {
        return new GameAccount(
            guid: null,
            username: $loginName,
            displayName: $loginName,
            email: null,
            blocked: $blocked,
            vip: false,
            password: '',
            signInCharacters: $characters,
        );
    }
}
