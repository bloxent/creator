<?php

declare(strict_types=1);

namespace Creator;

use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\User;

/** Takes wishes. A wish takes its share the moment it is written down, long before there is a server. */
final class Desk
{
    /** @param array<string, mixed> $asked */
    public static function order(User $user, array $asked): Made
    {
        Options::fresh();
        Options::get('open') || throw new Refused('closed');

        $made = Lock::person($user->id, function () use ($user, $asked): Made {
            // The same press again is the same wish.
            $before = is_string($asked['press'] ?? null) ? Made::query()->where(['user_id' => $user->id, 'press' => $asked['press']])->first() : null;
            if ($before !== null) {
                return $before;
            }
            $shares = Shares::of($user);
            $shares->share === null && throw new Refused('no_share');
            $wish = Wish::read($user, $shares, $asked);
            self::fits($user, $shares, $wish->spec['size']);
            // Is there a machine for it at all? Better said now than after a minute.
            Place::find($wish->game, $wish->spec['size']);
            $now = now()->getTimestamp();

            return Made::query()->create([
                'user_id' => $user->id, 'game_id' => $wish->game->id, 'game' => $wish->game->name, 'name' => $wish->name, 'press' => $wish->press, 'spec' => $wish->spec, 'ports' => 1 + count($wish->game->rule('ports')),
                'status' => Options::get('approve') ? Made::WAITING : Made::MAKING, 'created_at' => $now, 'changed_at' => $now, 'try_at' => $now + 90,
            ]);
        });
        if ($made->wasRecentlyCreated) {
            Activity::event('user:creator.'.($made->status === Made::WAITING ? 'wish' : 'make'))->actor($user)->subject($user)->property(['name' => $made->name, 'game' => $made->game])->log();
            $made->status === Made::WAITING ? Tell::wish($made, $user) : MakeServer::dispatch($made->id);
        }

        return $made;
    }

    /** @param array<string, int> $size */
    public static function fits(User $user, Shares $shares, array $size): void
    {
        $missing = Count::of($user)->missing($shares->limits, $size);
        foreach ($missing as $what => $much) {
            throw new Refused("short_$what", ['missing' => Words::much($what, $much)]);
        }
    }

    /** The person takes a wish back that still waits, or lets go of one that did not work. */
    public static function drop(Made $made): void
    {
        $made->go([Made::WAITING, Made::FAILED, Made::REFUSED], Made::GONE) || throw new Refused('too_late');
    }

    /** Whoever gives the word here takes the responsibility: the share was counted when the wish was made. */
    public static function decide(User $by, int $id, bool $yes, string $note): void
    {
        $made = Made::query()->with('user')->findOrFail($id);
        $made->go(Made::WAITING, $yes ? Made::MAKING : Made::REFUSED, ['note' => $note === '' ? null : $note, 'try_at' => now()->getTimestamp() + 90, 'tries' => 0]) || throw new Refused('decided');
        Activity::event($yes ? 'admin:creator.approve' : 'admin:creator.refuse')->actor($by)->property(['name' => $made->name, 'user' => (string) $made->user?->username])->log();
        $yes ? MakeServer::dispatch($made->id) : Tell::refused($made, $note);
    }
}
