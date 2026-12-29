<?php

declare(strict_types=1);

namespace Creator;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\User;

/** /api/client/extensions/creator: everybody who is signed in, for themselves. */
final class ClientController
{
    use Answers;

    public function page(Request $request): JsonResponse
    {
        return $this->say(fn (): array => Page::all($this->user($request)));
    }

    /** What the nodes say about the servers of this person. Asked by itself, so that a slow node never holds the page. */
    public function states(Request $request): JsonResponse
    {
        $user = $this->user($request);

        return new JsonResponse(['states' => (object) Cache::remember("creator:states:$user->id", 4, function () use ($user): array {
            $until = microtime(true) + 8;
            $states = [];
            foreach (Count::servers($user)->with('node')->whereNull('status')->limit(60)->get() as $server) {
                $states[$server->uuidShort] = microtime(true) < $until ? Runs::state($server) : null;
            }

            return $states;
        })]);
    }

    public function near(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $shares = Shares::of($user);

        return new JsonResponse(['there' => $shares->share !== null || Count::servers($user)->exists(), 'open' => Options::get('open') && $shares->share !== null && Game::query()->where('shown', true)->exists(), 'mode' => Options::get('mode'), 'share' => Page::share($user)]);
    }

    public function more(Request $request, int $id): JsonResponse
    {
        return $this->say(function () use ($request, $id): array {
            $user = $this->user($request);
            $game = Wish::game(Shares::of($user), $id);

            return ['templates' => Near::templates($user, $game), 'domains' => Near::domains($game)];
        });
    }

    public function order(Request $request): JsonResponse
    {
        return $this->say(fn (): array => ['wish' => Page::wish(Desk::order($this->user($request), $request->all())->refresh())]);
    }

    public function drop(Request $request, int $id): JsonResponse
    {
        return $this->say(function () use ($request, $id): array {
            Desk::drop(Made::query()->where('user_id', $this->user($request)->id)->findOrFail($id));

            return ['ok' => true];
        });
    }

    private function user(Request $request): User
    {
        return $request->user();
    }
}
