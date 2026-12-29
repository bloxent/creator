<?php

// "Only what runs counts" on a real node: every way a server can start that can be tried from here. The node, the panel's own processes and its
// worker answer, so the code of this folder has to be installed. tests/run.sh <panel>
declare(strict_types=1);

use Creator\Made;
use Creator\Runs;
use Creator\Share;
use Creator\Watch;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\ActivityLog;
use Pterodactyl\Models\Server;

require __DIR__.'/setup.php';
$state = fn (Server $server): ?string => Runs::state($server);
$is2 = fn (Server $server, string $want, int $seconds = 40): bool => $until(fn (): bool => $state($server) === $want, $seconds);
/** Nothing of it runs, also not a moment later. */
$stays = function (Server $server) use ($state): bool {
    for ($n = 0; $n < 8; $n++) {
        usleep(700_000);
        if ($state($server) !== 'offline') {
            return false;
        }
    }

    return true;
};
$direct = fn (Server $server, string $signal) => Daemon::server($server)->power($signal);
$places = fn (): array => DB::table('creator_runs')->join('servers', 'servers.id', '=', 'creator_runs.server_id')->where('servers.name', 'like', 'Creatx%')->orderBy('servers.name')->pluck('servers.name')->all();
/** The console of the page: a websocket to the node with the panel's word. */
$console = function (string $url, string $token, array $send): string {
    $to = parse_url($url);
    $line = stream_socket_client("tcp://$to[host]:$to[port]", $no, $why, 5);
    stream_set_timeout($line, 3);
    fwrite($line, "GET $to[path] HTTP/1.1\r\nHost: $to[host]:$to[port]\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Key: ".base64_encode(random_bytes(16))."\r\nSec-WebSocket-Version: 13\r\nOrigin: ".config('app.url')."\r\n\r\n");
    $say = function (array $what) use ($line): void {
        $text = (string) json_encode($what);
        $mask = random_bytes(4);
        $size = strlen($text) < 126 ? chr(0x80 | strlen($text)) : chr(0x80 | 126).pack('n', strlen($text));
        fwrite($line, chr(0x81).$size.$mask.($text ^ str_repeat($mask, intdiv(strlen($text), 4) + 1)));
    };
    $heard = '';
    usleep(300_000);
    $say(['event' => 'auth', 'args' => [$token]]);
    usleep(500_000);
    $say($send);
    for ($end = microtime(true) + 3; microtime(true) < $end;) {
        $heard .= (string) fread($line, 8192);
    }
    fclose($line);

    return $heard;
};
try {
    $owner = $person('owner');
    $one = $game('One');
    $crash = fn (Server $server) => Daemon::server($server)->commands('crash');
    $all = $share('all', null, ['memory' => 600, 'cpu' => 200, 'disk' => 2000, 'servers' => 6, 'databases' => 0, 'backups' => 0, 'ports' => 0]);
    $set(['mode' => 'running', 'promise' => 500]);
    $key = $owner->createToken('Creatx', []);
    $token = $key->accessToken->identifier.$key->plainTextToken;
    $http = fn (string $method, string $path, array $body = []): Illuminate\Http\Client\Response => Http::withToken($token)->acceptJson()->timeout(30)->send($method, 'http://localhost/api/client/'.$path, $method === 'GET' ? [] : ['json' => $body]);

    // Three servers of 300 MB in a share of 600, made by the panel's own worker
    foreach (['A', 'B', 'C'] as $name) {
        $is("ordered $name", 200, $ask($owner, 'POST', $me(), $order($one, ['name' => "Creatx $name", 'size' => ['memory' => 300, 'cpu' => 50, 'disk' => 200, 'databases' => 0, 'backups' => 0, 'ports' => 0]])));
        $is("made $name", true, $until(fn (): bool => Made::query()->where('name', "Creatx $name")->value('status') === 'ready', 150));
        if ($name !== 'C') {
            $is("$name started by itself", true, $is2(Server::query()->where('name', "Creatx $name")->firstOrFail(), 'running'));
        }
    }
    [$a, $b, $c] = array_map(fn (string $name): Server => Server::query()->with('node')->where('name', "Creatx $name")->firstOrFail(), ['A', 'B', 'C']);
    $is('the third is made, and stays off', [true, ['Creatx A', 'Creatx B']], [$stays($c), $places()]);

    // Every way
    $got = $http('POST', "servers/$c->uuid/power", ['signal' => 'start']);
    $is('the button and a key: said in words', [true, true], [$got->status() >= 400 && $got->status() < 500, str_contains($got->body(), 'memory')]);
    $is('the button and a key', true, $stays($c));
    $http('POST', "servers/$c->uuid/power", ['signal' => 'restart']);
    $is('restart of one that is off', true, $stays($c));
    $direct($c, 'start');
    $is('an extension that asks the node itself', true, $stays($c));
    $web = $http('GET', "servers/$c->uuid/websocket")->json('data');
    $heard = $console($web['socket'], $web['token'], ['event' => 'set state', 'args' => ['start']]);
    $is('the console: connected', true, str_contains($heard, 'auth success'));
    $is('the console', true, $stays($c));
    $plan = $http('POST', "servers/$c->uuid/schedules", ['name' => 'Up', 'is_active' => true, 'only_when_online' => false, 'minute' => '0', 'hour' => '0', 'day_of_month' => '1', 'month' => '1', 'day_of_week' => '*'])->json('attributes.id');
    $http('POST', "servers/$c->uuid/schedules/$plan/tasks", ['action' => 'power', 'payload' => 'start', 'time_offset' => 0, 'continue_on_failure' => false]);
    $is('a schedule was run', 202, $http('POST', "servers/$c->uuid/schedules/$plan/execute")->status());
    $is('a schedule', true, $stays($c));
    $is('nobody else went off for it', ['running', 'running'], [$state($a), $state($b)]);
    $is('the log says it once in a while, not each time', true, ActivityLog::query()->where('event', 'server:creator.held')->whereHas('subjects', fn ($some) => $some->where('subject_id', $c->id))->count() === 1);
    $ask($owner, 'GET', $srv($c, '/here'));
    $is('and the page of the server says it', 'full_memory', $json('held.word'));

    // The panel tells the node about a change: that is no start, and takes no place
    $http('PUT', "servers/$c->uuid/startup/variable", ['key' => 'MOTD', 'value' => 'x']);
    app(Pterodactyl\Contracts\Servers\UpdatesServerBuild::class);
    $is('a changed size of one that is off', 200, $ask($owner, 'PUT', $srv($c, '/size'), ['size' => ['disk' => 210]]));
    sleep(8);
    $is('no place was taken for it', ['Creatx A', 'Creatx B'], $places());
    $is('the node knows it', true, $stays($c));

    // One goes off, by the console of the game: the place is free with the next question
    $direct($a, 'stop');
    $is('A is off', true, $is2($a, 'offline'));
    $is('C has room now', [200, true], [$ask($owner, 'GET', $srv($c, '/room')), $json('fits')]);
    $is('and starts', [204, true], [$http('POST', "servers/$c->uuid/power", ['signal' => 'start'])->status(), $is2($c, 'running')]);
    $direct($a, 'start');
    $is('A does not any more', true, $stays($a));

    // Which one may be stopped for it?
    $is('what could make room', [200, false, 'full_memory', 300, ['Creatx B', 'Creatx C']], [$ask($owner, 'GET', $srv($a, '/room')), $json('fits'), $json('word'), $json('memory'), array_column($json('servers'), 'name')]);
    $is('nothing chosen', 409, $ask($owner, 'POST', $srv($a, '/start'), ['stop' => []]));
    $is('one that is not there', 409, $ask($owner, 'POST', $srv($a, '/start'), ['stop' => ['nothere1']]));
    $is('C goes for A', [200, true], [$ask($owner, 'POST', $srv($a, '/start'), ['stop' => [$c->uuidShort]]), $json('moving')]);
    $is('twice', 409, $ask($owner, 'POST', $srv($a, '/start'), ['stop' => [$b->uuidShort]]));
    $is('A runs, C is off, B was left alone', [true, 'offline', 'running'], [$is2($a, 'running', 60), $state($c), $state($b)]);

    // Restart keeps the place
    $is('restart', [204, true], [$http('POST', "servers/$a->uuid/power", ['signal' => 'restart'])->status(), $until(fn (): bool => $state($a) !== 'running', 20) && $is2($a, 'running', 60)]);

    // All of them at the same moment, by the node: never more than two
    foreach (range(1, 4) as $round) {
        foreach ([$a, $b, $c] as $server) {
            $state($server) === 'offline' || $direct($server, 'stop');
        }
        foreach ([$a, $b, $c] as $server) {
            $is2($server, 'offline');
        }
        Watch::dispatchSync();
        $answers = Http::pool(fn ($pool) => array_map(fn (Server $server) => $pool->withToken($a->node->getDecryptedKey())->acceptJson()->post(rtrim($a->node->getConnectionAddress(), '/')."/api/servers/$server->uuid/power", ['action' => 'start', 'wait_seconds' => 30]), [$a, $b, $c]));
        $is("round $round: the node took all three", [202, 202, 202], array_values(array_map(fn ($one): int => $one instanceof Throwable ? 0 : $one->status(), $answers)));
        $until(fn (): bool => count(array_filter([$a, $b, $c], fn (Server $one): bool => $state($one) === 'running')) >= 2, 40);
        sleep(3);
        $is("round $round: two run", ['offline', 'running', 'running'], collect([$a, $b, $c])->map($state)->sort()->values()->all());
    }

    // Started, seen, and off again within seconds: the place is free at once
    foreach ([$a, $b, $c] as $server) {
        $state($server) === 'offline' || $direct($server, 'stop');
        $is2($server, 'offline');
    }
    DB::table('creator_runs')->whereIn('server_id', [$a->id, $b->id, $c->id])->delete();
    foreach ([$a, $b] as $server) {
        $direct($server, 'start');
        $is2($server, 'running');
    }
    $is('the places learn that they run', true, $until(fn (): bool => DB::table('creator_runs')->whereIn('server_id', [$a->id, $b->id])->where('seen', true)->count() === 2, 25));
    foreach ([$a, $b] as $server) {
        $direct($server, 'stop');
        $is2($server, 'offline');
    }
    $direct($c, 'start');
    $is('a third one starts right after', true, $is2($c, 'running'));

    // A crash: the node starts it again, through the same door
    foreach ([$a, $b, $c] as $server) {
        $state($server) === 'offline' || $direct($server, 'stop');
        $is2($server, 'offline');
    }
    DB::table('creator_runs')->whereIn('server_id', [$a->id, $b->id, $c->id])->delete();
    $direct($a, 'start');
    $is('A runs', true, $is2($a, 'running'));
    sleep(2);
    $crash($a);
    $is('a crash with room: it comes back', true, $until(fn (): bool => $state($a) !== 'running', 20) && $is2($a, 'running', 40));
    sleep(62);
    $all->forceFill(['amounts' => ['memory' => 200] + $all->amounts])->save();
    $crash($a);
    $is('a crash without room: it stays off', [true, true], [$is2($a, 'offline'), $stays($a)]);
    $ask($owner, 'GET', $srv($a, '/here'));
    $is('and the page knows why', 'too_large', $json('held.word'));

    // By a way the door does not see: it runs and has no place
    $all->forceFill(['amounts' => ['memory' => 600] + $all->amounts])->save();
    foreach ([$a, $b] as $server) {
        $direct($server, 'start');
        $is2($server, 'running');
    }
    DB::table('creator_runs')->where('server_id', $b->id)->delete();
    Watch::dispatchSync();
    $is('there is room: it gets its place', ['Creatx A', 'Creatx B'], $places());
    DB::table('creator_runs')->where('server_id', $b->id)->delete();
    $all->forceFill(['amounts' => ['memory' => 400] + $all->amounts])->save();
    Watch::dispatchSync();
    $is('there is none: it is stopped, the other one stays', [true, 'running', true], [$is2($b, 'offline'), $state($a), ActivityLog::query()->where('event', 'server:creator.righted')->whereHas('subjects', fn ($some) => $some->where('subject_id', $b->id))->exists()]);

    // Strict: every start is free. Back to running: what runs is taken over
    $set(['mode' => 'strict']);
    DB::table('creator_runs')->delete();
    $direct($b, 'start');
    $is('strict leaves starts alone', true, $is2($b, 'running'));
    $now = ['open' => true, 'mode' => 'running', 'count_all' => false, 'approve' => false, 'promise' => 500, 'resize' => true, 'delete' => true, 'install' => 120, 'text' => ''];
    $is('changed to what runs', 200, $ask($admin, 'PUT', $adm('/options'), $now));
    $is('everything that runs is taken over', true, $until(fn (): bool => $places() === ['Creatx A', 'Creatx B'], 60));
    sleep(3);
    $is('and nothing was stopped for it', ['running', 'running'], [$state($a), $state($b)]);

    // The machine is full although the share is not
    $all->forceFill(['amounts' => ['memory' => null] + $all->amounts])->save();
    $memory = $node->memory;
    $node->forceFill(['memory' => Runs::onNode($node) + 100])->save();
    $got = $http('POST', "servers/$c->uuid/power", ['signal' => 'start']);
    $is('the machine is full', [true, true], [str_contains($got->body(), 'machine is full'), $stays($c)]);
    $node->forceFill(['memory' => $memory])->save();
    $is('and then not', true, $http('POST', "servers/$c->uuid/power", ['signal' => 'start'])->successful() && $is2($c, 'running'));
} finally {
    isset($memory) && $node->forceFill(['memory' => $memory])->save();
    $clean();
}
echo "$asked asked, $wrong wrong\n";
exit($wrong ? 1 : 0);
