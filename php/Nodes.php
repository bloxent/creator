<?php

declare(strict_types=1);

namespace Creator;

use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Daemon\DaemonConnection;
use Throwable;

/** Each machine with what is promised on it and what is really there. */
final class Nodes
{
    /** @return list<array<string, mixed>> */
    public static function all(): array
    {
        return Node::query()->selectRaw('nodes.*')->withCount('servers')->selectSub(Server::query()->whereColumn('node_id', 'nodes.id')->selectRaw('coalesce(sum(memory), 0)'), 'sum_memory')
            ->selectSub(Server::query()->whereColumn('node_id', 'nodes.id')->selectRaw('coalesce(sum(disk), 0)'), 'sum_disk')->selectSub(Server::query()->whereColumn('node_id', 'nodes.id')->selectRaw('coalesce(sum(cpu), 0)'), 'sum_cpu')
            ->orderBy('name')->get()->map(function (Node $node): array {
                $memory = Place::memory($node);
                $disk = Place::disk($node);

                return ['id' => $node->id, 'name' => $node->name, 'servers' => (int) $node->getAttribute('servers_count'), 'away' => (bool) $node->maintenance_mode, 'memory' => $memory === PHP_INT_MAX ? null : $memory, 'disk' => $disk === PHP_INT_MAX ? null : $disk,
                    'promised' => ['memory' => (int) $node->getAttribute('sum_memory'), 'disk' => (int) $node->getAttribute('sum_disk'), 'cpu' => (int) $node->getAttribute('sum_cpu')], 'running' => Options::running() ? Runs::onNode($node) : null,
                    'free' => $node->allocations()->whereNull('server_id')->count()];
            })->all();
    }

    /** What the machine says of itself. Null: no answer. @return array<string, int|null>|null */
    public static function real(Node $node): ?array
    {
        return Cache::remember("creator:real:$node->id", 15, function () use ($node): ?array {
            try {
                $connection = DaemonConnection::forNode($node);
                $system = json_decode($connection->request('GET', '/api/system', ['query' => ['v' => 2], 'timeout' => 8])->body(), true) ?: [];
                $body = $connection->request('GET', '/api/servers', ['timeout' => 12])->body();
            } catch (Throwable) {
                return ['memory' => null];
            }
            $sum = fn (string $what): int => preg_match_all("/\"$what\":(\d+)/", $body, $found) > 0 ? (int) array_sum($found[1]) : 0;

            return ['memory' => isset($system['system']['memory_bytes']) ? (int) round($system['system']['memory_bytes'] / 1048576) : null, 'cpu' => isset($system['system']['cpu_threads']) ? 100 * (int) $system['system']['cpu_threads'] : null,
                'used' => (int) round($sum('memory_bytes') / 1048576), 'disk' => (int) round($sum('disk_bytes') / 1048576), 'on' => substr_count($body, '{"state":"running"') + substr_count($body, '{"state":"starting"')];
        });
    }

    /** If everybody took everything their shares allow. Null: somebody has a share without a limit. */
    public static function shares(string $what): ?int
    {
        // The largest number an owner should know before it happens. Reads people in small parts.
        $sum = 0;
        $rows = Shares::all()->filter(fn (Share $one): bool => ! $one->over());
        if ($rows->isEmpty()) {
            return 0;
        }
        foreach (\Pterodactyl\Models\User::query()->lazyById(500) as $user) {
            $limit = Shares::of($user)->limits[$what];
            if ($limit === null) {
                return null;
            }
            $sum += $limit;
        }

        return $sum;
    }
}
