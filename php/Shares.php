<?php

declare(strict_types=1);

namespace Creator;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionRepository;
use Throwable;

/** Which share a person has, and why. */
final readonly class Shares
{
    /**
     * @param  Share|null  $share  the one that counts
     * @param  Share|null  $ended  a more specific one that is over
     * @param  array<string, int|null>  $limits  for making and growing. null: no limit
     * @param  array<string, int|null>  $runs  for starting what is there already
     * @param  list<array{id: int, kind: string, name: string|null, state: string, ends_at: int|null}>  $why  every share that fits the person, the most specific first
     */
    private function __construct(public ?Share $share, public ?Share $ended, public array $limits, public array $runs, public array $why) {}

    public static function of(User $user): self
    {
        [$role, $roleName] = self::role($user);
        $now = now()->getTimestamp();
        $age = $now - ($user->created_at?->getTimestamp() ?? 0);
        $fits = self::all()->filter(fn (Share $one): bool => match ($one->kind) {
            'person' => $one->of === $user->id,
            'role' => $role !== null && $one->of === $role,
            'new' => $age < (int) $one->days * 86_400,
            default => true,
        });
        $chosen = $ended = null;
        $why = [];
        foreach ($fits as $one) {
            $over = $one->over();
            if ($chosen === null) {
                $over ? $ended ??= $one : $chosen = $one;
            }
            $why[] = ['id' => $one->id, 'kind' => $one->kind, 'name' => $one->kind === 'role' ? $roleName : null, 'state' => $over ? 'over' : ($one === $chosen ? 'counts' : 'behind'), 'ends_at' => $one->ends_at];
        }
        $none = array_fill_keys(Share::AMOUNTS, 0);
        $limits = $chosen?->limits() ?? $none;
        // Whoever keeps their servers after the end keeps running them as before; for anything new only what counts now is there.
        $runs = $ended !== null && $ended->after === 'keep' ? self::larger($limits, $ended->limits()) : $limits;

        return new self($chosen, $ended, $limits, $runs, $why);
    }

    /** What no longer fits has to stay off: a share is over, and the owner wants it so. */
    public function strictEnd(): bool
    {
        return $this->ended !== null && $this->ended->after !== 'keep';
    }

    /** Until when this share holds, where it has an end: a date, or the day an account is not new any more. */
    public function until(User $user): ?int
    {
        $ends = array_filter([$this->share?->ends_at, $this->share?->kind === 'new' ? $user->created_at?->getTimestamp() + (int) $this->share->days * 86_400 : null]);

        return $ends === [] ? null : min($ends);
    }

    /** @return Collection<int, Share> the most specific first */
    public static function all(): Collection
    {
        return Share::query()->get()->sortBy(fn (Share $one): array => [array_search($one->kind, Share::KINDS, true), $one->position, $one->id])->values()->toBase();
    }

    /** Whether any end of a share can keep a server off, so that the way of a start has to be watched although everything counts always. */
    public static function anyStrictEnd(): bool
    {
        return Share::query()->where('after', '!=', 'keep')->where('ends_at', '<=', now()->getTimestamp())->exists();
    }

    /** The role of a person in our extension Staff, while it lasts. @return array{0: int|null, 1: string|null} */
    public static function role(User $user): array
    {
        if (! self::staff()) {
            return [null, null];
        }
        try {
            $row = DB::table('staff_members')->join('staff_roles', 'staff_roles.id', '=', 'staff_members.role_id')->where('staff_members.user_id', $user->id)
                ->where(fn ($until) => $until->whereNull('staff_members.until')->orWhere('staff_members.until', '>', now()->getTimestamp()))->first(['staff_roles.id', 'staff_roles.name']);

            return $row === null ? [null, null] : [(int) $row->id, (string) $row->name];
        } catch (Throwable $trouble) {
            report($trouble);

            return [null, null];
        }
    }

    /** @return list<array{id: int, name: string}> */
    public static function roles(): array
    {
        return self::staff() ? rescue(fn (): array => DB::table('staff_roles')->orderBy('name')->get(['id', 'name'])->map(fn (object $one): array => ['id' => (int) $one->id, 'name' => (string) $one->name])->all(), []) : [];
    }

    public static function staff(): bool
    {
        return app(ExtensionRepository::class)->isAvailable('staff');
    }

    /** @param array<string, int|null> $one @param array<string, int|null> $other @return array<string, int|null> */
    private static function larger(array $one, array $other): array
    {
        return array_combine(Share::AMOUNTS, array_map(fn (string $what): ?int => $one[$what] === null || $other[$what] === null ? null : max($one[$what], $other[$what]), Share::AMOUNTS));
    }
}
