<?php

declare(strict_types=1);

namespace Creator;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionRepository;
use Throwable;

/** Other extensions of ours that make this one better. Each may be missing, older or broken; then its part is simply not there. */
final class Near
{
    public static function there(string $id, string ...$classes): bool
    {
        return app(ExtensionRepository::class)->isAvailable($id) && array_all($classes, class_exists(...));
    }

    // Subdomains

    /** @return list<array{id: int, name: string, min: int, max: int}> */
    public static function domains(Game $game): array
    {
        if (! self::there('subdomains', \Subdomains\Domain::class)) {
            return [];
        }

        return rescue(fn (): array => \Subdomains\Domain::query()->orderBy('name')->get()->filter(fn (object $one): bool => ! $one->going && $one->rule('open') && ($one->rule('eggs') === [] || in_array($game->egg_id, $one->rule('eggs'), true)))
            ->map(fn (object $one): array => ['id' => (int) $one->id, 'name' => (string) $one->name, 'min' => (int) $one->rule('min'), 'max' => (int) $one->rule('max')])->values()->all(), []);
    }

    /** Checked now as far as it can be without a server; Subdomains checks all of it again. @return array{domain: int, name: string, shown: string} */
    public static function address(Game $game, int $domain, string $name): array
    {
        $found = array_find(self::domains($game), fn (array $one): bool => $one['id'] === $domain) ?? throw new Refused('address');
        try {
            $label = \Subdomains\Label::read($name, \Subdomains\Domain::query()->findOrFail($domain));
        } catch (Throwable $no) {
            throw new Refused('address_no', ['why' => $no->getMessage()]);
        }
        if (rescue(fn (): bool => \Subdomains\Name::query()->where(['domain_id' => $domain, 'label' => $label])->exists(), false)) {
            throw new Refused('address_taken');
        }

        return ['domain' => $domain, 'name' => $label, 'shown' => "$label.{$found['name']}"];
    }

    // Templates

    /** @return list<array{id: int, name: string, text: string, picture: string|null}> */
    public static function templates(User $user, Game $game): array
    {
        if (! $game->rule('templates') || ! self::there('templates', \Templates\Template::class)) {
            return [];
        }

        return rescue(fn (): array => \Templates\Template::listed(\Templates\Template::for($user)->whereJsonContains('eggs', $game->egg_id))->orderBy('name')->limit(100)->get()
            ->map(fn (object $one): array => array_intersect_key($one->shown($user), ['id' => 1, 'name' => 1, 'text' => 1, 'picture' => 1]))->values()->all(), []);
    }

    /** @return array{id: int, name: string} */
    public static function template(User $user, Game $game, int $id): array
    {
        $found = array_find(self::templates($user, $game), fn (array $one): bool => $one['id'] === $id) ?? throw new Refused('template');

        return ['id' => $found['id'], 'name' => $found['name']];
    }

    // Switch Game

    /** Whether this person can change the game of the server there. */
    public static function switches(User $user, Server $server): bool
    {
        return self::there('eggs', \SwitchGame\Rules::class) && rescue(fn (): bool => \SwitchGame\Rules::may($user, $server), false);
    }

    /**
     * Asks a page of another extension as this person, with all of its own checks. Its answer, or its "no" as an exception.
     *
     * @param  array{0: class-string, 1: string}  $action
     * @param  array<string, mixed>  $asked
     */
    public static function ask(User $user, Server $server, array $action, array $asked): void
    {
        $request = Request::create('/', 'POST', $asked);
        $request->setUserResolver(fn (): User => $user);
        $guard = Auth::guard();
        $before = $guard->user();
        $guard->setUser($user);
        try {
            app($action[0])->{$action[1]}($request, $server);
        } finally {
            $before === null ? (method_exists($guard, 'forgetUser') && $guard->forgetUser()) : $guard->setUser($before);
        }
    }
}
