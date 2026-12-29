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

        return new OpenMuAccount($accountName, $accountState);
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
     * Calls one website function with the key limited to them.
     *
     * @param  array<string, string>  $payload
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
