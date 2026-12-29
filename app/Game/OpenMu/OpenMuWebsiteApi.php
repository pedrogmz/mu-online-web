<?php

namespace App\Game\OpenMu;

use App\Auth\Exceptions\AccountLoginUnavailable;
use Illuminate\Http\Client\Response;
use SensitiveParameter;

/**
 * Calls the website API of the OpenMU admin panel with a restricted API key.
 *
 * OpenMU owns the accounts: it checks and hashes passwords, so this application never reads its database.
 */
final readonly class OpenMuWebsiteApi
{
    /** The most ranked characters OpenMU returns. */
    private const int RANKING_SIZE = 100;

    /**
     * Creates the client with the shared API client.
     */
    public function __construct(private OpenMuApiClient $client) {}

    /**
     * Verifies one password and returns its account, or null when the credentials are wrong.
     *
     * @throws AccountLoginUnavailable When OpenMU locked the account after too many failed logins.
     * @throws OpenMuApiUnavailable When OpenMU did not decide about the credentials.
     */
    public function login(string $loginName, #[SensitiveParameter] string $password): ?OpenMuAccount
    {
        $response = $this->send('POST', 'login', [
            'loginName' => $loginName,
            'password' => $password,
        ]);

        if ($response->status() === 429) {
            throw new AccountLoginUnavailable(max(1, (int) $response->header('Retry-After')));
        }

        // A rejected API key answers 401 as well, but only a wrong password carries this status.
        if ($response->status() === 401 && $response->json('status') === 'Failed') {
            return null;
        }

        $accountName = $response->json('loginName');
        $accountState = $response->json('state');

        if (! $response->ok() || ! is_string($accountName) || $accountName === '' || ! is_string($accountState)) {
            throw $this->client->unexpectedAnswer('login', $response);
        }

        $characters = $response->json('characters');

        return new OpenMuAccount(
            loginName: $accountName,
            state: $accountState,
            characters: OpenMuCharacter::listFromAnswer(is_array($characters) ? $characters : []),
        );
    }

    /**
     * Creates one account that can enter the game right away; returns false when the name is taken.
     *
     * @throws OpenMuApiUnavailable When OpenMU did not confirm the result.
     */
    public function register(
        string $loginName,
        #[SensitiveParameter] string $password,
        string $email,
    ): bool {
        $response = $this->send('POST', 'accounts', [
            'loginName' => $loginName,
            'password' => $password,
            'eMail' => $email,
        ]);

        return match ($response->status()) {
            201 => true,
            409 => false,
            default => throw $this->client->unexpectedAnswer('accounts', $response),
        };
    }

    /**
     * Reads the state and population of every game server.
     *
     * @throws OpenMuApiUnavailable When OpenMU did not return a status.
     */
    public function status(): OpenMuServerStatus
    {
        $response = $this->send('GET', 'status');
        $servers = $response->json('servers');

        if (! $response->ok() || ! is_array($servers)) {
            throw $this->client->unexpectedAnswer('status', $response);
        }

        $onlineServers = array_filter(
            $servers,
            static fn (mixed $server): bool => is_array($server) && ($server['isOnline'] ?? false) === true,
        );

        return new OpenMuServerStatus(
            isOnline: $onlineServers !== [],
            players: (int) $response->json('players'),
            capacity: (int) array_sum(array_column($onlineServers, 'maximumPlayers')),
        );
    }

    /**
     * Reads the hundred best characters, of every class or of one class line.
     *
     * @return list<array{name: string, className: string, level: int, masterLevel: int, resets: int, guildName: string|null, mapName: string|null}>
     *
     * @throws OpenMuApiUnavailable When OpenMU did not return a ranking.
     */
    public function ranking(?int $classNumber): array
    {
        $response = $this->send('GET', 'ranking', [
            'count' => self::RANKING_SIZE,
            ...($classNumber === null ? [] : ['class' => $classNumber]),
        ]);
        $characters = $response->json();

        if (! $response->ok() || ! is_array($characters)) {
            throw $this->client->unexpectedAnswer('ranking', $response);
        }

        return array_map(get_object_vars(...), OpenMuCharacter::listFromAnswer($characters));
    }

    /**
     * Reads the leaderboard of one mini game, for one level or for all of them.
     *
     * @return list<array{name: string, className: string, points: int, bestScore: int, plays: int}>
     *
     * @throws OpenMuApiUnavailable When OpenMU did not return a leaderboard.
     */
    public function miniGameRanking(string $miniGame, ?int $level): array
    {
        $response = $this->send('GET', 'minigames/ranking', [
            'type' => $miniGame,
            ...($level === null ? [] : ['level' => $level]),
        ]);
        $entries = $response->json('entries');

        // An older OpenMU ignores the level and answers with the scores of all of them.
        $answersLevel = $level === null || $response->json('level') === $level;

        if (! $response->ok() || ! is_array($entries) || ! $answersLevel) {
            throw $this->client->unexpectedAnswer('minigames/ranking', $response);
        }

        $scores = [];

        foreach ($entries as $entry) {
            $scores[] = [
                'name' => (string) ($entry['characterName'] ?? ''),
                'className' => (string) ($entry['className'] ?? ''),
                'points' => (int) ($entry['totalScore'] ?? 0),
                'bestScore' => (int) ($entry['bestScore'] ?? 0),
                'plays' => (int) ($entry['gameCount'] ?? 0),
            ];
        }

        return $scores;
    }

    /**
     * Reads the next start of the scheduled events of every started game server.
     *
     * @return array<mixed>
     *
     * @throws OpenMuApiUnavailable When OpenMU did not return the events.
     */
    public function events(): array
    {
        $response = $this->send('GET', 'events');
        $servers = $response->json();

        if (! $response->ok() || ! is_array($servers)) {
            throw $this->client->unexpectedAnswer('events', $response);
        }

        return $servers;
    }

    /**
     * Reads one public character, or returns null when it does not exist.
     *
     * @throws OpenMuApiUnavailable When OpenMU did not decide whether the character exists.
     */
    public function character(string $characterName): ?OpenMuCharacter
    {
        $response = $this->send('GET', 'characters/'.rawurlencode($characterName));

        if ($response->notFound()) {
            return null;
        }

        $character = $response->json();

        if (! $response->ok() || ! is_array($character) || ! is_string($character['name'] ?? null)) {
            throw $this->client->unexpectedAnswer('characters', $response);
        }

        return OpenMuCharacter::fromAnswer($character);
    }

    /**
     * Replaces the password of an account that is not in the game.
     *
     * @throws AccountLoginUnavailable When OpenMU locked the account after too many wrong passwords.
     * @throws OpenMuApiUnavailable When OpenMU did not confirm the result.
     */
    public function changePassword(
        string $loginName,
        #[SensitiveParameter] string $currentPassword,
        #[SensitiveParameter] string $newPassword,
    ): OpenMuPasswordChange {
        $response = $this->send('PUT', 'accounts/'.rawurlencode($loginName).'/password', [
            'currentPassword' => $currentPassword,
            'newPassword' => $newPassword,
        ]);

        if ($response->status() === 429) {
            throw new AccountLoginUnavailable(max(1, (int) $response->header('Retry-After')));
        }

        return match ([$response->status(), $response->json('status')]) {
            [204, null] => OpenMuPasswordChange::Changed,
            [401, 'Failed'] => OpenMuPasswordChange::CurrentPasswordWrong,
            [409, 'AccountOnline'] => OpenMuPasswordChange::AccountOnline,
            [409, 'OfflineLeveling'] => OpenMuPasswordChange::OfflineLeveling,
            default => throw $this->client->unexpectedAnswer('accounts/password', $response),
        };
    }

    /**
     * Calls one website function with the key limited to them.
     *
     * @param  array<string, string|int>  $payload
     *
     * @throws OpenMuApiUnavailable When the API is not configured or not reachable.
     */
    private function send(string $method, string $path, #[SensitiveParameter] array $payload = []): Response
    {
        return $this->client->send(
            $method,
            'website/'.$path,
            (string) config('services.openmu.website_key'),
            $payload,
        );
    }
}
