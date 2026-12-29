<?php

// Starts the panel in this process and gives $is, $ask, $json and people of our own. Whatever begins with creatx- is ours and goes away at the end.
declare(strict_types=1);

use Creator\Game;
use Creator\Made;
use Creator\Maker;
use Creator\Options;
use Creator\Share;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pterodactyl\Contracts\Servers\DeletesServers;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

ini_set('memory_limit', '1G');
require '/app/vendor/autoload.php';
require __DIR__.'/own.php';
$app = require '/app/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$own = getenv('CREATORX') ?: null;
if ($own !== null && ! str_starts_with((string) (new ReflectionClass(Maker::class))->getFileName(), $own)) {
    exit("The installed code would be tested, not the one of this folder.\n");
}
// Without this a failure outside the tests' own catch ends with code 0.
set_exception_handler(function (Throwable $problem): void {
    echo $problem, "\n";
    exit(1);
});
$app->instance('request', Request::create((string) config('app.url')));
Illuminate\Support\Facades\Notification::fake();
$app->bind(Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, fn () => new class
{
    public function handle($request, $next)
    {
        return $next($request);
    }
});

$wrong = $asked = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what: wanted ", json_encode($want, JSON_UNESCAPED_UNICODE), ', got ', json_encode($got, JSON_UNESCAPED_UNICODE), "\n";
    }
};
$last = null;
$waits = 0;
$ask = function (?User $user, string $method, string $path, array $body = [], ?string $key = null) use ($app, $kernel, &$last, &$ask, &$waits): int {
    $app->forgetScopedInstances();
    Options::fresh();
    $headers = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'] + ($key === null ? [] : ['HTTP_AUTHORIZATION' => "Bearer $key"]);
    $request = Request::create("/api/$path", $method, $method === 'GET' ? $body : [], server: $headers, content: $method === 'GET' ? null : json_encode($body, JSON_PRESERVE_ZERO_FRACTION));
    $app->instance('request', $request);
    $app['auth']->forgetGuards();
    if ($user) {
        $app['auth']->guard('web')->setUser($user->fresh());
    }
    $last = $kernel->handle($request);
    // The limit of the panel stays as it is: we wait as long as it says.
    if ($last->getStatusCode() === 429 && $waits < 20) {
        $waits++;
        $pause = min(61, max(1, (int) $last->headers->get('Retry-After', '60')));
        echo "waited {$pause} s for the request limit ($path)\n";
        sleep($pause + 1);

        return $ask($user, $method, $path, $body, $key);
    }
    if ($last->getStatusCode() >= 500) {
        echo "$path: ", substr((string) $last->getContent(), 0, 1200), "\n";
    }

    return $last->getStatusCode();
};
$json = function (?string $key = null) use (&$last): mixed {
    return data_get(json_decode((string) $last->getContent(), true), $key);
};
/** What was said when something was refused: the English sentence with its numbers taken out is compared by its beginning. */
$says = fn (): string => (string) ($json('message') ?? $json('errors.0.detail') ?? '');
$until = function (callable $good, int $seconds = 40): bool {
    for ($end = time() + $seconds; time() < $end; usleep(400_000)) {
        if ($good()) {
            return true;
        }
    }

    return false;
};
$me = fn (string $path = ''): string => 'client/extensions/creator'.$path;
$adm = fn (string $path = ''): string => 'admin/extensions/creator'.$path;
$srv = fn (Server $server, string $path = ''): string => "client/servers/$server->uuid/extensions/creator$path";

const STASH = '/tmp/creatx.json';
$clean = function (): void {
    foreach (Server::query()->whereIn('owner_id', User::query()->where('username', 'like', 'creatx-%')->select('id'))->get() as $old) {
        app(DeletesServers::class)->withForce()->delete($old);
    }
    Made::query()->whereIn('user_id', User::query()->where('username', 'like', 'creatx-%')->select('id'))->delete();
    User::query()->where('username', 'like', 'creatx-%')->delete();
    $eggs = Egg::query()->where('name', 'like', 'Creatx %')->pluck('id');
    Game::query()->whereIn('egg_id', $eggs)->delete();
    EggVariable::query()->whereIn('egg_id', $eggs)->delete();
    Egg::query()->whereKey($eggs)->delete();
    Allocation::query()->where('ip_alias', 'creatx')->delete();
    // What the owner of this panel had set up stands as it was.
    if (is_file(STASH)) {
        $old = json_decode((string) file_get_contents(STASH), true);
        foreach (['creator_options', 'creator_shares', 'creator_games'] as $table) {
            DB::table($table)->delete();
            foreach ($old[$table] as $row) {
                DB::table($table)->insert($row);
            }
        }
        unlink(STASH);
    }
};
