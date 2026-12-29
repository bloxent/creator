<?php

declare(strict_types=1);

namespace Creator;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Daemon\DaemonConnection;
use Throwable;

/**
 * Compares what runs with what has a place. One question for each machine. Places of servers that went off are given back, and a server that runs
 * without a place, by a way the door does not see (a container started by hand, a panel that was away), gets one or is stopped.
 */
final class Watch implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 80;

    public int $uniqueFor = 120;

    public function handle(): void
    {
        gc_collect_cycles();
        $options = Options::fresh();
        if (! Runs::watched()) {
            return;
        }
        $until = microtime(true) + 50;
        $all = true;
        foreach (Node::query()->whereIn('id', Count::everybody()->select('servers.node_id'))->orderBy('id')->get() as $node) {
            // One that did not answer is left alone for a while.
            if (microtime(true) > $until || Cache::has("creator:away:$node->id")) {
                $all = false;

                continue;
            }
            $states = self::states($node);
            if ($states === null) {
                Cache::put("creator:away:$node->id", 1, 180);
                $all = false;

                continue;
            }
            $this->compare($node, $states, (bool) $options['adopt'], $until);
        }
        // Everything that ran when the way of counting was changed has been taken over.
        if ($options['adopt'] && $all) {
            Options::save(['adopt' => false]);
        }
    }

    /** @param array<string, string> $states */
    private function compare(Node $node, array $states, bool $adopt, float $until): void
    {
        $lines = DB::table('creator_runs')->join('servers', 'servers.id', '=', 'creator_runs.server_id')->where('servers.node_id', $node->id)->get(['server_id', 'at', 'seen', 'uuid'])->keyBy('server_id');
        foreach ($lines as $line) {
            $server = Server::query()->find($line->server_id);
            $server === null || ! isset($states[$line->uuid]) || Runs::look($server, $line, $states[$line->uuid]);
        }
        $on = array_keys(array_filter($states, fn (string $state): bool => in_array($state, ['running', 'starting'], true)));
        foreach (array_chunk($on, 500) as $some) {
            foreach (Count::everybody()->with(['user', 'node'])->whereIn('servers.uuid', $some)->when(Options::running() && ! Shares::anyStrictEnd(), fn ($servers) => $servers->whereNotIn('servers.id', DB::table('creator_runs')->select('server_id')))->get() as $server) {
                if (microtime(true) > $until) {
                    return;
                }
                $adopt && Options::running() ? Runs::force($server) : Runs::right($server);
            }
        }
        DB::table('creator_runs')->whereNotIn('server_id', Server::query()->select('id'))->delete();
    }

    /** The state of every server of a machine, by its long name. Null: no answer. @return array<string, string>|null */
    public static function states(Node $node): ?array
    {
        try {
            $body = DaemonConnection::forNode($node)->request('GET', '/api/servers', ['timeout' => 12])->body();
        } catch (Throwable) {
            return null;
        }
        // Not json_decode of the whole: a machine with two thousand servers answers several megabytes, and a worker has 128 for everything.
        $states = [];
        $length = strlen($body);
        for ($at = 0; ($at = strpos($body, '{"state":"', $at)) !== false && $at < $length;) {
            $end = strpos($body, '"', $at + 10);
            $state = substr($body, $at + 10, (int) $end - $at - 10);
            $next = strpos($body, '{"state":"', (int) $end) ?: $length;
            if (preg_match('/"uuid":"([0-9a-f-]{36})"/', substr($body, $at, $next - $at), $found) === 1) {
                $states[$found[1]] = $state;
            }
            $at = (int) $end;
        }

        return $states;
    }
}
