<?php

declare(strict_types=1);

use Creator\Game;
use Creator\Made;
use Creator\Maker;
use Creator\Options;
use Creator\Share;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\User;

require __DIR__.'/start.php';
if (($argv[1] ?? '') === 'clean') {
    $clean();
    exit("Cleaned.\n");
}
$clean();
$stash = [];
foreach (['creator_options', 'creator_shares', 'creator_games'] as $table) {
    $stash[$table] = DB::table($table)->get()->map(fn (object $row): array => (array) $row)->all();
}
file_put_contents(STASH, json_encode($stash));
DB::table('creator_shares')->delete();
DB::table('creator_games')->delete();
DB::table('creator_options')->where('id', 1)->update(['value' => '{}']);
Options::fresh();

$admin = User::query()->where('root_admin', true)->orderBy('id')->firstOrFail();
$person = fn (string $name, int $days = 100): User => User::query()->forceCreate(['uuid' => (string) Str::uuid(), 'username' => "creatx-$name", 'email' => "creatx-$name@example.test", 'name_first' => 'Creatx', 'name_last' => $name, 'password' => Str::random(60), 'language' => 'en', 'root_admin' => false, 'created_at' => now()->subDays($days)]);
$node = Node::query()->findOrFail(Allocation::query()->value('node_id'));
$base = 47000 + crc32((string) config('app.url')) % 1000;
foreach (range(0, 29) as $step) {
    Allocation::query()->forceCreate(['node_id' => $node->id, 'ip' => '127.0.0.9', 'ip_alias' => 'creatx', 'port' => $base + $step]);
}
$range = "$base-".($base + 29);
$eggOf = function (string $name, string $install) {
    $egg = Egg::query()->where('name', 'Test game')->firstOrFail()->replicate();
    $egg->forceFill(['uuid' => (string) Str::uuid(), 'name' => "Creatx $name", 'docker_images' => ['One' => '~byteprint-game:1', 'Two' => 'byteprint-game:1'], 'script_install' => $install])->save();
    foreach ([['MODE', 'easy', 'required|string|in:easy,hard'], ['MOTD', 'Hello', 'nullable|string|max:20'], ['ADMIN_PASSWORD', '', 'nullable|string|max:40'], ['QUERY_PORT', '0', 'required|integer']] as [$env, $value, $rules]) {
        EggVariable::query()->forceCreate(['egg_id' => $egg->id, 'name' => $env, 'description' => '', 'env_variable' => $env, 'default_value' => $value, 'user_viewable' => true, 'user_editable' => true, 'rules' => $rules]);
    }

    return $egg->load('variables');
};
$egg = $eggOf('game', "#!/bin/bash\necho installed > /mnt/server/installed.txt\n");
$rules = ['least' => ['memory' => 128, 'cpu' => 10, 'disk' => 100], 'most' => ['memory' => 2048, 'cpu' => 200, 'disk' => 2000], 'start' => ['memory' => 256, 'cpu' => 20, 'disk' => 200, 'databases' => 0, 'backups' => 0, 'ports' => 0], 'range' => $range, 'nodes' => [$node->id]] + Game::RULES;
$game = fn (string $name, array $more = [], ?Egg $of = null, bool $shown = true): Game => Game::query()->create(['egg_id' => ($of ?? $egg)->id, 'name' => $name, 'text' => '', 'shown' => $shown, 'rules' => $more + $rules, 'created_at' => time(), 'position' => (int) Game::query()->max('position') + 1])->refresh();
$share = fn (string $kind, ?User $of, array $amounts, array $more = []): Share => Share::query()->create($more + ['kind' => $kind, 'of' => $of?->id ?? 0, 'amounts' => $amounts, 'games' => [], 'created_at' => time()])->refresh();
$set = function (array $new): void {
    Options::save($new);
    Options::fresh();
};
$press = fn (): string => bin2hex(random_bytes(16));
$order = fn (Game $game, array $more = []): array => $more + ['game' => $game->id, 'version' => $game->version, 'name' => 'Creatx one', 'press' => bin2hex(random_bytes(16)), 'size' => ['memory' => 256, 'cpu' => 20, 'disk' => 200, 'databases' => 0, 'backups' => 0, 'ports' => 0]];
