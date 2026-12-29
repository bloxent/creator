<?php

declare(strict_types=1);

namespace Creator;

use Illuminate\Http\Client\RequestException;
use Illuminate\Validation\ValidationException;
use Pterodactyl\Contracts\Schedules\CreatesSchedules;
use Pterodactyl\Contracts\Schedules\CreatesScheduleTasks;
use Pterodactyl\Contracts\Servers\CreatesServers;
use Pterodactyl\Contracts\Servers\DeletesServers;
use Pterodactyl\Contracts\Servers\SendsServerPower;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;
use Throwable;

/** From a wish to a server that runs. Either all of it, or nothing is left and the share is free again. */
final class Maker
{
    private const int TRIES = 3;

    /** The wish whose server is being made at this moment. The panel's own transaction writes the server into it (see CreatorProvider). */
    public static ?int $making = null;

    /** May be called as often as one likes. */
    public static function step(int $id): void
    {
        $made = Made::query()->with('server')->find($id);
        match ($made?->status) {
            Made::MAKING => self::make($made),
            Made::INSTALLING => self::installed($made),
            Made::FINISHING => self::finish($made),
            Made::CLEARING => self::clear($made),
            default => null,
        };
    }

    private static function make(Made $made): void
    {
        // Written before it is tried: whoever is killed in the middle every time stops after a few.
        if ($made->tries >= self::TRIES) {
            self::fail($made, 'stuck');

            return;
        }
        $made->forceFill(['tries' => $made->tries + 1, 'try_at' => now()->getTimestamp() + 90])->save();
        try {
            $user = $made->user()->first() ?? throw new Refused('gone');
            $game = Game::query()->with('egg.variables', 'egg.tags')->find($made->game_id);
            $game?->egg === null && throw new Refused('game_gone');
            // One after the other: two at the same moment would both see the last port and the last room on a machine.
            Lock::with('making', 30, function () use ($made, $game, $user): void {
                $size = $made->spec['size'];
                $place = Place::find($game, $size);
                self::$making = $made->id;
                try {
                    app(CreatesServers::class)->create([
                        'name' => $made->name, 'description' => '', 'owner_id' => $user->id, 'egg_id' => $game->egg_id, 'image' => $made->spec['image'], 'startup' => $game->rule('startup') ?? $game->egg->startup,
                        'environment' => $place->values + $made->spec['environment'], 'memory' => $size['memory'], 'disk' => $size['disk'], 'cpu' => $size['cpu'], 'swap' => (int) $game->rule('swap'), 'io' => 500, 'oom_disabled' => false,
                        'database_limit' => $size['databases'], 'backup_limit' => $size['backups'], 'allocation_limit' => 1 + count($place->more) + $size['ports'], 'allocation_id' => $place->port, 'allocation_additional' => $place->more,
                        'start_on_completion' => ! $game->hasFiles() && $made->spec['template'] === null,
                    ]);
                } finally {
                    self::$making = null;
                }
            });
        } catch (Refused $no) {
            // Somebody else makes one at this moment: the clock comes by again, and this was no try.
            $no->word === 'busy' ? $made->forceFill(['tries' => $made->tries - 1, 'try_at' => now()->getTimestamp()])->save() : self::fail($made, $no->word);
        } catch (Throwable $problem) {
            self::fail($made, self::word($problem));
        }
    }

    /** The node is done, one way or the other, or it has been silent for a while. */
    private static function installed(Made $made): void
    {
        $server = $made->server;
        if ($server === null) {
            self::fail($made, 'deleted');

            return;
        }
        if (in_array($server->status, [Server::STATUS_INSTALL_FAILED, Server::STATUS_REINSTALL_FAILED], true)) {
            self::fail($made, 'install');

            return;
        }
        if ($server->status === null || $server->isSuspended()) {
            $game = Game::query()->find($made->game_id);
            $spec = $made->spec;
            $spec['left'] = array_values(array_filter(['files', 'schedules', 'address', 'template', 'start'], fn (string $step): bool => match ($step) {
                'files' => $game?->hasFiles() ?? false, 'schedules' => ($game?->rule('schedules') ?? []) !== [], 'address' => $spec['address'] !== null, 'template' => $spec['template'] !== null,
                // The template starts it by itself, and without files the node has done it already.
                'start' => ($game?->hasFiles() ?? false) && $spec['template'] === null,
            }));
            if ($made->go(Made::INSTALLING, Made::FINISHING, ['spec' => $spec, 'tries' => 0, 'try_at' => now()->getTimestamp() + 100])) {
                self::finish($made);
            }

            return;
        }
        // Still at it. Does the node know this server at all? Whoever was cut off between the panel and the node left it only here.
        try {
            Daemon::server($server)->details();
        } catch (DaemonConnectionException $trouble) {
            if ($trouble->getPrevious() instanceof RequestException && $trouble->getPrevious()->response->status() === 404) {
                self::fail($made, 'node');

                return;
            }
        }
        if ($made->changed_at < now()->getTimestamp() - 60 * max(5, (int) Options::get('install'))) {
            self::fail($made, 'install_long');

            return;
        }
        $made->forceFill(['try_at' => now()->getTimestamp() + 120])->save();
    }

    private static function finish(Made $made): void
    {
        $server = $made->server()->with('node', 'user')->first();
        if ($server === null) {
            self::fail($made, 'deleted');

            return;
        }
        $user = $server->user;
        while (($step = $made->spec['left'][0] ?? null) !== null) {
            if ($made->tries >= self::TRIES) {
                if ($step === 'files') {
                    self::fail($made, 'files');

                    return;
                }
                self::past($made, "no_$step");

                continue;
            }
            $made->forceFill(['tries' => $made->tries + 1, 'try_at' => now()->getTimestamp() + 100])->save();
            try {
                match ($step) {
                    'files' => Files::put(Game::query()->findOrFail($made->game_id), $server),
                    'schedules' => self::schedules($made, $server),
                    'address' => Near::ask($user, $server, [\Subdomains\ServerController::class, 'store'], ['domain' => $made->spec['address']['domain'], 'name' => $made->spec['address']['name'], 'allocation' => null]),
                    'template' => self::template($made, $server),
                    'start' => app(SendsServerPower::class)->send($server, 'start'),
                };
                self::past($made);
            } catch (Refused $no) {
                // It is made, and stays off: others run already.
                self::past($made, $step === 'start' ? 'off' : "no_$step");
            } catch (DaemonConnectionException) {
                // The node does not answer. The clock comes by again.
                return;
            } catch (Throwable $trouble) {
                $trouble instanceof DisplayException || $trouble instanceof ValidationException || report($trouble);
                if ($step === 'files') {
                    self::fail($made, 'files');

                    return;
                }
                self::past($made, "no_$step");
            }
        }
        if ($made->go(Made::FINISHING, Made::READY, ['try_at' => null, 'tries' => 0])) {
            Activity::event('server:creator.made')->actor($user)->subject($server)->property('game', $made->game)->log();
            Tell::ready($made, $server);
        }
    }

    /** One step less. What did not work without spoiling the server stands as a word beside it. */
    private static function past(Made $made, ?string $problem = null): void
    {
        $spec = $made->spec;
        array_shift($spec['left']);
        $made->forceFill(['spec' => $spec, 'tries' => 0, 'problem' => $problem ?? $made->problem])->save();
    }

    private static function schedules(Made $made, Server $server): void
    {
        foreach (Game::query()->findOrFail($made->game_id)->rule('schedules') as $one) {
            // After a break-off some are there already.
            if ($server->schedules()->where('name', $one['name'])->exists()) {
                continue;
            }
            $schedule = app(CreatesSchedules::class)->create($server, ['name' => $one['name'], 'is_active' => true, 'only_when_online' => (bool) $one['online'], 'minute' => $one['cron'][0], 'hour' => $one['cron'][1], 'day_of_month' => $one['cron'][2], 'month' => $one['cron'][3], 'day_of_week' => $one['cron'][4]]);
            foreach ($one['tasks'] as $task) {
                if ($task['action'] === 'backup' && (int) $server->backup_limit === 0) {
                    continue;
                }
                app(CreatesScheduleTasks::class)->create($schedule, ['action' => $task['action'], 'payload' => $task['payload'], 'time_offset' => (int) $task['offset'], 'continue_on_failure' => false]);
            }
        }
    }

    private static function template(Made $made, Server $server): void
    {
        $id = $made->spec['template']['id'];
        $version = \Templates\Template::query()->findOrFail($id)->newest() ?? throw new Refused('template');
        Near::ask($server->user, $server, [\Templates\ServerController::class, 'put'], ['template' => $id, 'version' => $version->id, 'press' => md5("creator-$made->id"), 'files' => true, 'start' => true, 'tasks' => true,
            'databases' => (int) $server->database_limit > 0, 'aside' => false, 'stop' => false, 'run' => true, 'values' => []]);
    }

    /** No server: what was begun is taken away, and the share is free. */
    public static function fail(Made $made, string $why): void
    {
        $made->refresh();
        $to = $made->server_id === null ? Made::FAILED : Made::CLEARING;
        if (! $made->go([Made::MAKING, Made::INSTALLING, Made::FINISHING], $to, ['problem' => $why, 'tries' => 0, 'try_at' => now()->getTimestamp()])) {
            return;
        }
        $to === Made::CLEARING && self::clear($made);
        Tell::failed($made);
    }

    /** Takes the rest of a server that did not come to be from its node. As long as the node does not answer it is tried again, for a day. */
    private static function clear(Made $made): void
    {
        $server = $made->server()->first();
        if ($server !== null) {
            $old = $made->changed_at < now()->getTimestamp() - 86_400;
            try {
                app(DeletesServers::class)->withForce($old)->delete($server);
            } catch (Throwable $trouble) {
                $trouble instanceof DaemonConnectionException || report($trouble);
                $made->forceFill(['try_at' => now()->getTimestamp() + 300])->save();

                return;
            }
        }
        $made->go(Made::CLEARING, Made::FAILED, ['server_id' => null, 'try_at' => null]);
    }

    private static function word(Throwable $problem): string
    {
        if ($problem instanceof DaemonConnectionException) {
            return 'node';
        }
        report($problem);

        return 'panel';
    }
}
