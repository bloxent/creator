<?php

declare(strict_types=1);

namespace Creator;

use Pterodactyl\Contracts\Servers\DeletesServers;
use Pterodactyl\Contracts\Servers\UpdatesServerBuild;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Throwable;

/** Another size, or the end. Only the owner of a server, and only for one that was made here. */
final class Change
{
    /** Bytes in the megabyte of the panel. */
    private const int MB = 1024 * 1024;

    public static function own(User $user, string $id): Made
    {
        $made = Made::query()->with('server')->where('user_id', $user->id)->whereHas('server', fn ($server) => $server->where('uuidShort', $id)->where('owner_id', $user->id))->first();

        return $made ?? throw new Refused('not_yours');
    }

    /** What a form for another size needs. @return array<string, mixed> */
    public static function form(User $user, Made $made): array
    {
        $server = $made->server;
        $shares = Shares::of($user);
        $game = self::game($made, $server);
        $size = Count::size($server, $made->ports);

        return [
            'size' => $size, 'least' => self::least($game, $size), 'most' => self::most($game, $size, $shares->limits),
            'taken' => ['disk' => self::disk($server), 'databases' => $server->databases()->count(), 'backups' => $server->backups()->count(), 'ports' => max(0, $server->allocations()->count() - $made->ports)],
            'left' => self::left($user, $shares, $server), 'split' => Count::split($server), 'open' => (bool) Options::get('resize'),
        ];
    }

    /** @param array<string, mixed> $asked */
    public static function resize(User $user, Made $made, array $asked): void
    {
        Options::fresh();
        Options::get('resize') || throw new Refused('resize_off');
        array_diff(array_keys($asked), Share::AMOUNTS) === [] || throw new Refused('changed');
        Lock::person($user->id, function () use ($user, $made, $asked): void {
            // Everything anew behind the lock: somebody may have changed the server a moment ago.
            $server = Server::query()->with('node')->findOrFail($made->server_id);
            $server->owner_id === $user->id || throw new Refused('not_yours');
            $server->status === null && $server->transfer === null && $made->refresh()->status === Made::READY || throw new Refused('server_busy');
            Count::split($server) && throw new Refused('split');
            $before = Count::size($server, $made->ports);
            $wish = [];
            foreach ([...Game::SIZES, ...Game::EXTRAS] as $what) {
                $wish[$what] = isset($asked[$what]) ? (int) $asked[$what] : $before[$what];
            }
            // Only an administrator gives a server without limits, and only an administrator takes that back.
            foreach (Game::SIZES as $what) {
                $before[$what] > 0 || $wish[$what] === 0 || throw new Refused('endless');
            }
            if ($wish === $before) {
                return;
            }
            $shares = Shares::of($user);
            $game = self::game($made, $server);
            [$least, $most] = [self::least($game, $before), self::most($game, $before, array_fill_keys(Share::AMOUNTS, null))];
            foreach (Game::SIZES as $what) {
                if ($wish[$what] !== $before[$what] && ($wish[$what] < $least[$what] || $wish[$what] > $most[$what])) {
                    throw new Refused("size_$what", ['least' => Words::much($what, $least[$what]), 'most' => Words::much($what, $most[$what])]);
                }
            }
            self::grows($user, $shares, $server, $before, $wish);
            self::shrinks($made, $server, $before, $wish);

            app(UpdatesServerBuild::class)->update($server, [
                'memory' => $wish['memory'], 'cpu' => $wish['cpu'], 'disk' => $wish['disk'], 'swap' => $server->swap, 'io' => $server->io, 'threads' => $server->threads, 'oom_disabled' => $server->oom_disabled,
                'database_limit' => $wish['databases'], 'backup_limit' => $wish['backups'], 'allocation_limit' => $made->ports + $wish['ports'],
            ]);
            $changed = array_filter($wish, fn (int $much, string $what): bool => $much !== $before[$what], ARRAY_FILTER_USE_BOTH);
            Activity::event('server:creator.resize')->actor($user)->subject($server)->property('what', implode(', ', array_map(fn (string $what, int $much): string => "$what: ".Words::much($what, $before[$what]).' > '.Words::much($what, $much), array_keys($changed), $changed)))->log();
        });
    }

    public static function delete(User $user, Made $made, string $name): void
    {
        Options::fresh();
        Options::get('delete') || throw new Refused('delete_off');
        Lock::person($user->id, function () use ($user, $made, $name): void {
            $server = Server::query()->findOrFail($made->server_id);
            $server->owner_id === $user->id || throw new Refused('not_yours');
            trim($name) === trim((string) $server->name) || throw new Refused('name');
            // While it is installed the node cannot let go of it cleanly.
            $server->status !== Server::STATUS_INSTALLING && $server->transfer === null || throw new Refused('server_busy');
            try {
                app(DeletesServers::class)->delete($server);
            } catch (DaemonConnectionException) {
                throw new Refused('node_away');
            }
            Activity::event('user:creator.delete')->actor($user)->subject($user)->property('name', (string) $server->name)->log();
        });
    }

    /** @param array<string, int> $before @param array<string, int> $wish */
    private static function grows(User $user, Shares $shares, Server $server, array $before, array $wish): void
    {
        $others = Count::of($user, $server->id);
        foreach (Share::AMOUNTS as $what) {
            if ($what === 'servers' || $wish[$what] <= $before[$what] || $shares->limits[$what] === null) {
                continue;
            }
            $breathes = Options::running() && in_array($what, Count::BREATHES, true);
            $short = ($breathes ? 0 : $others->all[$what]) + $wish[$what] - $shares->limits[$what];
            $short > 0 && throw new Refused("short_$what", ['missing' => Words::much($what, $short)]);
            // It runs at this moment, and would then take more than is free beside the others that run.
            if ($breathes && Runs::has($server->id) && $shares->runs[$what] !== null && ($short = $others->on[$what] + $wish[$what] - $shares->runs[$what]) > 0) {
                throw new Refused('size_running', ['missing' => Words::much($what, $short)]);
            }
        }
        // The machine has to have the room as well.
        $node = Node::query()->findOrFail($server->node_id);
        $sum = Server::query()->where('node_id', $node->id)->whereKeyNot($server->id)->selectRaw('coalesce(sum(memory), 0) as memory, coalesce(sum(disk), 0) as disk')->first();
        $promise = Options::running() ? max(100, (int) Options::get('promise')) : 100;
        if (($wish['memory'] > $before['memory'] && Place::memory($node) !== PHP_INT_MAX && ($sum->memory + $wish['memory'] > Place::memory($node) * $promise / 100 || $wish['memory'] > Place::memory($node))) || ($wish['disk'] > $before['disk'] && $sum->disk + $wish['disk'] > Place::disk($node))) {
            throw new Refused('no_room_here');
        }
    }

    /** @param array<string, int> $before @param array<string, int> $wish */
    private static function shrinks(Made $made, Server $server, array $before, array $wish): void
    {
        if ($wish['disk'] < $before['disk']) {
            $taken = self::disk($server) ?? throw new Refused('disk_unknown');
            // A little air, or the server could not write its next log line.
            $taken * 1.05 > $wish['disk'] && throw new Refused('disk_full', ['taken' => Words::much('disk', $taken)]);
        }
        foreach (['databases' => $server->databases()->count(), 'backups' => $server->backups()->count(), 'ports' => $server->allocations()->count() - $made->ports] as $what => $has) {
            $wish[$what] < $before[$what] && $has > $wish[$what] && throw new Refused("has_$what", ['count' => $has]);
        }
    }

    /** Megabytes the files take, as the node says. Null: it does not answer, or has not measured yet. */
    private static function disk(Server $server): ?int
    {
        try {
            $bytes = Daemon::server($server)->details()['utilization']['disk_bytes'] ?? null;

            return is_int($bytes) ? (int) ceil($bytes / self::MB) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** The game of the egg it has now: another extension may have changed it since. Else the one it was made with. */
    private static function game(Made $made, Server $server): ?Game
    {
        return Game::query()->where('egg_id', $server->egg_id)->orderByRaw('id = ? desc', [$made->game_id ?? 0])->first() ?? Game::query()->find($made->game_id);
    }

    /** Whoever was given less or more by an administrator may keep that. @param array<string, int> $size @return array<string, int> */
    private static function least(?Game $game, array $size): array
    {
        return array_combine(Game::SIZES, array_map(fn (string $what): int => $game === null ? $size[$what] : min($size[$what], max(1, (int) $game->rule('least')[$what])), Game::SIZES));
    }

    /** @param array<string, int> $size @param array<string, int|null> $limits @return array<string, int> */
    private static function most(?Game $game, array $size, array $limits): array
    {
        return array_combine(Game::SIZES, array_map(fn (string $what): int => $game === null ? $size[$what] : max($size[$what], min((int) $game->rule('most')[$what], $limits[$what] ?? PHP_INT_MAX)), Game::SIZES));
    }

    /** What this server could have at most, beside the others. Null: no limit. @return array<string, int|null> */
    private static function left(User $user, Shares $shares, Server $server): array
    {
        $all = Count::of($user, $server->id)->all;

        return array_combine(Share::AMOUNTS, array_map(fn (string $what): ?int => $shares->limits[$what] === null ? null : max(0, $shares->limits[$what] - (Options::running() && in_array($what, Count::BREATHES, true) ? 0 : $all[$what])), Share::AMOUNTS));
    }
}
