<?php

declare(strict_types=1);

namespace Creator;

use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\User;

/** Once a minute. Here only our own tables are asked; whatever needs a node goes to the queue. */
final class Clock
{
    /** Is there anything at all? With nothing set up this is two short questions a minute and no more. */
    public static function waits(): bool
    {
        return Made::query()->whereNotNull('try_at')->where('try_at', '<=', now()->getTimestamp())->whereIn('status', [Made::MAKING, Made::INSTALLING, Made::FINISHING, Made::CLEARING])->exists()
            || Move::query()->where('status', 'stopping')->exists() || self::watches() || self::ends();
    }

    public static function minute(): void
    {
        $now = now()->getTimestamp();
        Options::fresh();
        foreach (Made::query()->whereNotNull('try_at')->where('try_at', '<=', $now)->whereIn('status', [Made::MAKING, Made::INSTALLING, Made::FINISHING, Made::CLEARING])->orderBy('try_at')->limit(20)->pluck('id') as $id) {
            MakeServer::dispatch($id);
        }
        foreach (Move::query()->where('status', 'stopping')->where('created_at', '<', $now - 30)->limit(20)->pluck('id') as $id) {
            GoOn::dispatch($id);
        }
        self::watches() && Watch::dispatch();
        self::ends() && Ends::dispatch();
    }

    private static function watches(): bool
    {
        return Runs::watched() && Made::query()->whereNotNull('server_id')->exists() || (Options::running() && Options::get('count_all'));
    }

    /** Ends of shares: a few times an hour is enough, days are what matters. */
    private static function ends(): bool
    {
        return (int) now()->format('i') % 10 === 7 && Share::query()->whereNotNull('ends_at')->where('ends_at', '<', now()->getTimestamp() + 7 * 86_400)->exists();
    }

    /** People who have servers from here and whom this share fits. @return \Illuminate\Support\LazyCollection<int, User> */
    public static function people(Share $share): \Illuminate\Support\LazyCollection
    {
        return User::query()->whereIn('id', Made::query()->whereNotNull('server_id')->select('user_id'))
            ->when($share->kind === 'person', fn ($some) => $some->whereKey($share->of))
            ->when($share->kind === 'role', fn ($some) => Shares::staff() ? $some->whereIn('id', DB::table('staff_members')->where('role_id', $share->of)->select('user_id')) : $some->whereRaw('1 = 0'))->lazyById(100);
    }

    public static function tidy(): void
    {
        $old = now()->getTimestamp() - 30 * 86_400;
        Move::query()->where('created_at', '<', $old)->where('status', '!=', 'stopping')->delete();
        Made::query()->where('changed_at', '<', $old)->whereIn('status', [Made::FAILED, Made::REFUSED, Made::GONE])->whereNull('server_id')->delete();
        PictureController::tidy();
    }
}
