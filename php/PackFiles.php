<?php

declare(strict_types=1);

namespace Creator;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Pterodactyl\Models\Server;
use Throwable;

/** Takes the files of a server into a game that was copied from it. */
final class PackFiles implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 85;

    public function __construct(public int $game, public int $server) {}

    public function handle(): void
    {
        gc_collect_cycles();
        $game = Game::query()->find($this->game);
        $server = Server::query()->with('node')->find($this->server);
        if ($game === null || ($game->files['state'] ?? '') !== 'packing') {
            return;
        }
        try {
            $server ?? throw new Refused('copy_failed');
            $files = Files::pack($server) + ['state' => 'ready', 'at' => now()->getTimestamp(), 'from' => $server->name];
        } catch (Throwable $trouble) {
            $trouble instanceof Refused || report($trouble);
            $this->say(['state' => 'failed', 'problem' => $trouble instanceof Refused ? $trouble->word : 'copy_failed']);

            return;
        }
        // The game was deleted meanwhile.
        $this->say($files) || Files::forget($files['path']);
    }

    /** A worker that was stopped runs none of the above. */
    public function failed(): void
    {
        $this->say(['state' => 'failed', 'problem' => 'copy_failed']);
    }

    /** @param array<string, mixed> $files */
    private function say(array $files): bool
    {
        return Game::query()->whereKey($this->game)->where('files->state', 'packing')->update(['files' => json_encode($files + ['path' => '', 'bytes' => 0, 'at' => now()->getTimestamp()], JSON_THROW_ON_ERROR)]) === 1;
    }
}
