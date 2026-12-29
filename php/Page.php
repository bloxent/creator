<?php

declare(strict_types=1);

namespace Creator;

use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** What the pages of a person show. */
final class Page
{
    /** @return array<string, mixed> */
    public static function share(User $user): array
    {
        $shares = Shares::of($user);
        $count = Count::of($user);

        return ['limits' => $shares->limits, 'runs' => ['memory' => $shares->runs['memory'], 'cpu' => $shares->runs['cpu']], 'all' => $count->all, 'on' => $count->on, 'has' => $shares->share !== null, 'why' => $shares->why, 'until' => $shares->until($user),
            'ended' => $shares->ended === null ? null : ['at' => $shares->ended->ends_at, 'after' => $shares->ended->after, 'deletes' => $shares->ended->deletesAt()]];
    }

    /** @return array<string, mixed> */
    public static function all(User $user): array
    {
        $options = Options::fresh();
        $shares = Shares::of($user);

        return ['open' => $options['open'], 'mode' => $options['mode'], 'approve' => $options['approve'], 'text' => $options['text'], 'resize' => $options['resize'], 'delete' => $options['delete'], 'share' => self::share($user),
            'servers' => self::servers($user), 'wishes' => Made::query()->where('user_id', $user->id)->where(fn ($some) => $some->whereNull('server_id')->orWhere('status', Made::CLEARING))->whereIn('status', [Made::WAITING, Made::MAKING, Made::FAILED, Made::REFUSED, Made::CLEARING])->orderByDesc('id')->limit(20)->get()->map(self::wish(...))->all(),
            'groups' => $options['groups'], 'games' => $shares->share === null ? [] : self::games($user, $shares)];
    }

    /** @return list<array<string, mixed>> */
    private static function servers(User $user): array
    {
        $servers = Count::servers($user)->with(['egg', 'allocation'])->orderBy('servers.id')->get();
        $made = Made::query()->whereIn('server_id', $servers->modelKeys())->get()->keyBy('server_id');
        $games = Game::query()->with('egg')->get()->keyBy('id');
        $runs = array_flip(\Illuminate\Support\Facades\DB::table('creator_runs')->whereIn('server_id', $servers->modelKeys())->pluck('server_id')->all());

        return $servers->map(function (Server $server) use ($made, $games, $runs, $user): array {
            $own = $made->get($server->id);
            $game = $own === null ? null : $games->get($own->game_id);
            return ['id' => $server->uuidShort, 'made' => $own?->id, 'name' => $server->name, ...self::look($server, $game),
                'size' => Count::size($server, $own?->ports ?? 1), 'runs' => isset($runs[$server->id]), 'status' => $server->status, 'own' => $own !== null, 'step' => $own !== null && $own->status !== Made::READY ? $own->status : null,
                'problem' => $own?->status === Made::READY && $own->problem !== null && $own->changed_at > now()->getTimestamp() - 86_400 ? Words::why($own->problem) : null, 'address' => $server->allocation === null ? null : (($server->allocation->ip_alias ?: $server->allocation->ip).':'.$server->allocation->port),
                'held' => self::held($server), 'switch' => $own !== null && Near::switches($user, $server), 'moving' => Move::going($server->id) !== null, 'start' => $user->can('control.start', $server)];
        })->values()->all();
    }

    /**
     * What a server is called and drawn as. Has it got another egg since it was made, the new one counts.
     *
     * @return array{game: ?string, scene: ?string, guess: list<string>}
     */
    public static function look(Server $server, ?Game $game): array
    {
        $egg = $server->egg;

        return $game !== null && $game->egg_id === $server->egg_id
            ? ['game' => $game->name, 'scene' => $game->scene, 'guess' => Games::hints($game)]
            : ['game' => $egg?->name, 'scene' => null, 'guess' => [(string) $egg?->name, implode(' ', $egg?->tagSlugs() ?? []), (string) $server->image]];
    }

    /** @return array{message: string, word: string, at: int}|null */
    public static function held(Server $server): ?array
    {
        $held = Runs::held($server);

        return $held === null ? null : ['word' => $held['word'], 'message' => (new Refused($held['word'], $held['facts']))->say(), 'at' => $held['at']];
    }

    /** @return array<string, mixed> */
    public static function wish(Made $made): array
    {
        $game = $made->game_id === null ? null : Game::query()->with('egg')->find($made->game_id);

        return ['id' => $made->id, 'name' => $made->name, 'game' => $made->game, 'status' => $made->status === Made::CLEARING ? Made::FAILED : $made->status, 'size' => $made->spec['size'], 'problem' => $made->problem === null ? null : Words::why($made->problem), 'note' => $made->note,
            'scene' => $game?->scene, 'guess' => $game === null ? [$made->game] : Games::hints($game), 'server' => $made->server_id === null ? null : $made->server?->uuidShort, 'at' => $made->created_at];
    }

    /** @return list<array<string, mixed>> */
    private static function games(User $user, Shares $shares): array
    {
        $only = $shares->share?->games ?? [];

        return Game::query()->with('egg.variables')->where('shown', true)->when($only !== [], fn ($some) => $some->whereKey($only))->orderBy('position')->orderBy('id')->get()->filter(fn (Game $one): bool => $one->egg !== null)
            ->map(fn (Game $one): array => ['id' => $one->id, 'version' => $one->version, 'name' => $one->name, 'text' => $one->text, 'group' => $one->group, 'picture' => PictureController::url($one->picture), 'scene' => $one->scene, 'guess' => Games::hints($one),
                'least' => $one->rule('least'), 'most' => $one->rule('most'), 'start' => $one->rule('start'), 'fields' => $one->fields(), 'images' => self::images($one), 'ports' => count($one->rule('ports')),
                'files' => $one->hasFiles(), 'templates' => (bool) $one->rule('templates')])->values()->all();
    }

    /** With the name the egg gives them. One alone is no choice. @return list<array{image: string, name: string}> */
    private static function images(Game $game): array
    {
        $names = array_flip(array_map(strval(...), array_filter((array) $game->egg?->docker_images, is_string(...))));
        $images = $game->images();

        return count($images) < 2 ? [] : array_map(fn (string $one): array => ['image' => $one, 'name' => (string) ($names[$one] ?? $one)], $images);
    }
}
