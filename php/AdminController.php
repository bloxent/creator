<?php

declare(strict_types=1);

namespace Creator;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Throwable;

/** The page of the administrators. The panel lets nobody else in here. */
final class AdminController
{
    use Answers;

    public function overview(): JsonResponse
    {
        $options = Options::fresh();

        return new JsonResponse([
            'nodes' => Nodes::all(), 'mode' => $options['mode'], 'open' => $options['open'], 'promise' => $options['promise'], 'games' => Game::query()->where('shown', true)->count(), 'shares' => Share::query()->count(),
            'servers' => Made::query()->whereNotNull('server_id')->count(), 'people' => Made::query()->whereNotNull('server_id')->distinct()->count('user_id'), 'waiting' => Made::query()->where('status', Made::WAITING)->count(), 'running' => DB::table('creator_runs')->count(),
            // Asked for every person, so kept for some minutes.
            'could' => Cache::remember('creator:could:'.(int) Share::query()->max('id').':'.md5((string) json_encode(Share::query()->pluck('amounts'))), 300, fn (): array => ['memory' => Nodes::shares('memory'), 'disk' => Nodes::shares('disk')]),
            'endless' => Count::everybody()->where(fn ($some) => $some->where('memory', 0)->orWhere('disk', 0)->orWhere('cpu', 0))->limit(20)->pluck('name', 'uuidShort'),
            'righted' => \Pterodactyl\Models\ActivityLog::query()->where('event', 'server:creator.righted')->where('timestamp', '>', now()->subDays(7))->count(),
            'stuck' => Made::query()->where('status', Made::CLEARING)->get(['id', 'name'])->map(fn (Made $one): array => ['id' => $one->id, 'name' => $one->name])->all(),
        ]);
    }

    public function real(int $id): JsonResponse
    {
        return new JsonResponse(Nodes::real(Node::query()->findOrFail($id)));
    }

    public function count(): JsonResponse
    {
        return new JsonResponse(['waiting' => Made::query()->where('status', Made::WAITING)->count()]);
    }

    // Games

    public function games(): JsonResponse
    {
        return new JsonResponse([
            'games' => Game::query()->with('egg.tags')->orderBy('position')->orderBy('id')->get()->map(Games::shown(...))->all(), 'groups' => Options::get('groups'),
            'eggs' => Egg::query()->orderBy('name')->get(['id', 'name'])->map(fn (Egg $one): array => ['id' => $one->id, 'name' => $one->name])->all(),
            'nodes' => Node::query()->orderBy('name')->get(['id', 'name'])->map(fn (Node $one): array => ['id' => $one->id, 'name' => $one->name])->all(),
            'templates' => Near::there('templates'), 'subdomains' => Near::there('subdomains'),
        ]);
    }

    public function egg(int $id): JsonResponse
    {
        return new JsonResponse(Games::egg(Egg::query()->with('variables')->findOrFail($id)));
    }

    public function saveGame(Request $request, ?int $id = null): JsonResponse
    {
        return $this->say(function () use ($request, $id): array {
            $new = Games::read($request, null);
            $game = DB::transaction(function () use ($request, $id, $new): Game {
                if ($id === null) {
                    return Game::query()->create($new + ['position' => (int) Game::query()->max('position') + 1, 'created_at' => now()->getTimestamp()])->refresh();
                }
                $game = Game::query()->lockForUpdate()->findOrFail($id);
                // Two administrators at the same game: the second one hears of it, and nothing is lost in silence.
                $game->version === $request->integer('version') || throw new Refused('newer_admin');
                $game->forceFill($new + ['version' => $game->version + 1])->save();

                return $game;
            });
            Activity::event('admin:creator.game')->property('name', $game->name)->log();
            PictureController::tidy();

            return ['game' => Games::shown($game->load('egg.tags'))];
        });
    }

    public function dropGame(int $id): JsonResponse
    {
        $game = Game::query()->findOrFail($id);
        $game->delete();
        Files::forget($game->files['path'] ?? null);
        Activity::event('admin:creator.game_gone')->property('name', $game->name)->log();

        return new JsonResponse(['ok' => true]);
    }

    public function sort(Request $request): JsonResponse
    {
        $new = $request->validate(['groups' => ['present', 'array', 'list', 'max:50'], 'groups.*' => ['array:id,name'], 'groups.*.id' => ['required', 'string', 'regex:/^[a-z0-9]{1,20}$/D', 'distinct'], 'groups.*.name' => ['required', 'string', 'max:40', 'regex:/\S/u'],
            'games' => ['present', 'array', 'list', 'max:2000'], 'games.*' => ['array:id,group'], 'games.*.id' => ['required', 'integer:strict', 'distinct'], 'games.*.group' => ['present', 'nullable', 'string', 'max:20']]);
        Games::sort($new['groups'], $new['games']);

        return new JsonResponse(['ok' => true]);
    }

    public function copy(Request $request): JsonResponse
    {
        $asked = $request->validate(['server' => ['required', 'string', 'max:40'], 'files' => ['required', 'boolean:strict']]);

        return $this->say(function () use ($asked): array {
            $server = Server::query()->where('uuidShort', $asked['server'])->firstOrFail();
            $game = Games::copy($server, $asked['files']);
            Activity::event('admin:creator.copy')->property(['name' => $game->name, 'server' => (string) $server->name])->log();

            return ['game' => Games::shown($game->load('egg.tags'))];
        });
    }

    /** The files once more, or not any more. */
    public function files(Request $request, int $id): JsonResponse
    {
        $asked = $request->validate(['server' => ['present', 'nullable', 'string', 'max:40']]);

        return $this->say(function () use ($asked, $id): array {
            $game = Game::query()->with('egg.tags')->findOrFail($id);
            $old = $game->files['path'] ?? null;
            if ($asked['server'] === null) {
                $game->forceFill(['files' => null])->save();
            } else {
                ($game->files['state'] ?? '') === 'packing' && ($game->files['at'] ?? 0) > now()->getTimestamp() - 300 && throw new Refused('packing');
                $server = Server::query()->where('uuidShort', $asked['server'])->firstOrFail();
                $server->status === null && $server->transfer === null || throw new Refused('server_busy');
                $game->forceFill(['files' => ['state' => 'packing', 'path' => '', 'bytes' => 0, 'at' => now()->getTimestamp()]])->save();
                PackFiles::dispatch($game->id, $server->id);
            }
            Files::forget($old);

            return ['game' => Games::shown($game)];
        });
    }

    public function picture(Request $request): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:5120']]);

        return $this->say(function () use ($request): array {
            $id = PictureController::keep((string) $request->file('file')->getContent());

            return ['id' => $id, 'url' => PictureController::url($id)];
        });
    }

    public function servers(Request $request): JsonResponse
    {
        $what = '%'.addcslashes(mb_substr((string) $request->query('what', ''), 0, 60), '%_\\').'%';

        return new JsonResponse(['servers' => Server::query()->with(['egg:id,name', 'user:id,username'])->where(fn ($some) => $some->where('name', 'like', $what)->orWhere('uuidShort', 'like', $what))->orderBy('name')->limit(12)->get()
            ->map(fn (Server $one): array => ['id' => $one->uuidShort, 'name' => $one->name, 'egg' => (string) $one->egg?->name, 'user' => (string) $one->user?->username])->all()]);
    }

    // Shares

    public function shares(): JsonResponse
    {
        $people = User::query()->whereIn('id', Share::query()->where('kind', 'person')->select('of'))->pluck('username', 'id');
        $roles = Shares::roles();
        $names = array_column($roles, 'name', 'id');

        return new JsonResponse(['staff' => Shares::staff(), 'roles' => $roles, 'mode' => Options::get('mode'), 'games' => Game::query()->orderBy('position')->get(['id', 'name'])->map(fn (Game $one): array => ['id' => $one->id, 'name' => $one->name])->all(),
            'shares' => Shares::all()->map(fn (Share $one): array => $one->only(['id', 'kind', 'of', 'games', 'days', 'ends_at', 'after', 'delete_days']) + ['amounts' => $one->limits(), 'over' => $one->over(), 'mark' => self::mark($one),
                'name' => $one->kind === 'person' ? ($people[$one->of] ?? null) : ($one->kind === 'role' ? ($names[$one->of] ?? null) : null)])->all()]);
    }

    public function saveShare(Request $request, ?int $id = null): JsonResponse
    {
        $most = ['memory' => 1073741824, 'cpu' => 10000000, 'disk' => 1073741824, 'servers' => 10000, 'databases' => 10000, 'backups' => 10000, 'ports' => 10000];
        $new = $request->validate(['kind' => ['required', Rule::in(Share::KINDS)], 'of' => ['nullable', 'integer:strict'], 'amounts' => ['required', 'array:'.implode(',', Share::AMOUNTS)],
            ...array_combine(array_map(fn (string $what): string => "amounts.$what", Share::AMOUNTS), array_map(fn (string $what): array => ['present', 'nullable', 'integer:strict', "between:0,$most[$what]"], Share::AMOUNTS)),
            'games' => ['present', 'array', 'list'], 'games.*' => ['integer:strict', 'exists:creator_games,id', 'distinct'], 'days' => ['nullable', 'required_if:kind,new', 'integer:strict', 'between:1,3650'], 'ends_at' => ['nullable', 'integer:strict', 'between:0,32503680000'],
            'after' => ['required', Rule::in(['keep', 'stop', 'delete'])], 'delete_days' => ['nullable', 'required_if:after,delete', 'integer:strict', 'between:1,365']]);

        $mark = $request->input('mark');

        return $this->say(function () use ($new, $id, $mark): array {
            // Zero stands for "nobody in particular", so that there is only one of each.
            $new['of'] = in_array($new['kind'], ['person', 'role'], true) ? (int) ($new['of'] ?? 0) : 0;
            match ($new['kind']) {
                'person' => User::query()->whereKey($new['of'])->exists() || throw new Refused('person'),
                'role' => in_array($new['of'], array_column(Shares::roles(), 'id'), true) || throw new Refused('role'),
                default => null,
            };
            $new['kind'] === 'new' || $new['days'] = null;
            $new['after'] === 'delete' || $new['delete_days'] = null;
            // Without an end there is nothing after it.
            ($new['ends_at'] ?? null) === null && $new = ['ends_at' => null, 'after' => 'keep', 'delete_days' => null] + $new;
            Share::query()->where(['kind' => $new['kind'], 'of' => $new['of']])->when($id !== null, fn ($some) => $some->whereKeyNot($id))->exists() && throw new Refused('share_twice');
            $share = $id === null ? new Share(['created_at' => now()->getTimestamp()]) : Share::query()->findOrFail($id);
            // Somebody else has changed it since this card was opened.
            $share->exists && $mark !== self::mark($share) && throw new Refused('changed');
            // What was said about the old end does not count for a new one.
            $share->exists && $share->ends_at !== $new['ends_at'] && DB::table('creator_told')->where('share_id', $share->id)->delete();
            $share->forceFill($new)->save();
            Activity::event('admin:creator.share')->property('kind', $share->kind)->log();

            return ['id' => $share->id];
        });
    }

    /** What a share looks like at this moment. */
    private static function mark(Share $share): string
    {
        return md5((string) json_encode($share->only(['kind', 'of', 'amounts', 'games', 'days', 'ends_at', 'after', 'delete_days'])));
    }

    public function dropShare(int $id): JsonResponse
    {
        $share = Share::query()->findOrFail($id);
        $share->delete();
        DB::table('creator_told')->where('share_id', $id)->delete();
        Activity::event('admin:creator.share_gone')->property('kind', $share->kind)->log();

        return new JsonResponse(['ok' => true]);
    }

    // People

    public function people(Request $request): JsonResponse
    {
        $what = '%'.addcslashes(mb_substr((string) $request->query('what', ''), 0, 60), '%_\\').'%';
        $page = User::query()->where(fn ($some) => $some->where('username', 'like', $what)->orWhere('email', 'like', $what))
            ->when($request->boolean('with'), fn ($some) => $some->whereIn('id', Made::query()->where(fn ($one) => $one->whereNotNull('server_id')->orWhereIn('status', Made::OPEN))->select('user_id')))->orderBy('username')->paginate(20);

        return new JsonResponse(['page' => $page->currentPage(), 'pages' => $page->lastPage(), 'total' => $page->total(), 'mode' => Options::get('mode'),
            'people' => $page->getCollection()->map(fn (User $one): array => ['id' => $one->id, 'name' => $one->username, 'admin' => (bool) $one->root_admin, 'share' => Page::share($one)])->all()]);
    }

    public function person(int $id): JsonResponse
    {
        $user = User::query()->findOrFail($id);
        $runs = array_flip(DB::table('creator_runs')->pluck('server_id')->all());

        return new JsonResponse(['id' => $user->id, 'name' => $user->username, 'share' => Page::share($user), 'servers' => Count::servers($user)->with('node:id,name')->get()->map(fn (Server $one): array => ['id' => $one->id, 'short' => $one->uuidShort, 'name' => $one->name, 'node' => (string) $one->node?->name, 'memory' => (int) $one->memory, 'cpu' => (int) $one->cpu, 'disk' => (int) $one->disk, 'runs' => isset($runs[$one->id])])->all()]);
    }

    // Wishes

    public function wishes(): JsonResponse
    {
        $show = function (Made $one): array {
            return Page::wish($one) + ['user' => $one->user === null ? null : ['id' => $one->user->id, 'name' => $one->user->username], 'fits' => $one->status !== Made::WAITING || $one->user === null ? null : Page::share($one->user)];
        };

        return new JsonResponse(['approve' => Options::get('approve'), 'waiting' => Made::query()->with('user')->where('status', Made::WAITING)->orderBy('id')->limit(100)->get()->map($show)->all(),
            'past' => Made::query()->with('user')->where('status', '!=', Made::WAITING)->orderByDesc('changed_at')->limit(30)->get()->map($show)->all()]);
    }

    public function decide(Request $request, int $id): JsonResponse
    {
        $asked = $request->validate(['yes' => ['required', 'boolean:strict'], 'note' => ['present', 'nullable', 'string', 'max:300']]);

        return $this->say(function () use ($request, $id, $asked): array {
            Desk::decide($request->user(), $id, $asked['yes'], trim((string) $asked['note']));

            return ['ok' => true];
        });
    }

    // Settings

    public function options(): JsonResponse
    {
        return new JsonResponse(array_diff_key(Options::fresh(), ['groups' => 1, 'adopt' => 1]) + ['zrzur' => rescue(fn (): bool => app(\Pterodactyl\Services\Extensions\ExtensionRepository::class)->isAvailable('zrzurbot'), false), 'mail' => ! in_array(config('mail.default'), ['log', 'array', null], true)]);
    }

    public function saveOptions(Request $request): JsonResponse
    {
        $new = $request->validate(['open' => ['sometimes', 'required', 'boolean:strict'], 'mode' => ['sometimes', 'required', Rule::in([Options::STRICT, Options::RUNNING])], 'count_all' => ['sometimes', 'required', 'boolean:strict'], 'approve' => ['sometimes', 'required', 'boolean:strict'], 'promise' => ['sometimes', 'required', 'integer:strict', 'between:100,1000'],
            'resize' => ['sometimes', 'required', 'boolean:strict'], 'delete' => ['sometimes', 'required', 'boolean:strict'], 'install' => ['sometimes', 'required', 'integer:strict', 'between:5,1440'], 'text' => ['sometimes', 'nullable', 'string', 'max:500']]);
        // Only what was changed is sent: two administrators at different switches do not undo each other.
        $old = Options::fresh();
        $new += array_intersect_key($old, array_flip(['mode', 'count_all', 'text']));
        $new['text'] = trim((string) $new['text']);
        // More servers count from now on. What runs at this moment is taken over as it is; the next start is asked.
        if ($new['mode'] === Options::RUNNING && ($old['mode'] !== Options::RUNNING || ($new['count_all'] && ! $old['count_all']))) {
            $new['adopt'] = true;
        }
        if ($new['mode'] !== Options::RUNNING) {
            $new['adopt'] = false;
            DB::table('creator_runs')->delete();
        }
        Options::save($new);
        Activity::event('admin:creator.options')->log();
        ($new['adopt'] ?? false) && Watch::dispatch();

        return $this->options();
    }
}
