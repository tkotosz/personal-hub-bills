<?php

declare(strict_types=1);

namespace App\Tests\Ports\Shares;

use App\Infrastructure\Shares\GraphQLShares;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

use function Safe\json_decode;

/** A port test of the links from the shares service: the mutation it sends with the service's token, and the answers it reads. */
final class GraphQLSharesTest extends TestCase
{
    public function testALinkIsMadeForAFile(): void
    {
        $sent = [];
        $answer = static function (string $method, string $url, array $options) use (&$sent): JsonMockResponse {
            $sent = [$method, $url, $options];

            return new JsonMockResponse(['data' => ['createShare' => [
                'share' => ['url' => 'https://share.example/t1', 'expiresAt' => '2027-01-13T10:00:00.000Z'],
                'userErrors' => [],
            ]]]);
        };

        $shares = new GraphQLShares(new MockHttpClient($answer), 'http://shares:8080/graphql/admin', 'bills.token');
        $link = $shares->create('z1', 30);

        self::assertSame('https://share.example/t1', $link['url']);
        self::assertSame('2027-01-13', $link['expiresAt']?->format('Y-m-d'));
        self::assertSame(['POST', 'http://shares:8080/graphql/admin'], [$sent[0], $sent[1]]);
        $options = $sent[2];
        self::assertIsArray($options);
        self::assertContains(
            'authorization: Bearer bills.token',
            is_array($options['headers'] ?? null) ? $options['headers'] : [],
        );
        $body = json_decode(is_string($options['body'] ?? null) ? $options['body'] : '{}', true);
        self::assertIsArray($body);
        self::assertSame(['input' => ['fileId' => 'z1', 'expiresInDays' => 30]], $body['variables'] ?? null);
    }

    public function testARefusalThrowsWithItsMessage(): void
    {
        $http = new MockHttpClient(new JsonMockResponse(['data' => ['createShare' => [
            'share' => null,
            'userErrors' => [['code' => 'FORBIDDEN', 'message' => 'Not your file']],
        ]]]));

        try {
            new GraphQLShares($http, 'http://shares:8080/graphql/admin', 'bills.token')->create('z1', 30);
            self::fail('A refusal made a link');
        } catch (RuntimeException $refused) {
            self::assertSame('shares made no link: Not your file', $refused->getMessage());
        }
    }

    public function testSharesBeingDownThrows(): void
    {
        $http = new MockHttpClient(new JsonMockResponse([], ['http_code' => 502]));

        $this->expectException(RuntimeException::class);
        new GraphQLShares($http, 'http://shares:8080/graphql/admin', 'bills.token')->create('z1', 30);
    }
}
