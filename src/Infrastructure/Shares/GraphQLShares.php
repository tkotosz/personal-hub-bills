<?php

declare(strict_types=1);

namespace App\Infrastructure\Shares;

use App\Domain\Shares;
use Exception;
use RuntimeException;
use Safe\DateTimeImmutable;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Links from the platform's shares service: its admin subgraph called directly with the service's
 * token (personal-hub-shares: a service may share a file it may read itself; the owner sees the
 * link in the admin app as made by bills).
 */
final readonly class GraphQLShares implements Shares
{
    private const string CREATE = 'mutation ($input: CreateShareInput!) { createShare(input: $input) '
        . '{ share { url expiresAt } userErrors { code message } } }';

    public function __construct(private HttpClientInterface $http, private string $url, private string $token)
    {
    }

    public function create(string $fileId, int $days): array
    {
        try {
            $response = $this->http->request('POST', $this->url, [
                'headers' => ['authorization' => 'Bearer ' . $this->token],
                'json' => [
                    'query' => self::CREATE,
                    'variables' => ['input' => ['fileId' => $fileId, 'expiresInDays' => $days]],
                ],
                'timeout' => 30,
            ]);
            $body = $response->toArray(false);
        } catch (ExceptionInterface $exception) {
            throw new RuntimeException('shares is down: ' . $exception->getMessage(), 0, $exception);
        }
        $data = is_array($body['data'] ?? null) ? $body['data'] : [];
        $payload = is_array($data['createShare'] ?? null) ? $data['createShare'] : [];
        $share = is_array($payload['share'] ?? null) ? $payload['share'] : [];
        $url = $share['url'] ?? null;
        if (!is_string($url) || $url === '') {
            $errors = is_array($body['errors'] ?? null) ? $body['errors'] : [];
            $userErrors = is_array($payload['userErrors'] ?? null) ? $payload['userErrors'] : [];
            $first = $errors[0] ?? $userErrors[0] ?? null;
            $message = is_array($first) && is_string($first['message'] ?? null) ? $first['message'] : 'no link';
            throw new RuntimeException("shares made no link: $message");
        }
        try {
            $expires = is_string($share['expiresAt'] ?? null) ? new DateTimeImmutable($share['expiresAt']) : null;
        } catch (Exception) {
            $expires = null;
        }

        return ['url' => $url, 'expiresAt' => $expires];
    }
}
