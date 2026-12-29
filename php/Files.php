<?php

declare(strict_types=1);

namespace Creator;

use GuzzleHttp\Psr7\Utils;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Daemon\DaemonConnection;

/** The files of a copied server: packed once by its node, kept by the panel, and unpacked on every new server of that game. Never read into memory. */
final class Files
{
    /** The largest pack, in bytes. A worker of the queue has little more than a minute for one step. */
    public const int MOST = 1024 * 1024 * 1024;

    private const int TIME = 70;

    public static function folder(): string
    {
        return storage_path('app/creator');
    }

    /** @return array{path: string, bytes: int} */
    public static function pack(Server $server): array
    {
        $base = "/api/servers/$server->uuid/files";
        $node = DaemonConnection::forNode($server->node);
        $list = json_decode($node->request('GET', "$base/list-directory", ['query' => ['directory' => '/']])->body(), true, 16, JSON_THROW_ON_ERROR);
        // What our own extensions keep there belongs to the old server.
        $names = array_values(array_filter(array_column($list, 'name'), fn (mixed $name): bool => is_string($name) && ! in_array($name, ['.trash'], true) && ! str_starts_with($name, '.creator')));
        $names === [] && throw new Refused('copy_empty');
        $packed = json_decode($node->request('POST', "$base/compress", ['json' => ['root' => '/', 'files' => $names], 'timeout' => self::TIME])->body(), true, 8, JSON_THROW_ON_ERROR);
        $name = (string) ($packed['name'] ?? '');
        $name === '' && throw new Refused('copy_failed');
        try {
            (int) ($packed['size'] ?? 0) > self::MOST && throw new Refused('copy_large');
            File::ensureDirectoryExists(self::folder());
            $path = self::folder().'/'.Str::random(32).'.tar.gz';
            try {
                self::plain($server)->timeout(self::TIME)->withOptions(['sink' => $path])->get("$base/contents", ['file' => "/$name"])->throw();
            } catch (\Throwable $trouble) {
                File::delete($path);
                throw $trouble;
            }
        } finally {
            rescue(fn () => $node->request('POST', "$base/delete", ['json' => ['root' => '/', 'files' => [$name]]]));
        }

        return ['path' => basename($path), 'bytes' => (int) filesize($path)];
    }

    public static function put(Game $game, Server $server): void
    {
        $path = self::folder().'/'.basename((string) ($game->files['path'] ?? ''));
        is_file($path) || throw new Refused('files_gone');
        $base = "/api/servers/$server->uuid/files";
        $node = DaemonConnection::forNode($server->node);
        $name = '.creator.tar.gz';
        $stream = fopen($path, 'rb') ?: throw new Refused('files_gone');
        self::plain($server)->timeout(self::TIME)->withBody(Utils::streamFor($stream), 'application/octet-stream')->post("$base/write?file=".rawurlencode("/$name"))->throw();
        try {
            $node->request('POST', "$base/decompress", ['json' => ['root' => '/', 'file' => $name], 'timeout' => self::TIME]);
        } finally {
            rescue(fn () => $node->request('POST', "$base/delete", ['json' => ['root' => '/', 'files' => [$name]]]));
        }
    }

    public static function forget(?string $path): void
    {
        $path === null || File::delete(self::folder().'/'.basename($path));
    }

    /** With the same key and address as the panel's own connection, which can only send texts. */
    private static function plain(Server $server): \Illuminate\Http\Client\PendingRequest
    {
        return Http::baseUrl($server->node->getConnectionAddress())->withToken($server->node->getDecryptedKey())->connectTimeout((int) config('pterodactyl.guzzle.connect_timeout'))->withOptions(['verify' => App::isProduction()]);
    }
}
