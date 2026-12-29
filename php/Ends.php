<?php

declare(strict_types=1);

namespace Creator;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Contracts\Servers\DeletesServers;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Throwable;

/** A share ends: a warning a week and a day before, a word at the end, and then what the owner has chosen. Nothing is deleted without the switch for it. */
final class Ends implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** After the last warning at least so long. */
    public const int WARNED = 3 * 86_400;

    public int $tries = 1;

    public int $timeout = 80;

    public int $uniqueFor = 600;

    public function handle(): void
    {
        gc_collect_cycles();
        Options::fresh();
        $until = microtime(true) + 60;
        foreach (Share::query()->whereNotNull('ends_at')->where('ends_at', '<', now()->getTimestamp() + 7 * 86_400)->orderBy('id')->get() as $share) {
            foreach (Clock::people($share) as $user) {
                if (microtime(true) > $until) {
                    return;
                }
                try {
                    self::one($share, $user);
                } catch (Throwable $trouble) {
                    // The next person is not to blame for it.
                    report($trouble);
                }
            }
        }
    }

    public static function one(Share $share, User $user): void
    {
        $now = now()->getTimestamp();
        $shares = Shares::of($user);
        if (! $share->over()) {
            // Only the one that counts for this person, and only when it will be missed.
            if ($shares->share?->id === $share->id) {
                $left = $share->ends_at - $now;
                $left <= 86_400 ? self::once($share, $user, 'day', fn (): bool => Tell::ends($user, $share)) : self::once($share, $user, 'week', fn (): bool => Tell::ends($user, $share));
            }

            return;
        }
        if ($shares->ended?->id !== $share->id) {
            return;
        }
        self::once($share, $user, 'end', fn (): bool => Tell::ended($user));
        if ($share->after === 'keep') {
            return;
        }
        $over = Count::surplus($user, $shares->limits);
        if ($over === []) {
            return;
        }
        foreach (Server::query()->with('node')->whereKey($over)->whereNull('status')->get() as $server) {
            if (! in_array(Runs::state($server), [null, 'offline', 'stopping'], true)) {
                Daemon::server($server)->power('stop');
                Runs::note($server, new Refused('share_over'), 'righted');
            }
        }
        $at = $share->deletesAt();
        if ($at === null) {
            return;
        }
        $servers = Made::query()->with('server')->where('status', Made::READY)->whereIn('server_id', $over)->get();
        if ($servers->isEmpty()) {
            return;
        }
        // The last warning has to have gone out, and lie three days back. If nothing can be sent, nothing is deleted.
        $told = DB::table('creator_told')->where(['share_id' => $share->id, 'user_id' => $user->id, 'what' => 'delete', 'ends_at' => $share->ends_at])->value('at');
        if ($told === null) {
            if ($now >= $at - self::WARNED) {
                self::once($share, $user, 'delete', fn (): bool => Tell::deletes($user, $servers->pluck('server.name')->all(), max($at, $now + self::WARNED)));
            }

            return;
        }
        if ($now < max($at, (int) $told + self::WARNED)) {
            return;
        }
        foreach ($servers as $made) {
            Lock::person($user->id, function () use ($made, $user): void {
                // The owner may have given more a moment ago.
                $shares = Shares::of($user);
                if ($made->server === null || ! $shares->strictEnd() || ! in_array($made->server_id, Count::surplus($user, $shares->limits), true)) {
                    return;
                }
                $name = (string) $made->server->name;
                app(DeletesServers::class)->delete($made->server);
                Activity::event('admin:creator.ended')->property(['name' => $name, 'user' => $user->username])->log();
                Tell::deleted($user, $name);
            });
        }
    }

    /** @param callable(): bool $say */
    private static function once(Share $share, User $user, string $what, callable $say): void
    {
        $line = ['share_id' => $share->id, 'user_id' => $user->id, 'what' => $what, 'ends_at' => $share->ends_at];
        if (DB::table('creator_told')->where($line)->exists()) {
            return;
        }
        // A warning before something is deleted counts only when it went out. The others are not repeated every ten minutes.
        $out = $say();
        if ($out || $what !== 'delete') {
            DB::table('creator_told')->insertOrIgnore($line + ['at' => now()->getTimestamp()]);
        }
    }
}
