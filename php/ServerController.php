<?php

declare(strict_types=1);

namespace Creator;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** /api/client/servers/{server}/extensions/creator: the panel lets only people of this server in here. */
final class ServerController
{
    use Answers;

    /** What the console page and the settings of a server need: whether we have anything to say here at all. */
    public function here(Request $request, Server $server): JsonResponse
    {
        $user = $this->user($request);
        if (! Count::covers($server)) {
            return new JsonResponse(['there' => false]);
        }
        $own = $server->owner_id === $user->id && Allowed::open($server) ? Made::query()->where('server_id', $server->id)->where('status', Made::READY)->first() : null;
        $move = Move::query()->where('server_id', $server->id)->where('created_at', '>', now()->getTimestamp() - 900)->latest('id')->first();
        $start = $user->can('control.start', $server);

        return new JsonResponse(['there' => true, 'mode' => Options::get('mode'), 'start' => $start, 'held' => $start ? Page::held($server) : null,
            'move' => $move === null || ! $start ? null : ['status' => $move->status, 'at' => $move->created_at, 'problem' => $move->problem === null ? null : (new Refused($move->problem))->say()],
            'own' => $own !== null, ...($own === null ? [] : Arr::only(Page::look($server, Game::query()->with('egg')->find($own->game_id)), ['scene', 'guess'])), 'resize' => $own !== null && Options::get('resize'), 'delete' => $own !== null && Options::get('delete'), 'switch' => $own !== null && Near::switches($user, $server)]);
    }

    /** Would it start, and what could make room for it? */
    public function room(Request $request, Server $server): JsonResponse
    {
        return $this->say(function () use ($request, $server): array {
            $user = $this->may($request, 'control.start', $server);
            $no = Runs::watched() && Count::covers($server) ? Runs::ask($server) : null;

            return ['fits' => $no === null, 'word' => $no?->word, 'message' => $no?->say(), 'size' => ['memory' => (int) $server->memory, 'cpu' => (int) $server->cpu], ...($no === null || ! Options::running() ? ['memory' => 0, 'cpu' => 0, 'servers' => []] : Runs::room($user, $server))];
        });
    }

    public function start(Request $request, Server $server): JsonResponse
    {
        $asked = $request->validate(['stop' => ['present', 'array', 'list', 'max:100'], 'stop.*' => ['string', 'max:40', 'distinct']]);

        return $this->say(function () use ($request, $server, $asked): array {
            $user = $this->may($request, 'control.start', $server);
            Count::covers($server) || throw new Refused('not_yours');
            Options::fresh();

            return ['moving' => Move::begin($user, $server, $asked['stop']) !== null];
        });
    }

    public function size(Request $request, Server $server): JsonResponse
    {
        return $this->say(fn (): array => Change::form($this->user($request), $this->own($request, $server)));
    }

    public function resize(Request $request, Server $server): JsonResponse
    {
        $request->validate(['size' => ['required', 'array'], 'size.*' => ['required', 'integer:strict', 'between:0,1073741824']]);

        return $this->say(function () use ($request, $server): array {
            $made = $this->own($request, $server);
            Change::resize($this->user($request), $made, (array) $request->input('size'));

            return Change::form($this->user($request), $made->refresh());
        });
    }

    public function delete(Request $request, Server $server): JsonResponse
    {
        $request->validate(['name' => ['required', 'string', 'max:191']]);

        return $this->say(function () use ($request, $server): array {
            Change::delete($this->user($request), $this->own($request, $server), (string) $request->input('name'));

            return ['ok' => true];
        });
    }

    private function own(Request $request, Server $server): Made
    {
        Allowed::open($server) || throw new Refused('not_yours');

        return Change::own($this->user($request), $server->uuidShort);
    }

    private function may(Request $request, string $right, Server $server): User
    {
        $user = $this->user($request);
        $user->can($right, $server) || throw new Refused('right');

        return $user;
    }

    private function user(Request $request): User
    {
        return $request->user();
    }
}
