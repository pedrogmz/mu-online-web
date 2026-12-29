<?php

namespace App\Game\OpenMu;

/**
 * Asks OpenMU for login tickets with an API key that can do nothing else.
 */
final readonly class OpenMuLoginTicketApi
{
    /**
     * Creates the ticket issuer with the shared API client.
     */
    public function __construct(private OpenMuApiClient $client) {}

    /**
     * Issues one ticket, or returns null when the account received too many in a short time.
     *
     * The caller must have authenticated the account: OpenMU trusts the login name it receives here.
     *
     * @throws OpenMuApiUnavailable When OpenMU did not issue a ticket.
     */
    public function issue(string $loginName): ?OpenMuLoginTicket
    {
        $response = $this->client->send(
            'POST',
            'accounts/'.rawurlencode($loginName).'/login-tickets',
            (string) config('services.openmu.login_ticket_key'),
        );

        if ($response->status() === 429) {
            return null;
        }

        $token = $response->json('token');
        $expiresAt = $response->json('expiresAt');

        if ($response->status() !== 201 || ! is_string($token) || $token === '' || ! is_string($expiresAt)) {
            throw $this->client->unexpectedAnswer('login-tickets', $response);
        }

        return new OpenMuLoginTicket($token, $expiresAt);
    }
}
