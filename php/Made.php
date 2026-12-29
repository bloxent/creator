<?php

declare(strict_types=1);

namespace Creator;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * One wish and the server that came of it.
 *
 * @property int $id
 * @property int|null $user_id
 * @property int|null $game_id
 * @property string $game
 * @property string $name
 * @property string $status
 * @property int|null $server_id
 * @property string|null $server_uuid
 * @property array<string, mixed> $spec
 * @property int $ports the ports of the game itself, which take nothing from a share
 * @property string|null $problem
 * @property string|null $note
 * @property int $tries
 * @property int|null $try_at
 * @property string $press
 * @property int $created_at
 * @property int $changed_at
 * @property-read Server|null $server
 * @property-read User|null $user
 */
final class Made extends Model
{
    /** Waits for an administrator. */
    public const string WAITING = 'waiting';

    public const string MAKING = 'making';

    /** The node installs it. */
    public const string INSTALLING = 'installing';

    /** Files, template, address, schedules, first start. */
    public const string FINISHING = 'finishing';

    public const string READY = 'ready';

    /** Broken off, and its rest still has to be taken from a node that does not answer. It takes nothing from the share any more, and cannot start. */
    public const string CLEARING = 'clearing';

    public const string FAILED = 'failed';

    public const string REFUSED = 'refused';

    public const string GONE = 'gone';

    /** Not over yet. Without a server these count with what was wished. */
    public const array OPEN = [self::WAITING, self::MAKING, self::INSTALLING, self::FINISHING];

    protected $table = 'creator_servers';

    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'game_id' => 'integer', 'server_id' => 'integer', 'spec' => 'array', 'ports' => 'integer', 'tries' => 'integer', 'try_at' => 'integer', 'created_at' => 'integer', 'changed_at' => 'integer'];
    }

    /** @return BelongsTo<Server, $this> */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** From one state to the next, and only if nobody else was faster. @param list<string>|string $from @param array<string, mixed> $more */
    public function go(array|string $from, string $to, array $more = []): bool
    {
        $now = now()->getTimestamp();
        $done = self::query()->whereKey($this->id)->whereIn('status', (array) $from)->update(['status' => $to, 'changed_at' => $now] + array_map(fn (mixed $one): mixed => is_array($one) ? json_encode($one, JSON_THROW_ON_ERROR) : $one, $more)) === 1;
        $done && $this->refresh();

        return $done;
    }

    /** @return Builder<self> */
    public static function pending(int $user): Builder
    {
        return self::query()->where('user_id', $user)->whereNull('server_id')->whereIn('status', [self::WAITING, self::MAKING]);
    }
}
