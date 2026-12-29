<?php

namespace App\Game\OpenMu;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use SensitiveParameter;

/**
 * Sends requests to the OpenMU admin panel; each caller brings the API key limited to its own functions.
 */
final readonly class OpenMuApiClient
{
    /**
     * Creates the client with Laravel's HTTP factory.
     */
    public function __construct(private HttpFactory $http) {}

    /**
     * Sends one authenticated request without retrying, because a mutation must not run twice.
     *
     * @param  array<string, string|int>  $payload  The query of a GET request, or the JSON body of any other.
     *
     * @throws OpenMuApiUnavailable When the API is not configured or not reachable.
     */
    public function send(
        string $method,
        string $path,
        #[SensitiveParameter] string $apiKey,
        #[SensitiveParameter] array $payload = [],
    ): Response {
        $baseUrl = rtrim((string) config('services.openmu.url'), '/');

        if ($baseUrl === '' || $apiKey === '') {
            Log::error('The OpenMU API address or key is not configured.', ['path' => $path]);

            throw new OpenMuApiUnavailable('The OpenMU API is not configured.');
        }

        $request = $this->request($baseUrl, $apiKey);

        try {
            return match ($method) {
                'GET' => $request->get($path, $payload),
                'PUT' => $request->put($path, $payload),
                default => $request->post($path, $payload),
            };
        } catch (ConnectionException $exception) {
            Log::warning('The OpenMU API is unreachable.', ['path' => $path]);

            throw new OpenMuApiUnavailable('The OpenMU API is unreachable.', previous: $exception);
        }
    }

    /**
     * Logs an answer outside the API contract without its body and returns the matching failure.
     */
    public function unexpectedAnswer(string $path, Response $response): OpenMuApiUnavailable
    {
        Log::error('The OpenMU API returned an unexpected answer.', [
            'path' => $path,
            'status' => $response->status(),
        ]);

        return new OpenMuApiUnavailable('The OpenMU API returned an unexpected answer.');
    }

    /**
     * Prepares the JSON request; redirects stay off so the key never follows one to another host.
     */
    private function request(string $baseUrl, #[SensitiveParameter] string $apiKey): PendingRequest
    {
        $timeoutSeconds = max(1, (int) config('services.openmu.timeout_seconds', 10));

        return $this->http
            ->baseUrl($baseUrl.'/api')
            ->withHeaders(['X-Api-Key' => $apiKey])
            ->withoutRedirecting()
            ->acceptJson()
            ->asJson()
            ->connectTimeout(3)
            ->timeout($timeoutSeconds);
    }
}
