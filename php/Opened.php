<?php

declare(strict_types=1);

namespace Creator;

use Pterodactyl\Models\Server;
use Throwable;

/** What the owner has opened for a server that was made here, when somebody turns something on the panel's own pages. */
final class Opened
{
    /** The game whose rules hold at this moment, or null when nothing of ours is asked. */
    public static function game(Server $server): ?Game
    {
        // Only for people on the panel's own pages and with the panel's own keys. Our other extensions have rules of their own, and an administrator may do anything.
        if (! request()->is('api/client/servers/*/startup*', 'api/client/servers/*/settings/*') || request()->user()?->root_admin !== false) {
            return null;
        }
        try {
            $made = Made::query()->where('server_id', $server->id)->first();
            $game = $made === null ? null : Game::query()->with('egg.variables')->find($made->game_id);

            // Another egg by now: Switch Game or an administrator has changed it, and what was opened for the first says nothing about this one.
            return $game?->egg_id === $server->egg_id ? $game : null;
        } catch (Throwable $trouble) {
            report($trouble);

            return null;
        }
    }
}
