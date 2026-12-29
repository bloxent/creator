<?php

// Every route with and without the right, bad input, and that nobody gets more than their share: tests/run.sh <panel>
declare(strict_types=1);

use Creator\Count;
use Creator\Desk;
use Creator\Ends;
use Creator\Files;
use Creator\Game;
use Creator\Made;
use Creator\Maker;
use Creator\Move;
use Creator\Options;
use Creator\PackFiles;
use Creator\Refused;
use Creator\Runs;
use Creator\Share;
use Creator\Shares;
use Illuminate\Bus\UniqueLock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\ActivityLog;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Subuser;

require __DIR__.'/setup.php';
// The panel's own worker runs the installed code: here nothing is handed to it, the steps are done by hand.
config(['queue.default' => 'nothing', 'queue.connections.nothing' => ['driver' => 'null']]);
// What the node answers can be bent: $bend gets every question and gives an answer of its own, or null for the real one.
$bend = null;
Http::fake(function ($question) use (&$bend) {
    return $bend === null ? null : $bend($question);
});
$run = function (Made $made, int $seconds = 120) use ($until): string {
    $until(function () use ($made): bool {
        Maker::step($made->id);

        return ! in_array($made->refresh()->status, [Made::MAKING, Made::INSTALLING, Made::FINISHING], true);
    }, $seconds);

    return $made->status;
};
$newest = fn (): Made => Made::query()->latest('id')->firstOrFail();
/** Several people at exactly the same moment, each in a process of its own. @return list<array{0: int, 1: string}> */
$race = function (array $acts): array {
    $at = microtime(true) + 6;
    $all = [];
    foreach ($acts as [$user, $method, $path, $body]) {
        $pipes = [];
        $all[] = [proc_open(['php', __DIR__.'/act.php', (string) $at, $user->username, $method, $path, json_encode($body)], [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes), $pipes[1]];
    }

    return array_map(function (array $one): array {
        $said = trim((string) stream_get_contents($one[1]));
        proc_close($one[0]);

        return json_decode((string) substr($said, (int) strrpos("\n$said", "\n[")), true) ?? [0, $said];
    }, $all);
};
try {
    [$owner, $helper, $viewer, $stranger] = [$person('owner'), $person('helper'), $person('viewer'), $person('stranger')];
    $plain = $game('Plain', ['ports' => [['name' => 'Query', 'env' => 'QUERY_PORT', 'offset' => 1]], 'free' => ['MODE', 'MOTD'], 'values' => ['ADMIN_PASSWORD' => 'fixed'], 'images' => ['~byteprint-game:1'],
        'schedules' => [['name' => 'Morning', 'cron' => ['0', '5', '*', '*', '*'], 'online' => true, 'tasks' => [['action' => 'command', 'payload' => 'say Hello', 'offset' => 0], ['action' => 'power', 'payload' => 'restart', 'offset' => 10]]]]]);
    $hidden = $game('Hidden', [], null, false);
    $other = $game('Other');

    // Who gets in
    $people = [['GET', ''], ['GET', '/states'], ['GET', '/near'], ['GET', "/games/$plain->id"], ['POST', ''], ['DELETE', '/wishes/1']];
    foreach ($people as [$method, $path]) {
        $is("nobody $method $path", 401, $ask(null, $method, $me($path)));
    }
    $owners = [['GET', ''], ['GET', '/count'], ['GET', "/nodes/$node->id"], ['GET', '/games'], ['GET', "/eggs/$egg->id"], ['GET', '/servers'], ['GET', '/shares'], ['GET', '/people'], ['GET', "/people/$owner->id"], ['GET', '/wishes'], ['GET', '/options'],
        ['POST', '/games'], ['PUT', '/games'], ['PUT', "/games/$plain->id"], ['DELETE', "/games/$plain->id"], ['PUT', "/games/$plain->id/files"], ['POST', '/copy'], ['POST', '/pictures'], ['POST', '/shares'], ['PUT', '/shares/1'], ['DELETE', '/shares/1'], ['POST', '/wishes/1'], ['PUT', '/options']];
    foreach ($owners as [$method, $path]) {
        $is("nobody admin $method $path", 401, $ask(null, $method, $adm($path)));
        $is("a person admin $method $path", 403, $ask($owner, $method, $adm($path)));
        $method === 'GET' && $is("admin $method $path", 200, $ask($admin, $method, $adm($path)));
    }
    $is('nothing was deleted', true, Game::query()->whereKey($plain->id)->exists());

    // Without a share there is nothing
    $is('page without a share', [200, false, []], [$ask($owner, 'GET', $me()), $json('share.has'), $json('games')]);
    $is('near without a share', [200, false], [$ask($owner, 'GET', $me('/near')), $json('there')]);
    $is('no share, no server', [409, 0], [$ask($owner, 'POST', $me(), $order($plain)), Made::query()->where('user_id', $owner->id)->count()]);

    // The owner sets it up, by the forms
    $amounts = fn (array $more = []): array => $more + array_fill_keys(Share::AMOUNTS, null);
    $form = fn (array $more = []): array => $more + ['kind' => 'all', 'of' => null, 'amounts' => $amounts(['memory' => 600, 'cpu' => 100, 'disk' => 1000, 'servers' => 2, 'databases' => 0, 'backups' => 1, 'ports' => 1]), 'games' => [], 'days' => null, 'ends_at' => null, 'after' => 'keep', 'delete_days' => null];
    $is('a share', 200, $ask($admin, 'POST', $adm('/shares'), $form()));
    $allId = $json('id');
    foreach (['twice' => $form(), 'no such person' => $form(['kind' => 'person', 'of' => 999_999_999]), 'no such role' => $form(['kind' => 'role', 'of' => 1]), 'no such kind' => $form(['kind' => 'king']), 'new without days' => $form(['kind' => 'new']), 'below nothing' => $form(['kind' => 'person', 'of' => $owner->id, 'amounts' => $amounts(['memory' => -1])]),
        'words for numbers' => $form(['kind' => 'person', 'of' => $owner->id, 'amounts' => $amounts(['memory' => '5'])]), 'an amount that is not there' => $form(['kind' => 'person', 'of' => $owner->id, 'amounts' => $amounts(['stars' => 1])]), 'a game that is not there' => $form(['kind' => 'person', 'of' => $owner->id, 'games' => [999_999]]),
        'deletes without days' => $form(['kind' => 'person', 'of' => $owner->id, 'ends_at' => time() + 9, 'after' => 'delete'])] as $what => $body) {
        $is("share: $what", true, in_array($ask($admin, 'POST', $adm('/shares'), $body), [409, 422], true));
    }
    $is('share for a person', 200, $ask($admin, 'POST', $adm('/shares'), $form(['kind' => 'person', 'of' => $stranger->id, 'games' => [$other->id], 'amounts' => $amounts(['memory' => 300])])));
    $strangers = $json('id');
    $is('share without an end says keep', 'keep', Share::query()->find($strangers)->after);
    $ask($admin, 'GET', $adm('/shares'));
    $mark = collect($json('shares'))->firstWhere('id', $strangers)['mark'];
    $body = ['mark' => $mark] + $form(['kind' => 'person', 'of' => $stranger->id, 'games' => [$other->id], 'amounts' => $amounts(['memory' => 400])]);
    $is('changed', 200, $ask($admin, 'PUT', $adm("/shares/$strangers"), $body));
    $is('somebody else has changed it', [409, 'changed'], [$ask($admin, 'PUT', $adm("/shares/$strangers"), $body), $json('word')]);
    $is('shares, the most specific first', [['person', 'all'], 'creatx-stranger'], [array_column($json() ? ($ask($admin, 'GET', $adm('/shares')) ? $json('shares') : []) : [], 'kind'), $json('shares.0.name')]);
    $is('a person at the admin', [200, 'person', 400], [$ask($admin, 'GET', $adm("/people/$stranger->id")), $json('share.why.0.kind'), $json('share.limits.memory')]);

    // Games
    $gameForm = fn (array $more = [], array $rule = []): array => $more + ['egg_id' => $egg->id, 'name' => 'Formed', 'text' => 'One sentence', 'group' => null, 'shown' => true, 'picture' => null, 'scene' => 'blocks', 'rules' => $rule + ['values' => ['MODE' => 'hard', 'NOT_THERE' => 'x'], 'free' => ['MOTD', 'NOT_THERE']] + $rules];
    $is('a game', 200, $ask($admin, 'POST', $adm('/games'), $gameForm()));
    $formed = Game::query()->findOrFail($json('game.id'));
    $is('what the egg does not have is left out', [['MODE' => 'hard'], ['MOTD']], [$formed->rule('values'), $formed->rule('free')]);
    foreach (['sizes the wrong way round' => ['least' => ['memory' => 300, 'cpu' => 10, 'disk' => 100]], 'port into nothing' => ['ports' => [['name' => 'a', 'env' => 'NOT_THERE', 'offset' => null]]], 'range' => ['range' => '70000'], 'range backwards' => ['range' => '30-20'], 'range with words' => ['range' => 'a; drop'],
        'node' => ['nodes' => [999_999]], 'cron' => ['schedules' => [['name' => 'x', 'cron' => ['99', '*', '*', '*', '*'], 'online' => false, 'tasks' => [['action' => 'command', 'payload' => 'x', 'offset' => 0]]]]], 'no step' => ['schedules' => [['name' => 'x', 'cron' => ['1', '*', '*', '*', '*'], 'online' => false, 'tasks' => []]]],
        'power word' => ['schedules' => [['name' => 'x', 'cron' => ['1', '*', '*', '*', '*'], 'online' => false, 'tasks' => [['action' => 'power', 'payload' => 'explode', 'offset' => 0]]]]], 'distance of nothing' => ['ports' => [['name' => 'a', 'env' => null, 'offset' => 0]]], 'image with a gap' => ['images' => ['a b']]] as $what => $rule) {
        $is("game: $what", true, in_array($ask($admin, 'POST', $adm('/games'), $gameForm([], $rule)), [409, 422], true));
    }
    $is('game: egg that is not there', 422, $ask($admin, 'POST', $adm('/games'), $gameForm(['egg_id' => 999_999])));
    $is('game: saved again', [200, 2], [$ask($admin, 'PUT', $adm("/games/$formed->id"), $gameForm(['name' => 'Newer', 'version' => 1])), $json('game.version')]);
    $is('game: somebody was faster', [409, 'Newer'], [$ask($admin, 'PUT', $adm("/games/$formed->id"), $gameForm(['name' => 'Older', 'version' => 1])), $formed->fresh()->name]);
    $is('order and groups', 200, $ask($admin, 'PUT', $adm('/games'), ['groups' => [['id' => 'g1', 'name' => 'Building']], 'games' => [['id' => $other->id, 'group' => 'g1'], ['id' => $plain->id, 'group' => 'g1'], ['id' => $formed->id, 'group' => 'nope']]]));
    $is('sorted', [['Other', 'Plain', 'Newer'], 'g1', null], [array_slice(Game::query()->where('shown', true)->orderBy('position')->pluck('name')->all(), 0, 3), $plain->fresh()->group, $formed->fresh()->group]);
    $is('group twice', 422, $ask($admin, 'PUT', $adm('/games'), ['groups' => [['id' => 'g1', 'name' => 'A'], ['id' => 'g1', 'name' => 'B']], 'games' => []]));
    $is('a game goes', [200, false], [$ask($admin, 'DELETE', $adm("/games/$formed->id")), Game::query()->whereKey($formed->id)->exists()]);

    // Settings
    $options = ['open' => true, 'mode' => 'strict', 'count_all' => false, 'approve' => false, 'promise' => 100, 'resize' => true, 'delete' => true, 'install' => 120, 'text' => null];
    $is('settings', [200, 'strict'], [$ask($admin, 'PUT', $adm('/options'), $options), $json('mode')]);
    $is('only one of them', [200, 'strict', 300, true], [$ask($admin, 'PUT', $adm('/options'), ['install' => 300]), $json('mode'), $json('install'), $json('resize')]);
    $ask($admin, 'PUT', $adm('/options'), $options);
    foreach ([['mode' => 'free'], ['promise' => 20], ['install' => 1], ['open' => 'yes'], ['text' => str_repeat('x', 501)]] as $bad) {
        $is('settings: '.json_encode($bad), 422, $ask($admin, 'PUT', $adm('/options'), $bad + $options));
    }

    // What a person sees
    $is('page', [200, ['Other', 'Plain'], 600], [$ask($owner, 'GET', $me()), array_column($json('games'), 'name'), $json('share.limits.memory')]);
    $body = (string) $last->getContent();
    $is('no start command, fixed value, node or image list in it', [false, false, false], [str_contains($body, 'game.py'), str_contains($body, 'fixed'), str_contains($body, (string) $node->name.'"')]);
    $is('the stranger has another game', [200, ['Other']], [$ask($stranger, 'GET', $me()), array_column($json('games'), 'name')]);

    // Nobody chooses what the owner has not opened
    $count = fn (): int => Made::query()->where('user_id', $owner->id)->count();
    $big = fn (array $more): array => ['size' => $more + ['memory' => 256, 'cpu' => 20, 'disk' => 200, 'databases' => 0, 'backups' => 0, 'ports' => 0]];
    foreach (['node' => ['node' => $node->id], 'node_id' => ['node_id' => $node->id], 'egg' => ['egg_id' => 1], 'start command' => ['startup' => 'rm -rf /'], 'port' => ['allocation_id' => 1], 'owner' => ['user_id' => $admin->id], 'image that is not open' => ['image' => 'byteprint-game:1'], 'image from anywhere' => ['image' => 'evil/image:1'],
        'fixed variable' => ['fields' => ['ADMIN_PASSWORD' => 'mine']], 'port variable' => ['fields' => ['QUERY_PORT' => '25565']], 'variable that is not there' => ['fields' => ['LD_PRELOAD' => 'x']], 'variable against its rule' => ['fields' => ['MODE' => 'impossible']], 'variable too long' => ['fields' => ['MOTD' => str_repeat('x', 30)]],
        'more memory than the game' => $big(['memory' => 2049]), 'less than the game' => $big(['memory' => 100]), 'memory without limit' => $big(['memory' => 0]), 'below nothing' => $big(['memory' => -1]), 'processor without limit' => $big(['cpu' => 0]), 'disk without limit' => $big(['disk' => 0]),
        'more memory than the share' => $big(['memory' => 601]), 'more processor' => $big(['cpu' => 101]), 'more disk' => $big(['disk' => 1001]), 'databases' => $big(['databases' => 1]), 'backups' => $big(['backups' => 2]), 'ports' => $big(['ports' => 2]), 'size nobody knows' => $big(['swap' => 4096]), 'half a size' => ['size' => ['memory' => 256]],
        'template without Templates' => ['template' => 1], 'address without Subdomains' => ['address' => ['domain' => 1, 'name' => 'x']], 'name with a line' => ['name' => "a\nb"], 'empty name' => ['name' => '  '], 'long name' => ['name' => str_repeat('x', 61)], 'an old version' => ['version' => 99], 'no mark' => ['press' => 'x'],
        'hidden game' => ['game' => $hidden->id], 'no such game' => ['game' => 999_999]] as $what => $more) {
        $code = $ask($owner, 'POST', $me(), $order($plain, $more));
        $is("order: $what", true, in_array($code, [409, 422], true));
    }
    $is('nothing was made of it', 0, $count());
    $is('a game of another share', 409, $ask($stranger, 'POST', $me(), $order($plain)));

    // A key for programs may look and no more
    $key = $owner->createToken('Creatx', []);
    $plainKey = $key->accessToken->identifier.$key->plainTextToken;
    $is('key looks', 200, $ask(null, 'GET', $me(), [], $plainKey));
    $is('key does not make a server', [403, 0], [$ask(null, 'POST', $me(), $order($plain), $plainKey), $count()]);

    // Seven at the same moment, room for two
    $seen = $race(array_map(fn (): array => [$owner, 'POST', $me(), $order($other)], range(1, 7)));
    $is('seven at once with room for two', [2, 5, 2], [count(array_filter($seen, fn (array $one): bool => $one[0] === 200)), count(array_filter($seen, fn (array $one): bool => $one[0] === 409)), $count()]);
    Made::query()->where('user_id', $owner->id)->delete();
    $same = $order($other);
    $seen = $race(array_fill(0, 4, [$owner, 'POST', $me(), $same]));
    $is('one press four times', [[200, 200, 200, 200], 1], [array_column($seen, 0), $count()]);
    Made::query()->where('user_id', $owner->id)->delete();

    // Made for real
    $is('made', [200, 'making'], [$ask($owner, 'POST', $me(), $order($plain, ['name' => ' Creatx   one ', 'fields' => ['MODE' => 'hard', 'MOTD' => 'Mine']] + $big(['backups' => 1, 'ports' => 1]))), $json('wish.status')]);
    $one = $newest();
    $is('the wish takes from the share at once', [256, 1], [Count::of($owner)->all['memory'], Count::of($owner)->all['servers']]);
    $is('ready', 'ready', $run($one));
    $server = Server::query()->with(['allocations', 'allocation', 'schedules.tasks'])->findOrFail($one->server_id);
    $values = $server->variables->mapWithKeys(fn ($v): array => [$v->env_variable => $v->server_value])->all();
    $is('as wished', ['Creatx one', $owner->id, $egg->id, '~byteprint-game:1', $egg->startup, 256, 20, 200, 0, 1, 3, $node->id], [$server->name, $server->owner_id, $server->egg_id, $server->image, $server->startup, $server->memory, $server->cpu, $server->disk, $server->database_limit, $server->backup_limit, $server->allocation_limit, $server->node_id]);
    $is('values', ['hard', 'Mine', 'fixed', (string) ($server->allocation->port + 1)], [$values['MODE'], $values['MOTD'], $values['ADMIN_PASSWORD'], $values['QUERY_PORT']]);
    $is('ports', [$server->allocation->port, $server->allocation->port + 1], $server->allocations->pluck('port')->sort()->values()->all());
    $is('schedule', ['Morning', '5', ['command', 'power']], [$server->schedules[0]->name, $server->schedules[0]->cron_hour, $server->schedules[0]->tasks->pluck('action')->all()]);
    $is('counts once, with one extra port', [1, 256, 1, 1], [Count::of($owner)->all['servers'], Count::of($owner)->all['memory'], Count::of($owner)->all['ports'], Count::of($owner)->all['backups']]);
    $is('it started by itself', true, $until(fn (): bool => Runs::state($server) === 'running', 40));
    $is('written down', true, ActivityLog::query()->where('event', 'user:creator.make')->where('actor_id', $owner->id)->exists());
    $is('told', true, Notification::sent($owner, Creator\Letter::class, fn (Creator\Letter $one): bool => $one->kind === 'ready')->isNotEmpty());

    // The people of this server
    foreach ([[$helper, ['websocket.connect', 'control.start', 'control.stop', 'startup.read', 'startup.update', 'startup.docker-image']], [$viewer, ['websocket.connect']]] as [$user, $rights]) {
        Subuser::query()->forceCreate(['user_id' => $user->id, 'server_id' => $server->id, 'permissions' => $rights]);
    }
    foreach ([['GET', '/here', 200, 200], ['GET', '/room', 200, 409], ['GET', '/size', 409, 409], ['POST', '/start', 422, 422], ['PUT', '/size', 422, 422], ['DELETE', '', 422, 422]] as [$method, $path, $helps, $views]) {
        $is("nobody $method $path", 401, $ask(null, $method, $srv($server, $path)));
        $is("stranger $method $path", 404, $ask($stranger, $method, $srv($server, $path)));
        $is("helper $method $path", $helps, $ask($helper, $method, $srv($server, $path)));
        $is("viewer $method $path", $views, $ask($viewer, $method, $srv($server, $path)));
    }
    $is('a viewer starts nothing', 409, $ask($viewer, 'POST', $srv($server, '/start'), ['stop' => []]));
    foreach ([$helper, $viewer, $admin] as $user) {
        $is("$user->username does not change the size", 409, $ask($user, 'PUT', $srv($server, '/size'), ['size' => ['memory' => 300]]));
        $is("$user->username does not delete", 409, $ask($user, 'DELETE', $srv($server), ['name' => 'Creatx one']));
    }
    $is('here for the owner', [200, true, true, true], [$ask($owner, 'GET', $srv($server, '/here')), $json('own'), $json('resize'), $json('delete')]);
    $is('here for the helper', [200, false, false], [$ask($helper, 'GET', $srv($server, '/here')), $json('own'), $json('delete')]);

    // What the owner has fixed stays fixed, also for a helper and by the panel's own forms
    $var = "client/servers/$server->uuid/startup/variable";
    $is('a free value', 200, $ask($owner, 'PUT', $var, ['key' => 'MOTD', 'value' => 'New']));
    $is('a fixed value', [false, 'fixed'], [in_array($ask($owner, 'PUT', $var, ['key' => 'ADMIN_PASSWORD', 'value' => 'mine']), [200, 204], true), $server->fresh()->variables->firstWhere('env_variable', 'ADMIN_PASSWORD')->server_value]);
    $is('a port as a value', false, in_array($ask($helper, 'PUT', $var, ['key' => 'QUERY_PORT', 'value' => '25565']), [200, 204], true));
    $is('an image that is not open', [false, '~byteprint-game:1'], [in_array($ask($owner, 'PUT', "client/servers/$server->uuid/settings/docker-image", ['docker_image' => 'byteprint-game:1']), [200, 204], true), $server->fresh()->image]);

    // Another size
    $size = fn (array $more) => $ask($owner, 'PUT', $srv($server, '/size'), ['size' => $more]);
    $is('larger', [200, 300, 30, 300], [$size(['memory' => 300, 'cpu' => 30, 'disk' => 300]), $server->fresh()->memory, $server->fresh()->cpu, $server->fresh()->disk]);
    foreach (['more than the share' => ['memory' => 601], 'less than the game' => ['memory' => 64], 'no limit' => ['memory' => 0], 'no limit of the disk' => ['disk' => 0], 'more than the game' => ['disk' => 2001], 'databases' => ['databases' => 1], 'ports' => ['ports' => 2], 'below nothing' => ['ports' => -1], 'words' => ['memory' => '300']] as $what => $more) {
        $is("size: $what", [true, 300], [in_array($size($more), [409, 422], true), $server->fresh()->memory]);
    }
    $files = Daemon::server($server)->files();
    $files->putContent('/big.bin', random_bytes(4 * 1024 * 1024));
    foreach (range(1, 40) as $n) {
        $files->putContent("/big$n.bin", random_bytes(4 * 1024 * 1024));
    }
    $taken = fn (): int => (int) (json_decode(json_encode(Daemon::server($server)->details()), true)['utilization']['disk_bytes'] ?? 0);
    $is('the node has counted the files', true, $until(fn (): bool => $taken() > 150 * 1024 * 1024, 200));
    Cache::forget("resources:$server->uuid");
    $is('a disk smaller than the files', [409, 300, true], [$size(['disk' => 150]), $server->fresh()->disk, str_contains($says(), 'MB')]);
    $is('a disk that still holds them', [200, 250], [$size(['disk' => 250]), $server->fresh()->disk]);
    $bend = fn ($question) => str_contains($question->url(), $server->uuid) && $question->method() === 'GET' ? Http::response('', 504) : null;
    Cache::forget("resources:$server->uuid");
    $is('smaller while the node says nothing', [409, 250], [$size(['disk' => 200]), $server->fresh()->disk]);
    foreach ([500, 504, 429] as $code) {
        $bend = fn ($question) => str_ends_with($question->url(), '/sync') ? Http::response('', $code) : null;
        $wish = 300 + $code % 7;
        $is("saved, although the node answers $code", [200, $wish], [$size(['memory' => $wish]), $server->fresh()->memory]);
    }
    $bend = null;
    $server->forceFill(['memory' => 0])->save();
    $is('a server without a limit takes nothing', 0, Count::of($owner)->all['memory']);
    $is('and nobody but an administrator takes that back', [409, 0], [$size(['memory' => 300]), $server->fresh()->memory]);
    $server->forceFill(['memory' => 256, 'cpu' => 20, 'disk' => 250])->save();

    // Two sizes, and a size and a new server, at the same moment: 600 in all, 256 are taken
    $second = $newest();
    $is('a second one', [200, 'ready'], [$ask($owner, 'POST', $me(), $order($other, ['name' => 'Creatx two'])), $run($second = $newest())]);
    $two = $second->server()->first();
    $seen = $race([[$owner, 'PUT', $srv($server, '/size'), ['size' => ['memory' => 344]]], [$owner, 'PUT', $srv($two, '/size'), ['size' => ['memory' => 344]]]]);
    $is('two sizes at once', [[200, 409], 600], [collect($seen)->pluck(0)->sort()->values()->all(), Count::of($owner)->all['memory']]);
    $is('a third server', [409, 'short_memory'], [$ask($owner, 'POST', $me(), $order($other)), $json('word')]);

    // An owner that is over the share can still go down, not up
    Share::query()->whereKey($allId)->update(['amounts' => json_encode(['memory' => 300, 'cpu' => 100, 'disk' => 1000, 'servers' => 2, 'databases' => 0, 'backups' => 1, 'ports' => 1])]);
    $server->refresh();
    $is('over the share: smaller works', 200, $size(['memory' => $server->memory - 10]));
    $is('over the share: larger does not', 409, $size(['memory' => $server->memory]));
    Share::query()->whereKey($allId)->update(['amounts' => json_encode(['memory' => 600, 'cpu' => 100, 'disk' => 1000, 'servers' => 2, 'databases' => 0, 'backups' => 1, 'ports' => 1])]);

    // Delete
    $is('the wrong name', [409, true], [$ask($owner, 'DELETE', $srv($two), ['name' => 'Creatx one']), Server::query()->whereKey($two->id)->exists()]);
    $set(['delete' => false]);
    $is('deleting is off', 409, $ask($owner, 'DELETE', $srv($two), ['name' => 'Creatx two']));
    $set(['delete' => true]);
    $bend = fn ($question) => $question->method() === 'DELETE' ? Http::response('', 504) : null;
    $is('the node is silent', [true, true], [in_array($ask($owner, 'DELETE', $srv($two), ['name' => 'Creatx two']), [409, 422], true), Server::query()->whereKey($two->id)->exists()]);
    $bend = null;
    $is('deleted', [200, false, 1], [$ask($owner, 'DELETE', $srv($two), ['name' => 'Creatx two']), Server::query()->whereKey($two->id)->exists(), Count::of($owner)->all['servers']]);
    $is('and its line knows', 'gone', $second->fresh()?->status ?? 'gone');

    // A making that breaks off leaves nothing half behind
    $before = Allocation::query()->whereNotNull('server_id')->count();
    $empty = fn (Made $made): array => [$made->fresh()->status, Server::query()->where('name', $made->name)->count(), Allocation::query()->whereNotNull('server_id')->count() - $before, Count::of($owner)->all['servers']];
    $bend = fn ($question) => $question->method() === 'POST' && str_ends_with($question->url(), '/api/servers') ? Http::response('', 500) : null;
    $ask($owner, 'POST', $me(), $order($other, ['name' => 'Creatx broken']));
    $run($newest());
    $is('the node refuses to make it', ['failed', 0, 0, 1], $empty($newest()));
    $is('and the person hears it', true, Notification::sent($owner, Creator\Letter::class, fn (Creator\Letter $one): bool => $one->kind === 'failed')->isNotEmpty());
    $bend = null;
    $bad = $game('Bad', [], tap($eggOf('bad', "#!/bin/bash\n"), fn ($egg) => $egg->forceFill(['script_container' => 'byteprint-not-there-at-all:1'])->save()));
    $ask($owner, 'POST', $me(), $order($bad, ['name' => 'Creatx bad']));
    $run($newest());
    $is('an installation that fails', ['failed', 0, 0, 1, 'install'], [...$empty($newest()), $newest()->problem]);
    $slow = $game('Slow', [], $eggOf('slow', "#!/bin/bash\nsleep 400\n"));
    $ask($owner, 'POST', $me(), $order($slow, ['name' => 'Creatx slow']));
    Maker::step($newest()->id);
    $is('while it is installed', ['installing', 409], [$newest()->status, $ask($owner, 'DELETE', $srv($newest()->server), ['name' => 'Creatx slow'])]);
    $newest()->forceFill(['changed_at' => time() - 121 * 60])->save();
    Maker::step($newest()->id);
    $is('an installation without an end', ['failed', 0, 0, 1, 'install_long'], [...$empty($newest()), $newest()->problem]);
    // Cut off right after the panel had written it down: the node never heard of it
    $bend = fn ($question) => $question->method() === 'POST' && str_ends_with($question->url(), '/api/servers') ? Http::response('', 202) : null;
    $ask($owner, 'POST', $me(), $order($other, ['name' => 'Creatx cut']));
    Maker::step($newest()->id);
    $bend = null;
    $is('cut off', 'installing', $newest()->status);
    Maker::step($newest()->id);
    $is('cut off, then taken away', ['failed', 0, 0, 1], $empty($newest()));
    // The node is gone while the rest should be taken away: the share is free at once, the rest cannot start, and goes later
    $ask($owner, 'POST', $me(), $order($bad, ['name' => 'Creatx rest']));
    $rest = $newest();
    Maker::step($rest->id);
    $until(fn (): bool => $rest->refresh()->server()->first()?->status === 'install_failed', 60);
    $bend = fn ($question) => $question->method() === 'DELETE' ? Http::response('', 504) : null;
    Maker::step($rest->id);
    $is('the rest waits, the share is free', ['clearing', 1], [$rest->fresh()->status, Count::of($owner)->all['servers']]);
    $is('the rest does not start', false, in_array($ask($owner, 'POST', "client/servers/{$rest->refresh()->server()->first()->uuid}/power", ['signal' => 'start']), [200, 204], true));
    $bend = null;
    Maker::step($rest->id);
    $is('and goes', ['failed', 0, 0, 1], $empty($rest));
    // Tried three times, killed each time
    $ask($owner, 'POST', $me(), $order($other, ['name' => 'Creatx stuck']));
    $newest()->forceFill(['tries' => 3])->save();
    Maker::step($newest()->id);
    $is('killed three times', ['failed', 'stuck'], [$newest()->status, $newest()->problem]);
    $is('cleared away', [200, 'gone'], [$ask($owner, 'DELETE', $me('/wishes/'.$newest()->id)), $newest()->status]);
    $is('nobody clears for others', 404, $ask($stranger, 'DELETE', $me('/wishes/'.$one->id)));

    // The owner is asked
    $set(['approve' => true]);
    $is('asked', [200, 'waiting'], [$ask($owner, 'POST', $me(), $order($other, ['name' => 'Creatx asked'])), $json('wish.status')]);
    $wish = $newest();
    Maker::step($wish->id);
    $is('nothing is made of it', ['waiting', 2], [$wish->fresh()->status, Count::of($owner)->all['servers']]);
    $is('no third meanwhile', 409, $ask($owner, 'POST', $me(), $order($other)));
    $is('seen by the owner', [200, ['Creatx asked']], [$ask($admin, 'GET', $adm('/wishes')), array_column($json('waiting'), 'name')]);
    $is('refused', [200, 'refused', 'Not today', 1], [$ask($admin, 'POST', $adm("/wishes/$wish->id"), ['yes' => false, 'note' => 'Not today']), $wish->fresh()->status, $wish->fresh()->note, Count::of($owner)->all['servers']]);
    $is('decided twice', [409, 'refused'], [$ask($admin, 'POST', $adm("/wishes/$wish->id"), ['yes' => true, 'note' => '']), $wish->fresh()->status]);
    $ask($owner, 'POST', $me(), $order($other, ['name' => 'Creatx allowed']));
    $is('allowed', [200, 'ready'], [$ask($admin, 'POST', $adm('/wishes/'.$newest()->id), ['yes' => true, 'note' => '']), $run($newest())]);
    $allowed = $newest();
    $set(['approve' => false, 'open' => false]);
    $is('closed', [409, true], [$ask($owner, 'POST', $me(), $order($other)), str_contains($says(), 'moment')]);
    $set(['open' => true]);

    // Only what runs counts
    $set(['mode' => 'running']);
    Share::query()->whereKey($allId)->update(['amounts' => json_encode(['memory' => 600, 'cpu' => 100, 'disk' => 1000, 'servers' => 5, 'databases' => 0, 'backups' => 1, 'ports' => 1])]);
    $is('a third, although the memory is promised already', [200, 'ready'], [$ask($owner, 'POST', $me(), $order($other, ['name' => 'Creatx three', 'size' => ['memory' => 500] + $order($other)['size']])), $run($newest())]);
    $third = $newest()->server()->first();
    $is('a server larger than the whole share', 409, $ask($owner, 'POST', $me(), $order($other, $big(['memory' => 601]))));
    $is('the disk always counts', 409, $ask($owner, 'POST', $me(), $order($other, $big(['disk' => 900]))));

    // Ends of shares
    $gone = $person('gone');
    // The scheduler of the panel looks after ends too, six times an hour, and would send the letters before this test does.
    $alone = new UniqueLock(Cache::store());
    $is('no other look at the ends meanwhile', true, $until(fn (): bool => $alone->acquire(new Ends), 100));
    $theirs = $share('person', $gone, ['memory' => 600, 'servers' => 2, 'disk' => 1000, 'cpu' => 100], ['ends_at' => time() + 5 * 86400, 'after' => 'delete', 'delete_days' => 10]);
    $set(['mode' => 'strict']);
    $ask($gone, 'POST', $me(), $order($other, ['name' => 'Creatx old']));
    $run($newest());
    $old = $newest()->server()->first();
    $is('it runs first', true, $until(fn (): bool => Runs::state($old) === 'running', 40));
    $ends = function (int $at) use ($theirs, $gone): void {
        // As if it had been so all along: what was said stays said.
        DB::table('creator_told')->where('share_id', $theirs->id)->update(['ends_at' => $at]);
        $theirs->forceFill(['ends_at' => $at])->save();
        Ends::one($theirs->fresh(), $gone);
    };
    $toldOf = fn (): array => DB::table('creator_told')->where('share_id', $theirs->id)->orderBy('at')->orderBy('what')->pluck('what')->sort()->values()->all();
    $letters = fn (string $kind): int => Notification::sent($gone, Creator\Letter::class, fn (Creator\Letter $one): bool => $one->kind === $kind)->count();
    config(['mail.default' => 'smtp']);
    Ends::one($theirs, $gone);
    Ends::one($theirs, $gone);
    $is('a week before, once', [['week'], 1], [$toldOf(), $letters('ends')]);
    $ends(time() + 80_000);
    $is('a day before', [['day', 'week'], 2], [$toldOf(), $letters('ends')]);
    $allShare = Share::query()->findOrFail($allId);
    $allShare->forceFill(['amounts' => ['memory' => 100, 'servers' => 1]])->save();
    $ends(time() - 60);
    $is('over: said, stopped, not deleted', [1, true, true], [$letters('ended'), Server::query()->whereKey($old->id)->exists(), $until(fn (): bool => Runs::state($old) === 'offline', 30)]);
    $is('and it does not start', [false, true], [in_array($ask($gone, 'POST', "client/servers/$old->uuid/power", ['signal' => 'start']), [200, 204], true), str_contains((string) $last->getContent(), 'ended')]);
    $ends(time() - 12 * 86400);
    $is('ten days are over, but the warning goes first', [1, true], [$letters('deletes'), Server::query()->whereKey($old->id)->exists()]);
    Ends::one($theirs->fresh(), $gone);
    $is('and it is three days old', true, Server::query()->whereKey($old->id)->exists());
    DB::table('creator_told')->where('share_id', $theirs->id)->where('what', 'delete')->update(['at' => time() - 4 * 86400]);
    $allShare->forceFill(['amounts' => ['memory' => 1000, 'servers' => 1]])->save();
    Ends::one($theirs->fresh(), $gone);
    $is('it fits again: nothing is deleted', true, Server::query()->whereKey($old->id)->exists());
    $allShare->forceFill(['amounts' => ['memory' => 100, 'servers' => 1]])->save();
    Ends::one($theirs->fresh(), $gone);
    $is('now it goes', [false, 1], [Server::query()->whereKey($old->id)->exists(), $letters('deleted')]);
    // Where nothing can be sent nothing is deleted
    config(['mail.default' => 'log']);
    DB::table('creator_told')->where('share_id', $theirs->id)->delete();
    $allShare->forceFill(['amounts' => ['memory' => 600, 'servers' => 5, 'disk' => 3000, 'cpu' => 500]])->save();
    $theirs->forceFill(['ends_at' => time() + 86400 * 5])->save();
    $ask($gone, 'POST', $me(), $order($other, ['name' => 'Creatx quiet']));
    $run($newest());
    $quiet = $newest()->server()->first();
    $allShare->forceFill(['amounts' => ['memory' => 100, 'servers' => 1]])->save();
    $theirs->forceFill(['ends_at' => time() - 30 * 86400])->save();
    foreach (range(1, 3) as $n) {
        Ends::one($theirs->fresh(), $gone);
        DB::table('creator_told')->where('share_id', $theirs->id)->update(['at' => time() - 9 * 86400]);
    }
    $is('without mail nothing is deleted', true, Server::query()->whereKey($quiet->id)->exists());
    $alone->release(new Ends);
    $allShare->forceFill(['amounts' => ['memory' => 4000, 'servers' => 9, 'disk' => 4000, 'cpu' => 500]])->save();

    // A server becomes a game, with its files
    $files->putContent('/world.txt', 'our world');
    foreach (range(1, 40) as $n) {
        $files->deleteFiles('/', ["big$n.bin"]);
    }
    $server->variables()->get();
    $is('the wrong server', 404, $ask($admin, 'POST', $adm('/copy'), ['server' => 'nothere1', 'files' => false]));
    $is('copied', 200, $ask($admin, 'POST', $adm('/copy'), ['server' => $server->uuidShort, 'files' => true]));
    $copied = Game::query()->findOrFail($json('game.id'));
    $server->refresh();
    $is('hidden, with size, values, ports, schedule', [false, $server->memory, 'hard', [['QUERY_PORT', 1]], ['Morning'], false], [$copied->shown, $copied->rule('start')['memory'], $copied->rule('values')['MODE'] ?? null, array_map(fn (array $one): array => [$one['env'], $one['offset']], $copied->rule('ports')), array_column($copied->rule('schedules'), 'name'), isset($copied->rule('values')['ADMIN_PASSWORD'])]);
    (new PackFiles($copied->id, $server->id))->handle();
    $is('files taken', 'ready', $copied->fresh()->files['state']);
    $copied->forceFill(['shown' => true, 'rules' => ['range' => $range, 'nodes' => [$node->id]] + $copied->rules])->save();
    $copied->refresh();
    $form = $order($copied, ['name' => 'Creatx copy', 'size' => ['memory' => $server->memory, 'cpu' => $server->cpu, 'disk' => $server->disk, 'databases' => 0, 'backups' => 0, 'ports' => 0]]);
    $is('made from it', [200, 'ready'], [$ask($owner, 'POST', $me(), $form), $run($newest())]);
    $copy = $newest()->server()->first();
    $is('with the files, and running', ['our world', true], [Daemon::server($copy)->files()->getContent('/world.txt'), $until(fn (): bool => Runs::state($copy) === 'running', 40)]);
    $path = storage_path('app/creator');
    $kept = count(glob("$path/*") ?: []);
    $is('the files go with the game', [200, $kept - 1], [$ask($admin, 'DELETE', $adm("/games/$copied->id")), count(glob("$path/*") ?: [])]);

    // Somebody deletes the server elsewhere: the share learns it
    app(Pterodactyl\Contracts\Servers\DeletesServers::class)->delete($copy->fresh());
    $is('deleted by the panel', 'gone', Made::query()->where('server_uuid', $copy->uuid)->value('status') ?? 'gone');

    // In the words of the person
    $owner->forceFill(['language' => 'ar'])->save();
    $ask($owner, 'PUT', $srv($server, '/size'), ['size' => ['memory' => 5000]]);
    $is('refused in Arabic', 1, preg_match('/\p{Arabic}/u', $says()));
    $owner->forceFill(['language' => 'en'])->save();
    $is('no trouble in the log of the panel', 0, ActivityLog::query()->where('event', 'like', '%creator%')->where('properties', 'like', '%:name%')->count());
} finally {
    $bend = null;
    isset($alone) && $alone->release(new Ends);
    $clean();
}
echo "$asked asked, $wrong wrong\n";
exit($wrong ? 1 : 0);
