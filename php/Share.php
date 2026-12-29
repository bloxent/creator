<?php

declare(strict_types=1);

namespace Creator;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $kind person, role, new or all
 * @property int $of the person or the role, else 0
 * @property int $position
 * @property array<string, int> $amounts what is missing has no limit
 * @property list<int> $games
 * @property int|null $days for new accounts: how many days one counts as new
 * @property int|null $ends_at
 * @property string $after keep, stop or delete
 * @property int|null $delete_days
 * @property int $created_at
 */
final class Share extends Model
{
    /** The most specific first. */
    public const array KINDS = ['person', 'role', 'new', 'all'];

    public const array AMOUNTS = ['memory', 'cpu', 'disk', 'servers', 'databases', 'backups', 'ports'];

    protected $table = 'creator_shares';

    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['of' => 'integer', 'position' => 'integer', 'amounts' => 'array', 'games' => 'array', 'days' => 'integer', 'ends_at' => 'integer', 'delete_days' => 'integer', 'created_at' => 'integer'];
    }

    /** All seven, null where there is no limit. @return array<string, int|null> */
    public function limits(): array
    {
        return array_map(fn (string $what): ?int => isset($this->amounts[$what]) ? (int) $this->amounts[$what] : null, array_combine(self::AMOUNTS, self::AMOUNTS));
    }

    public function over(): bool
    {
        return $this->ends_at !== null && $this->ends_at <= now()->getTimestamp();
    }

    /** When what no longer fits is deleted, or null: only with the switch for it. */
    public function deletesAt(): ?int
    {
        return $this->after === 'delete' && $this->ends_at !== null ? $this->ends_at + max(1, (int) $this->delete_days) * 86_400 : null;
    }
}
