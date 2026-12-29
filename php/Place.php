<?php

declare(strict_types=1);

namespace Creator;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;

/** Finds a machine and its ports for a new server. Nobody who makes one has a say in it, except for what the owner has opened in the game. */
final readonly class Place
{
    /** @param list<int> $more @param array<string, string> $values */
    private function __construct(public int $node, public int $port, public array $more, public array $values) {}

    /** @param array<string, int> $size */
    public static function find(Game $game, array $size): self
    {
        $nodes = self::nodes($game);
        $nodes->isEmpty() && throw new Refused('no_node');
        $room = $nodes->filter(fn (Node $node): bool => self::holds($node, $size));
        $room->isEmpty() && throw new Refused('no_room');
        // The emptiest machine first.
        foreach ($room->sortBy(fn (Node $node): float => $node->getAttribute('sum_memory') / max(1, self::memory($node))) as $node) {
            $found = self::ports($node->id, $game);
            if ($found !== null) {
                return $found;
            }
        }
        throw new Refused('no_port');
    }

    /** @return Collection<int, Node> */
    public static function nodes(Game $game): Collection
    {
        $wanted = $game->rule('nodes');
        $egg = $game->egg ?? throw new Refused('egg');

        // Chosen by the owner; else like the panel: public ones, and only those meant for this egg.
        return Node::query()->select('nodes.*')->selectSub(Server::query()->whereColumn('node_id', 'nodes.id')->selectRaw('coalesce(sum(memory), 0)'), 'sum_memory')
            ->selectSub(Server::query()->whereColumn('node_id', 'nodes.id')->selectRaw('coalesce(sum(disk), 0)'), 'sum_disk')
            ->when($wanted !== [], fn ($query) => $query->whereIn('nodes.id', $wanted), fn ($query) => $query->where('nodes.public', true)->forEggTags($egg->tagSlugs())->forDeployTags([]))
            ->get()->where('maintenance_mode', false)->values()->toBase();
    }

    /** Megabytes of memory the panel lets this machine give away; PHP_INT_MAX without a limit. */
    public static function memory(Node $node): int
    {
        return (int) $node->memory === 0 || $node->memory_overallocate < 0 ? PHP_INT_MAX : (int) floor($node->memory * (1 + $node->memory_overallocate / 100));
    }

    public static function disk(Node $node): int
    {
        return (int) $node->disk === 0 || $node->disk_overallocate < 0 ? PHP_INT_MAX : (int) floor($node->disk * (1 + $node->disk_overallocate / 100));
    }

    /** @param array<string, int> $size */
    private static function holds(Node $node, array $size): bool
    {
        // Only where servers give their memory back may more be promised than there is. The disk is never promised twice.
        $promise = Options::running() ? max(100, (int) Options::get('promise')) : 100;
        $memory = self::memory($node);

        return ($memory === PHP_INT_MAX || $node->getAttribute('sum_memory') + $size['memory'] <= $memory * $promise / 100) && $node->getAttribute('sum_disk') + $size['disk'] <= self::disk($node)
            // Alone it has to fit in any case.
            && $size['memory'] <= $memory;
    }

    private static function ports(int $node, Game $game): ?self
    {
        $wanted = $game->rule('ports');
        $ranges = self::ranges((string) $game->rule('range'));
        /** @var array<string, array<int, int>> $free by address: port to id */
        $free = [];
        foreach (DB::table('allocations')->where('node_id', $node)->whereNull('server_id')->orderBy('port')->limit(20_000)->get(['id', 'ip', 'port']) as $one) {
            $free[$one->ip][(int) $one->port] = (int) $one->id;
        }
        foreach ($free as $ports) {
            foreach ($ports as $port => $id) {
                if ($ranges !== [] && ! array_any($ranges, fn (array $range): bool => $port >= $range[0] && $port <= $range[1])) {
                    continue;
                }
                $found = self::beside($ports, $port, $wanted);
                if ($found !== null) {
                    $values = [];
                    foreach ($wanted as $place => $want) {
                        empty($want['env']) || $values[$want['env']] = (string) $found[$place];
                    }

                    return new self($node, $id, array_map(fn (int $one): int => $ports[$one], $found), $values);
                }
            }
        }

        return null;
    }

    /** The other ports of the game on the same address, or null when one of them is taken. @param array<int, int> $ports @param list<array<string, mixed>> $wanted @return list<int>|null */
    private static function beside(array $ports, int $first, array $wanted): ?array
    {
        $found = [];
        // First those that have to stand at a certain distance, or one of the others could take their place.
        foreach ($wanted as $place => $want) {
            if (isset($want['offset'])) {
                $port = $first + (int) $want['offset'];
                if (! isset($ports[$port]) || $port === $first || in_array($port, $found, true)) {
                    return null;
                }
                $found[$place] = $port;
            }
        }
        foreach ($wanted as $place => $want) {
            if (! isset($want['offset'])) {
                $port = array_find(array_keys($ports), fn (int $one): bool => $one !== $first && ! in_array($one, $found, true));
                if ($port === null) {
                    return null;
                }
                $found[$place] = $port;
            }
        }
        ksort($found);

        return array_values($found);
    }

    /** @return list<array{0: int, 1: int}> */
    public static function ranges(string $text): array
    {
        $all = [];
        foreach (array_filter(array_map(trim(...), explode(',', $text))) as $one) {
            [$low, $high] = [...array_map(intval(...), explode('-', $one)), null];
            $all[] = [$low, $high ?? $low];
        }

        return $all;
    }
}
