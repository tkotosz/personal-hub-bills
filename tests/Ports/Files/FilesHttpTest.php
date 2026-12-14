<?php

declare(strict_types=1);

namespace App\Tests\Ports\Files;

use App\Domain\StoredFile;
use App\Infrastructure\Files\FilesHttp;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_decode;

/**
 * A port test of the service's folder in files (personal-hub contract/files.md): the requests it
 * makes, with the service's token, and how it reads files' answers.
 */
final class FilesHttpTest extends TestCase
{
    /** @var list<array{string, string, string}> method, URL, body */
    private array $requests = [];

    public function testTheDropFolderIsListedPageByPageItsFilesOnly(): void
    {
        $files = $this->files([
            new JsonMockResponse(['items' => [
                [
                    'type' => 'file',
                    'id' => 'f2',
                    'path' => 'bills/import/b.pdf',
                    'mediaType' => 'application/pdf',
                    'sha256' => 'bb',
                ],
                ['type' => 'directory', 'path' => 'bills/import/old'],
            ], 'next' => 'c1']),
            new JsonMockResponse(
                ['items' => [['type' => 'file', 'id' => 'f1', 'path' => 'bills/import/old/a.pdf']], 'next' => null],
            ),
        ]);

        self::assertEquals(
            [
                new StoredFile('f2', 'bills/import/b.pdf', 'application/pdf', 'bb'),
                new StoredFile('f1', 'bills/import/old/a.pdf', null, null),
            ],
            $files->waiting(),
        );
        self::assertSame('GET', $this->requests[0][0]);
        self::assertStringEndsWith('/list/bills/import?deep=true&limit=1000', $this->requests[0][1]);
        self::assertStringEndsWith('&after=c1', $this->requests[1][1]);
    }

    public function testNoDropFolderIsNothingWaiting(): void
    {
        self::assertSame([], $this->files([new MockResponse('', ['http_code' => 404])])->waiting());
    }

    public function testAFileIsFoundAndReadByItsId(): void
    {
        $files = $this->files([
            new MockResponse('', ['response_headers' => [
                'x-file-path' => 'bills/p1/sz%C3%A1mla%201.pdf',
                'etag' => '"abc"',
                'content-type' => 'application/pdf',
            ]]),
            new MockResponse('%PDF'),
            new MockResponse('', ['http_code' => 404]),
        ]);

        self::assertEquals(new StoredFile('f1', 'bills/p1/számla 1.pdf', 'application/pdf', 'abc'), $files->find('f1'));
        self::assertSame('%PDF', $files->bytes('f1'));
        self::assertNull($files->find('f9'));
        self::assertSame(['HEAD', 'http://files:8080/ids/f1'], [$this->requests[0][0], $this->requests[0][1]]);
        self::assertSame(['GET', 'http://files:8080/ids/f1'], [$this->requests[1][0], $this->requests[1][1]]);
    }

    public function testAMoveKeepsTheNameOrNumbersItOnAClash(): void
    {
        $files = $this->files([
            new MockResponse('', ['http_code' => 409]),
            new JsonMockResponse(['id' => 'f1', 'path' => 'bills/p1/bill (2).pdf']),
        ]);

        $moved = $files->moveTo(new StoredFile('f1', 'bills/import/bill.pdf', null), 'bills/p1');

        self::assertSame('bills/p1/bill (2).pdf', $moved->path);
        self::assertSame(
            ['from' => 'bills/import/bill.pdf', 'to' => 'bills/p1/bill.pdf', 'overwrite' => false],
            json_decode($this->requests[0][2], true),
        );
        self::assertSame(
            ['from' => 'bills/import/bill.pdf', 'to' => 'bills/p1/bill (2).pdf', 'overwrite' => false],
            json_decode($this->requests[1][2], true),
        );
    }

    public function testAFileIsWrittenAndDeleted(): void
    {
        $files = $this->files([
            new JsonMockResponse(['id' => 'z1', 'path' => 'bills/statements/p1/2026-11.zip'], ['http_code' => 201]),
            new MockResponse('', ['http_code' => 204]),
        ]);

        self::assertSame('z1', $files->put('bills/statements/p1/2026-11.zip', 'PK', 'application/zip')->id);
        $files->delete(new StoredFile('f1', 'bills/import/a b.pdf', null));

        self::assertSame(['PUT', 'http://files:8080/files/bills/statements/p1/2026-11.zip', 'PK'], $this->requests[0]);
        self::assertSame(['DELETE', 'http://files:8080/files/bills/import/a%20b.pdf', ''], $this->requests[1]);
    }

    public function testFilesBeingDownThrows(): void
    {
        $this->expectException(RuntimeException::class);
        $this->files([new MockResponse('', ['http_code' => 500])])->waiting();
    }

    /** @param list<MockResponse> $responses */
    private function files(array $responses): FilesHttp
    {
        $answer = function (string $method, string $url, array $options) use (&$responses): MockResponse {
            $headers = is_array($options['headers'] ?? null) ? $options['headers'] : [];
            self::assertContains('authorization: Bearer bills.token', $headers);
            $body = $options['body'] ?? '';
            $this->requests[] = [$method, $url, is_string($body) ? $body : ''];

            return array_shift($responses) ?? throw new RuntimeException('No more answers');
        };

        return new FilesHttp(new MockHttpClient($answer), 'http://files:8080', 'bills.token');
    }
}
