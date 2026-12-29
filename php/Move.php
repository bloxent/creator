<?php

declare(strict_types=1);

namespace Creator;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Contracts\Servers\SendsServerPower;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * Some servers go off so that another can start.
 *
 * @property int $id
 * @property int $server_id
 * @property int $user_id
 * @property list<int> $stop
 * @property string $status stopping, done or failed
 * @property string|null $problem
 * @property int $created_at
 */
final class Move extends Model
{
    /** A world may take its time to be saved. After that the person decides again; nothing is ever killed for this. */
    public const int LONGEST = 600;

    protected $table = 'creator_moves';

    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['server_id' => 'integer', 'user_id' => 'integer', 'stop' => 'array', 'created_at' => 'integer'];
    }

    /** @param list<string> $stop the short names of the servers that go off */
    public static function begin(User $user, Server $server, array $stop): ?self
    {
        $user->can('control.start', $server) || throw new Refused('right');
        $server->status === null && $server->transfer === null || throw new Refused('server_busy');

        return Lock::person($server->owner_id, function () use ($user, $server, $stop): ?self {
            self::going($server->id) !== null && throw new Refused('move_on');
            if ($stop === []) {
                app(SendsServerPower::class)->send($server, 'start');

                return null;
            }
            $others = Count::servers($server->user)->whereKeyNot($server->id)->whereIn('uuidShort', $stop)->get();
            // Each of them with the right of that server, whoever asks.
            if ($others->count() !== count(array_unique($stop)) || ! $others->every(fn (Server $one): bool => $user->can('control.stop', $one))) {
                throw new Refused('right');
            }
            // Would it be enough? Nobody stops a server for nothing.
            $room = Runs::room($user, $server);
            foreach (Count::BREATHES as $what) {
                $others->filter(fn (Server $one): bool => Runs::has($one->id))->sum($what) < $room[$what] && throw new Refused('not_enough');
            }
            foreach ($others as $one) {
                app(SendsServerPower::class)->send($one, 'stop');
            }
            $move = self::query()->create(['server_id' => $server->id, 'user_id' => $user->id, 'stop' => $others->modelKeys(), 'status' => 'stopping', 'created_at' => now()->getTimestamp()]);
            GoOn::dispatch($move->id)->delay(3);

            return $move;
        });
    }

    public static function going(int $server): ?self
    {
        return self::query()->where('server_id', $server)->where('status', 'stopping')->first();
    }

    /** @return bool whether to come by again */
    public function step(): bool
    {
        if ($this->status !== 'stopping') {
            return false;
        }
        $server = Server::query()->with(['node', 'user'])->find($this->server_id);
        $user = User::query()->find($this->user_id);
        if ($server?->user === null || $user === null || ! $user->can('control.start', $server)) {
            return $this->end('right');
        }
        $on = [];
        foreach (Server::query()->with('node')->whereKey($this->stop)->get() as $one) {
            Cache::forget("resources:$one->uuid");
            $state = Runs::state($one);
            if ($state !== 'offline') {
                $on[] = $one->id;

                continue;
            }
            // Off for certain, and we have asked for it.
            Runs::drop($one->id);
        }
        if ($on !== []) {
            return $this->created_at < now()->getTimestamp() - self::LONGEST ? $this->end('still_on') : true;
        }
        try {
            // The place is taken here, so that nobody else gets it between now and the question of the node.
            $no = Runs::take($server);
            if ($no !== null) {
                Runs::note($server, $no);

                return $this->end($no->word);
            }
            app(SendsServerPower::class)->send($server, 'start');
        } catch (Refused $no) {
            return $this->end($no->word);
        } catch (\Throwable) {
            return $this->end('node_away');
        }

        return $this->end(null);
    }

    private function end(?string $problem): bool
    {
        $this->forceFill(['status' => $problem === null ? 'done' : 'failed', 'problem' => $problem === null ? null : mb_substr($problem, 0, 40)])->save();

        return false;
    }
}
