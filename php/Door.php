<?php

declare(strict_types=1);

namespace Creator;

use Closure;
use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Throwable;

/**
 * The one door every start goes through. Wings (server/power.go, onBeforeStart) asks GET /api/remote/servers/{uuid} before each start: by the button, the
 * console connection, an API key, a schedule, an extension, after a crash and after the machine was restarted. Without an answer it does not start.
 *
 * It asks the same for "read your settings again", which the panel itself sets off after a change. That is no start, so the panel's own question
 * is announced (see announce) and answered once. Whoever starts in exactly that moment would get through; a look some seconds later finds it.
 */
final class Door
{
    /** @param Closure(Request): mixed $next */
    public function handle(Request $request, Closure $next): mixed
    {
        if ($request->isMethod('GET') && preg_match('~/servers/([0-9a-f-]{36})/?$~D', $request->getPathInfo(), $found) === 1) {
            try {
                $no = $this->no($request, $found[1]);
            } catch (Throwable $trouble) {
                // A fault of ours never keeps a server off. The look of every minute comes behind it.
                report($trouble);
                $no = null;
            }
            if ($no !== null) {
                // No number from 500 on: those Wings asks again and again.
                return new JsonResponse(['errors' => [['code' => 'Creator', 'status' => '409', 'detail' => $no->say('en')]]], 409);
            }
        }

        return $next($request);
    }

    private function no(Request $request, string $uuid): ?Refused
    {
        if (Made::query()->where(['server_uuid' => $uuid, 'status' => Made::CLEARING])->exists()) {
            return new Refused('clearing');
        }
        if (! Runs::watched()) {
            return null;
        }
        $node = $request->attributes->get('node');
        $server = Server::query()->with(['user', 'node'])->where('uuid', $uuid)->first();
        // While it is installed, moved, restored or suspended nothing starts, and the node has to know its settings.
        if ($server === null || ! $node instanceof Node || $server->node_id !== $node->id || $server->status !== null || $server->transfer !== null || ! Count::covers($server)) {
            return null;
        }
        // It speaks, so it is back: the look of every minute need not wait any longer.
        Cache::forget("creator:away:$node->id");
        if (self::expected($uuid)) {
            Runs::has($server->id) || LookAgain::dispatch($server->id)->delay(6);

            return null;
        }
        $no = Runs::take($server);
        if ($no !== null) {
            Runs::note($server, $no);

            return $no;
        }
        Cache::forget("creator:held:$server->id");
        Options::running() && LookAgain::dispatch($server->id)->delay(4);

        return null;
    }

    /** The panel is about to tell a node to read the settings of a server again. */
    public static function announce(RequestSending $sending): void
    {
        if ($sending->request->method() === 'POST' && preg_match('~/api/servers/([0-9a-f-]{36})/sync$~D', $sending->request->url(), $found) === 1) {
            rescue(function () use ($found): void {
                if (Runs::watched()) {
                    Cache::add("creator:sync:$found[1]", 0, 30);
                    Cache::increment("creator:sync:$found[1]");
                }
            });
        }
    }

    /** One announcement answers one question. */
    private static function expected(string $uuid): bool
    {
        $key = "creator:sync:$uuid";
        if (! Cache::has($key)) {
            return false;
        }
        if ((int) Cache::decrement($key) >= 0) {
            return true;
        }
        Cache::increment($key);

        return false;
    }
}
