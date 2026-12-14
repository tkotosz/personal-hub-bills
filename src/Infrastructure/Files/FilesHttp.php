<?php

declare(strict_types=1);

namespace App\Infrastructure\Files;

use App\Domain\BillFiles;
use App\Domain\StoredFile;
use RuntimeException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * The service's folder in the platform's files service (personal-hub contract/files.md: its HTTP
 * API on the platform network; a service reads and writes its own folder, `bills/`). Every
 * request carries the service's token.
 */
final readonly class FilesHttp implements BillFiles
{
    /** How many `name (n)` tries a move makes before it gives up. */
    private const int CLASHES = 50;

    public function __construct(private HttpClientInterface $http, private string $url, private string $token)
    {
    }

    public function waiting(): array
    {
        $files = [];
        $after = null;
        do {
            $query = ['deep' => 'true', 'limit' => '1000'];
            if ($after !== null) {
                $query['after'] = $after;
            }
            $response = $this->request('GET', '/list/' . self::IMPORT, ['query' => $query]);
            if ($this->status($response) === 404) {
                return [];
            }
            $page = $this->json($response, 200);
            foreach (is_array($page['items'] ?? null) ? $page['items'] : [] as $item) {
                $file = is_array($item) && ($item['type'] ?? null) === 'file' ? self::file($item) : null;
                if ($file !== null) {
                    $files[] = $file;
                }
            }
            $after = is_string($page['next'] ?? null) ? $page['next'] : null;
        } while ($after !== null);
        usort($files, static fn (StoredFile $a, StoredFile $b): int => strcmp($a->path, $b->path));

        return $files;
    }

    public function find(string $fileId): ?StoredFile
    {
        if ($fileId === '' || str_contains($fileId, '/')) {
            return null;
        }
        $response = $this->request('HEAD', '/ids/' . rawurlencode($fileId));
        $status = $this->status($response);
        if ($status === 404 || $status === 403) {
            return null;
        }
        if ($status !== 200) {
            throw new RuntimeException("files answered $status for file $fileId");
        }
        try {
            $headers = $response->getHeaders(false);
        } catch (ExceptionInterface $exception) {
            throw new RuntimeException('files is down: ' . $exception->getMessage(), 0, $exception);
        }
        $header = $headers['x-file-path'][0] ?? '';
        if ($header === '') {
            return null;
        }
        $path = implode('/', array_map(rawurldecode(...), explode('/', $header)));
        $etag = trim($headers['etag'][0] ?? '', '"');

        return new StoredFile($fileId, $path, $headers['content-type'][0] ?? null, $etag === '' ? null : $etag);
    }

    public function bytes(string $fileId): string
    {
        $response = $this->request('GET', '/ids/' . rawurlencode($fileId));
        try {
            if ($response->getStatusCode() !== 200) {
                throw new RuntimeException("files answered {$response->getStatusCode()} for file $fileId");
            }

            return $response->getContent();
        } catch (ExceptionInterface $exception) {
            throw new RuntimeException('files is down: ' . $exception->getMessage(), 0, $exception);
        }
    }

    public function moveTo(StoredFile $file, string $folder): StoredFile
    {
        $name = $file->name();
        $dot = strrpos($name, '.');
        [$stem, $extension] = $dot === false || $dot === 0 ? [$name, ''] : [
            substr($name, 0, $dot),
            substr($name, $dot),
        ];
        for ($n = 1; $n <= self::CLASHES; ++$n) {
            $to = $n === 1 ? "$folder/$name" : "$folder/$stem ($n)$extension";
            if ($to === $file->path) {
                return $file;
            }
            $response = $this->request(
                'POST',
                '/move',
                ['json' => ['from' => $file->path, 'to' => $to, 'overwrite' => false]],
            );
            $status = $this->status($response);
            if ($status === 409) {
                continue;
            }
            $moved = self::file($this->json($response, 200));

            return $moved ?? throw new RuntimeException("files moved {$file->path} but did not say where");
        }
        throw new RuntimeException("No free name for {$file->path} in $folder");
    }

    public function delete(StoredFile $file): void
    {
        $status = $this->status($this->request('DELETE', '/files/' . self::encoded($file->path)));
        if ($status !== 204 && $status !== 404) {
            throw new RuntimeException("files answered $status deleting {$file->path}");
        }
    }

    public function put(string $path, string $bytes, string $mediaType): StoredFile
    {
        $response = $this->request('PUT', '/files/' . self::encoded($path), [
            'body' => $bytes,
            'headers' => ['authorization' => 'Bearer ' . $this->token, 'content-type' => $mediaType],
        ]);
        $status = $this->status($response);
        $file = self::file($this->json($response, $status === 201 ? 201 : 200));

        return $file ?? throw new RuntimeException("files wrote $path but did not say where");
    }

    /** @param array<array-key, mixed> $json a file's JSON (contract/files.md) */
    private static function file(array $json): ?StoredFile
    {
        $id = $json['id'] ?? null;
        $path = $json['path'] ?? null;
        if (!is_string($id) || $id === '' || !is_string($path) || $path === '') {
            return null;
        }

        return new StoredFile(
            $id,
            $path,
            is_string($json['mediaType'] ?? null) ? $json['mediaType'] : null,
            is_string($json['sha256'] ?? null) ? $json['sha256'] : null,
        );
    }

    /** @param array<string, mixed> $options */
    private function request(string $method, string $path, array $options = []): ResponseInterface
    {
        try {
            return $this->http->request($method, $this->url . $path, [
                'headers' => ['authorization' => 'Bearer ' . $this->token],
                'timeout' => 60,
                ...$options,
            ]);
        } catch (ExceptionInterface $exception) {
            throw new RuntimeException('files is down: ' . $exception->getMessage(), 0, $exception);
        }
    }

    private function status(ResponseInterface $response): int
    {
        try {
            return $response->getStatusCode();
        } catch (ExceptionInterface $exception) {
            throw new RuntimeException('files is down: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /** @return array<array-key, mixed> */
    private function json(ResponseInterface $response, int $expected): array
    {
        try {
            if ($response->getStatusCode() !== $expected) {
                throw new RuntimeException("files answered {$response->getStatusCode()}");
            }

            return $response->toArray();
        } catch (ExceptionInterface $exception) {
            throw new RuntimeException('files is down: ' . $exception->getMessage(), 0, $exception);
        }
    }

    private static function encoded(string $path): string
    {
        return implode('/', array_map(rawurlencode(...), explode('/', $path)));
    }
}
