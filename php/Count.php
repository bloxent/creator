<?php

declare(strict_types=1);

namespace Creator;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionRepository;

/**
 * What a person has. Always read from the servers themselves and never from what we remember: whoever changed a server, and by which way,
 * it counts with what it has now. A server without a limit (0) can only come from an administrator and takes nothing.
 */
final readonly class Count
{
    /** What counts only while a server runs, if the owner wants it so. */
    public const array BREATHES = ['memory', 'cpu'];

    /**
     * @param  array<string, int>  $all  everything, also what is off, with wishes that wait
     * @param  array<string, int>  $on  memory and processor of what runs
     */
    private function __construct(public array $all, public array $on) {}

    public static function of(User $user, ?int $without = null): self
    {
        $all = array_fill_keys(Share::AMOUNTS, 0);
        $on = array_fill_keys(self::BREATHES, 0);
        $servers = self::servers($user)->when($without !== null, fn (Builder $some) => $some->whereKeyNot($without))
            ->get(['id', 'memory', 'cpu', 'disk', 'database_limit', 'backup_limit', 'allocation_limit']);
        $own = Made::query()->whereIn('server_id', $servers->modelKeys())->pluck('ports', 'server_id');
        $runs = array_flip(DB::table('creator_runs')->whereIn('server_id', $servers->modelKeys())->pluck('server_id')->all());
        foreach ($servers as $server) {
            foreach (self::size($server, (int) ($own[$server->id] ?? 1)) as $what => $much) {
                $all[$what] += $much;
                isset($on[$what], $runs[$server->id]) && $on[$what] += $much;
            }
            $all['servers']++;
        }
        foreach (Made::pending($user->id)->get() as $wish) {
            foreach (Share::AMOUNTS as $what) {
                $all[$what] += $what === 'servers' ? 1 : (int) ($wish->spec['size'][$what] ?? 0);
            }
        }

        return new self($all, $on);
    }

    /** @return array<string, int> */
    public static function size(Server $server, int $ports): array
    {
        return ['memory' => max(0, (int) $server->memory), 'cpu' => max(0, (int) $server->cpu), 'disk' => max(0, (int) $server->disk), 'databases' => (int) $server->database_limit, 'backups' => (int) $server->backup_limit,
            'ports' => max(0, (int) $server->allocation_limit - $ports)];
    }

    /**
     * What is missing for a server of this size.
     *
     * @param  array<string, int|null>  $limits
     * @param  array<string, int>  $size
     * @return array<string, int>
     */
    public function missing(array $limits, array $size): array
    {
        $missing = [];
        foreach (Share::AMOUNTS as $what) {
            if ($limits[$what] === null) {
                continue;
            }
            $wish = $what === 'servers' ? 1 : (int) ($size[$what] ?? 0);
            // What only counts while it runs: a server has to fit on its own, however many there are.
            $has = Options::running() && in_array($what, self::BREATHES, true) ? 0 : $this->all[$what];
            $short = $has + $wish - $limits[$what];
            // Whoever is over the limit already can still have a server without databases.
            if ($short > 0 && $wish > 0) {
                $missing[$what] = $short;
            }
        }

        return $missing;
    }

    /**
     * The servers of a person that count: those made here, their parts when Splitter cut them, and all others if the owner wants it.
     *
     * @return Builder<Server>
     */
    public static function servers(User $user): Builder
    {
        return self::counted(Server::query()->where('servers.owner_id', $user->id), ! $user->root_admin);
    }

    /** @param Builder<Server> $servers @return Builder<Server> */
    private static function counted(Builder $servers, bool $may): Builder
    {
        // What broke off gave its share back, although its rest may still wait for the node.
        $servers->whereNotIn('servers.id', Made::query()->where('status', Made::CLEARING)->whereNotNull('server_id')->select('server_id'));
        if ($may && Options::get('count_all')) {
            return $servers;
        }

        return $servers->where(function (Builder $any): void {
            $any->whereIn('servers.id', Made::query()->whereNotNull('server_id')->select('server_id'));
            if (self::splitter()) {
                $any->orWhereIn('servers.id', DB::table('splitter_parts')->join('splitter_families', 'splitter_families.id', '=', 'splitter_parts.family_id')
                    ->whereIn('splitter_families.server_id', Made::query()->whereNotNull('server_id')->select('server_id'))->whereNotNull('splitter_parts.server_id')->select('splitter_parts.server_id'));
            }
        });
    }

    /** Whether this server takes from a share at all. */
    public static function covers(Server $server): bool
    {
        return $server->user !== null && self::servers($server->user)->whereKey($server->id)->exists();
    }

    /** All servers that count, of everybody. @return Builder<Server> */
    public static function everybody(): Builder
    {
        $made = self::counted(Server::query(), false);

        return Options::get('count_all') ? Server::query()->where(fn (Builder $any) => $any->whereIn('servers.id', $made->select('servers.id'))->orWhereHas('user', fn ($user) => $user->where('root_admin', false))) : $made;
    }

    /** Is it cut into parts by our Splitter, or a part? Then its size belongs to that extension. */
    public static function split(Server $server): bool
    {
        return self::splitter() && (DB::table('splitter_families')->where('server_id', $server->id)->exists() || DB::table('splitter_parts')->where('server_id', $server->id)->exists());
    }

    private static function splitter(): bool
    {
        return app(ExtensionRepository::class)->isAvailable('splitter');
    }

    /**
     * The newest servers that do not fit into what is allowed any more. The oldest stay.
     *
     * @param  array<string, int|null>  $limits
     * @return list<int>
     */
    public static function surplus(User $user, array $limits): array
    {
        $what = Options::running() ? ['servers', 'disk'] : ['servers', 'disk', 'memory', 'cpu'];
        $sum = array_fill_keys($what, 0);
        $over = [];
        foreach (self::servers($user)->orderBy('servers.id')->get(['id', 'memory', 'cpu', 'disk']) as $server) {
            $next = [];
            foreach ($what as $one) {
                $next[$one] = $sum[$one] + ($one === 'servers' ? 1 : (int) $server->getAttribute($one));
            }
            if (array_any($what, fn (string $one): bool => $limits[$one] !== null && $next[$one] > $limits[$one])) {
                $over[] = $server->id;
            } else {
                $sum = $next;
            }
        }

        return $over;
    }
}
