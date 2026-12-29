<?php

declare(strict_types=1);

namespace Creator;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Throwable;

/**
 * "Only what runs counts." A server that runs, or may start at this moment, has a line in creator_runs. Before every start, by whatever way, the node
 * (Wings) asks the panel for the settings of the server; there a line is given, or the node gets no settings and does not start it (see Door).
 * All lines are given one after the other, so two starts at the same moment never both take the last place.
 */
final class Runs
{
    /** So long a start may take until the node calls it one: files are written and rights are set before that. */
    private const int YOUNG = 180;

    /** Whether starts have to be looked at at all. */
    public static function watched(): bool
    {
        return Options::running() || Shares::anyStrictEnd();
    }

    /**
     * Takes a place for this server, or says why there is none. Asks the nodes only when it is needed: servers that went off in the meantime
     * give their place back.
     */
    public static function take(Server $server): ?Refused
    {
        $no = self::enter($server);
        if ($no === null || $no->word === 'share_over' || $no->word === 'no_share') {
            return $no;
        }

        return self::tidy($server) ? self::enter($server) : $no;
    }

    /** The same question without taking the place. */
    public static function ask(Server $server): ?Refused
    {
        $no = self::enter($server, false);
        if ($no === null || $no->word === 'share_over' || $no->word === 'no_share') {
            return $no;
        }

        return self::tidy($server) ? self::enter($server, false) : $no;
    }

    /** What is there already is taken over as it is. */
    public static function force(Server $server): void
    {
        DB::table('creator_runs')->insertOrIgnore(['server_id' => $server->id, 'at' => now()->getTimestamp(), 'seen' => true]);
    }

    public static function has(int $server): bool
    {
        return DB::table('creator_runs')->where('server_id', $server)->exists();
    }

    public static function drop(int $server): void
    {
        DB::table('creator_runs')->where('server_id', $server)->delete();
    }

    private static function enter(Server $server, bool $take = true): ?Refused
    {
        return DB::transaction(function () use ($server, $take): ?Refused {
            // Everybody who counts waits here for the one before.
            DB::table('creator_options')->where('id', 2)->lockForUpdate()->value('id');
            $server = Server::query()->with('user')->find($server->id);
            if ($server?->user === null) {
                return null;
            }
            $no = self::why($server);
            if ($no === null && $take && Options::running()) {
                DB::table('creator_runs')->updateOrInsert(['server_id' => $server->id], ['at' => now()->getTimestamp(), 'seen' => false]);
            }

            return $no;
        }, 5);
    }

    private static function why(Server $server): ?Refused
    {
        $shares = Shares::of($server->user);
        if ($shares->strictEnd() && in_array($server->id, Count::surplus($server->user, $shares->limits), true)) {
            return new Refused('share_over');
        }
        if (! Options::running()) {
            return null;
        }
        if ($shares->share === null && $shares->ended === null) {
            return new Refused('no_share');
        }
        $on = Count::of($server->user, $server->id)->on;
        foreach (Count::BREATHES as $what) {
            $limit = $shares->runs[$what];
            $wish = max(0, (int) $server->getAttribute($what));
            if ($limit !== null && $wish > 0 && $on[$what] + $wish > $limit) {
                return $wish > $limit ? new Refused('too_large') : new Refused("full_$what", ['missing' => Words::much($what, $on[$what] + $wish - $limit)]);
            }
        }

        return self::nodeHolds($server) ? null : new Refused('node_full');
    }

    /** More may be promised than the machine has. What really runs has to fit. */
    private static function nodeHolds(Server $server): bool
    {
        $node = $server->node;
        if ($node === null || (int) $node->memory === 0 || (int) $node->memory_overallocate < 0) {
            return true;
        }

        return self::onNode($node, $server->id) + max(0, (int) $server->memory) <= $node->memory * (1 + $node->memory_overallocate / 100);
    }

    /** Memory of everything on this machine that runs or always counts. */
    public static function onNode(Node $node, ?int $without = null): int
    {
        return (int) Server::query()->where('node_id', $node->id)->when($without !== null, fn ($some) => $some->whereKeyNot($without))
            ->where(fn ($some) => $some->whereIn('id', DB::table('creator_runs')->select('server_id'))->orWhereNotIn('id', Count::everybody()->select('servers.id')))->sum('memory');
    }

    /** Servers of the same person, or on the same machine when that is the trouble, that are off without us knowing it. Did anything become free? */
    private static function tidy(Server $server): bool
    {
        $freed = false;
        $until = microtime(true) + 8;
        $lines = DB::table('creator_runs')->join('servers', 'servers.id', '=', 'creator_runs.server_id')->where('servers.id', '!=', $server->id)
            ->where(fn ($some) => $some->where('servers.owner_id', $server->owner_id)->orWhere('servers.node_id', $server->node_id))->orderByRaw('servers.owner_id = ? desc', [$server->owner_id])->limit(40)->get(['server_id', 'at', 'seen']);
        foreach ($lines as $line) {
            if (microtime(true) > $until) {
                break;
            }
            $other = Server::query()->with('node')->find($line->server_id);
            $freed = ($other !== null && self::look($other, $line)) || $freed;
        }

        return $freed;
    }

    /** Is a server with a place off? Then it gives the place back. @return bool whether it did */
    public static function look(Server $server, object $line, ?string $state = null): bool
    {
        $state ??= self::state($server);
        if ($state === null) {
            // The node says nothing. What nobody knows keeps its place.
            return false;
        }
        if ($state !== 'offline') {
            $line->seen || DB::table('creator_runs')->where('server_id', $server->id)->update(['seen' => true]);

            return false;
        }
        if (! $line->seen && $line->at > now()->getTimestamp() - self::YOUNG) {
            return false;
        }

        // Only the line we looked at: one that was given anew in the meantime is another start.
        return DB::table('creator_runs')->where('server_id', $server->id)->where('at', $line->at)->delete() === 1;
    }

    /** What the node says at this moment, or null when it does not answer. */
    public static function state(Server $server): ?string
    {
        try {
            $state = Daemon::server($server)->details()['state'] ?? null;

            return is_string($state) ? $state : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** One server that runs and has no place: it gets one, or it is stopped and everybody who needs to know hears it. */
    public static function right(Server $server): void
    {
        if (! self::watched() || $server->status !== null || $server->transfer !== null || ! Count::covers($server) || (Options::running() && self::has($server->id))) {
            return;
        }
        if (in_array(self::state($server), [null, 'offline', 'stopping'], true)) {
            return;
        }
        $no = self::take($server);
        if ($no === null) {
            return;
        }
        Daemon::server($server)->power('stop');
        self::note($server, $no, 'righted');
        if (Cache::add("creator:righted:$server->id", 1, 3600)) {
            Tell::righted($server, $no);
        }
    }

    /** What the page says about a start that was held. */
    public static function note(Server $server, Refused $no, string $event = 'held'): void
    {
        Cache::put("creator:held:$server->id", ['word' => $no->word, 'facts' => $no->facts, 'at' => now()->getTimestamp()], 1800);
        // A schedule or a program may try it every minute. The log needs it once in a while.
        if (Cache::add("creator:logged:$event:$server->id", 1, 600)) {
            Activity::event("server:creator.$event")->subject($server)->property('why', $no->say('en'))->log();
        }
    }

    /** @return array{word: string, facts: array<string, mixed>, at: int}|null */
    public static function held(Server $server): ?array
    {
        $held = Cache::get("creator:held:$server->id");

        return is_array($held) ? $held : null;
    }

    /**
     * Which of the running servers could make room for this one, for somebody who may stop them.
     *
     * @return array{memory: int, cpu: int, servers: list<array{id: string, name: string|null, memory: int, cpu: int, can: bool}>}
     */
    public static function room(User $user, Server $server): array
    {
        $shares = Shares::of($server->user);
        $on = Count::of($server->user, $server->id)->on;
        $short = fn (string $what): int => $shares->runs[$what] === null ? 0 : max(0, $on[$what] + (int) $server->getAttribute($what) - $shares->runs[$what]);

        return ['memory' => $short('memory'), 'cpu' => $short('cpu'), 'servers' => Count::servers($server->user)->whereKeyNot($server->id)->whereIn('servers.id', DB::table('creator_runs')->select('server_id'))->orderBy('name')->get()
            ->map(function (Server $one) use ($user): array {
                // A helper of one server does not learn the names of the others.
                $sees = $user->root_admin || $one->owner_id === $user->id || $user->can('control.stop', $one);

                return ['id' => $sees ? $one->uuidShort : '', 'name' => $sees ? $one->name : null, 'memory' => (int) $one->memory, 'cpu' => (int) $one->cpu, 'can' => $user->can('control.stop', $one)];
            })->values()->all()];
    }
}
