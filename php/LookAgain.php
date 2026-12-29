<?php

declare(strict_types=1);

namespace Creator;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;

/**
 * Some seconds after a question of a node. Was it a start with a place, the place learns here that the server really runs: from then on it is
 * given back at once when the server goes off, also after half a minute. Was it none, but the server runs all the same, it is put right.
 */
final class LookAgain implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 40;

    public function __construct(public int $server, public int $look = 1) {}

    public function handle(): void
    {
        gc_collect_cycles();
        Options::fresh();
        $server = Server::query()->with(['user', 'node'])->find($this->server);
        if ($server === null || ! Runs::watched()) {
            return;
        }
        $line = DB::table('creator_runs')->where('server_id', $server->id)->first(['at', 'seen']);
        if ($line === null) {
            Runs::right($server);

            return;
        }
        // A large server takes a while before the node calls it a start: its files get their owner first.
        if (! $line->seen && ! Runs::look($server, $line) && $this->look < 4 && ! DB::table('creator_runs')->where(['server_id' => $server->id, 'seen' => true])->exists()) {
            self::dispatch($server->id, $this->look + 1)->delay(10 * $this->look);
        }
    }
}
