<?php

// Beside our Staff, Splitter, Templates and Subdomains, for real: their own pages are used, the node and the panel's worker answer. They have to be
// installed on that panel: tests/run.sh <panel> near. No address is made: that needs an account at a DNS provider.
declare(strict_types=1);

use Creator\Count;
use Creator\Made;
use Creator\Near;
use Creator\Runs;
use Creator\Shares;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;

require __DIR__.'/setup.php';
foreach (['staff', 'splitter', 'templates', 'subdomains'] as $id) {
    Near::there($id) || exit("$id is not installed here.\n");
}
$newest = fn (): Made => Made::query()->latest('id')->firstOrFail();
$ready = fn (Made $made): bool => $until(fn (): bool => $made->refresh()->status === Made::READY, 150);
$away = function (): void {
    DB::table('staff_roles')->where('name', 'like', 'Creatx %')->delete();
    DB::table('subdomains_domains')->where('name', 'like', 'creatx%')->delete();
    DB::table('tplx_templates')->where('name', 'like', 'Creatx %')->delete();
};
try {
    $away();
    $owner = $person('near');
    $helper = $person('role');
    $own = $game('Near', ['templates' => true, 'most' => ['memory' => 2048, 'cpu' => 200, 'disk' => 4000]]);
    $set(['mode' => 'running', 'promise' => 500]);
    $big = ['memory' => 1400, 'cpu' => 200, 'disk' => 4000, 'servers' => 4, 'databases' => 0, 'backups' => 0, 'ports' => 2];
    $share('all', null, $big);

    // Staff: a share for a role
    $role = DB::table('staff_roles')->insertGetId(['name' => 'Creatx helpers', 'color' => 'blue', 'rights' => '[]', 'limits' => '[]']);
    $of = $share('all', null, ['memory' => 1800] + $big, ['kind' => 'role', 'of' => $role]);
    $is('without the role', ['all', 1400], [Shares::of($helper)->share?->kind, Shares::of($helper)->limits['memory']]);
    DB::table('staff_members')->insert(['user_id' => $helper->id, 'role_id' => $role]);
    $is('the role counts before everybody', ['role', $of->id, 1800], [Shares::of($helper)->share?->kind, Shares::of($helper)->share?->id, Shares::of($helper)->limits['memory']]);
    $is('the page says which', [200, 1800], [$ask($admin, 'GET', $adm("/people/$helper->id")), $json('share.limits.memory')]);
    DB::table('staff_members')->where('user_id', $helper->id)->update(['until' => time() - 5]);
    $is('a role that ran out', 'all', Shares::of($helper)->share?->kind);

    // Splitter: a server cut into parts is still one share
    $is('a server', 200, intdiv($ask($owner, 'POST', $me(), $order($own, ['size' => ['memory' => 1200, 'cpu' => 100, 'disk' => 3000, 'databases' => 0, 'backups' => 0, 'ports' => 2]])), 100) * 100);
    $is('is made', true, $ready($made = $newest()));
    $main = $made->server()->first();
    $before = Count::of($owner)->all;
    $cut = $ask($owner, 'POST', "client/servers/$main->uuid/extensions/splitter/parts", ['key' => (string) Str::uuid(), 'name' => 'Creatx part', 'egg' => $egg->id, 'agreed' => true, 'environment' => ['MODE' => 'easy'],
        'shares' => ['memory' => 512, 'cpu' => 40, 'disk' => 1100, 'databases' => 0, 'backups' => 0, 'ports' => 1]]);
    $is('Splitter cuts it', [201, ''], [$cut, $cut === 201 ? '' : (string) $last->getContent()]);
    $part = Server::query()->where('owner_id', $owner->id)->whereKeyNot($main->id)->first();
    $after = Count::of($owner)->all;
    $is('the part counts, together it stays the same', [[688, 512], true, $before['memory'], $before['cpu'], $before['disk']], [[$main->fresh()->memory, $part?->memory], $part !== null && Count::covers($part), $after['memory'], $after['cpu'], $after['disk']]);
    $is('two servers now', 2, $after['servers']);
    $is('no other size here', 409, $ask($owner, 'PUT', $srv($main->fresh(), '/size'), ['size' => ['memory' => 600]]));
    $is('a part gets no size here either', 409, $ask($owner, 'PUT', $srv($part, '/size'), ['size' => ['memory' => 600]]));
    $is('the part is installed', true, $until(fn (): bool => $part->refresh()->status === null && in_array(Runs::state($part), ['running', 'offline'], true), 90));
    sleep(5);
    foreach ([$main, $part] as $one) {
        Runs::state($one) === 'offline' || Daemon::server($one->fresh())->power('kill');
    }
    $is('both are off', true, $until(fn (): bool => Runs::state($main) === 'offline' && Runs::state($part) === 'offline'));
    DB::table('creator_shares')->where('kind', 'all')->update(['amounts' => json_encode(['memory' => 1000] + $big)]);
    Daemon::server($main->fresh())->power('start');
    $is('the main server runs', true, $until(fn (): bool => Runs::state($main) === 'running'));
    try {
        Daemon::server($part->fresh())->power('start');
    } catch (Throwable) {
    }
    sleep(5);
    $is('a part is held like every server', ['offline', true, false], [Runs::state($part), Runs::has($main->id), Runs::has($part->id)]);
    Daemon::server($main->fresh())->power('kill');
    $until(fn (): bool => Runs::state($main) === 'offline');
    $code = $ask($owner, 'DELETE', $srv($main->fresh()), ['name' => $main->name]);
    $until(fn (): bool => Server::query()->where('owner_id', $owner->id)->doesntExist(), 60);
    $is('deleting takes the parts along, nothing stays uncounted', [true, 0, 0], [$code < 300, Server::query()->where('owner_id', $owner->id)->count(), Count::of($owner)->all['memory']]);

    // Templates: a finished template for the new server
    DB::table('creator_shares')->where('kind', 'all')->update(['amounts' => json_encode($big)]);
    $ask($owner, 'POST', $me(), $order($own, ['name' => 'Creatx source']));
    $ready($newest());
    $source = $newest()->server()->first();
    Daemon::server($source)->files()->putContent('/our-world.txt', 'built by us');
    $tpl = fn (string $path): string => "client/servers/$source->uuid/extensions/templates$path";
    $is('Templates looks at it', 2, intdiv($ask($owner, 'POST', $tpl('/look')), 100));
    $look = $json('id') ?? $json('job.id');
    $until(fn (): bool => DB::table('tplx_jobs')->where('id', $look)->value('status') === 'waiting', 60);
    $code = $ask($owner, 'POST', $tpl('/make'), ['look' => $look, 'press' => bin2hex(random_bytes(16)), 'name' => 'Creatx world', 'kinds' => (object) [], 'paths' => ['/our-world.txt' => true, 'our-world.txt' => true], 'start' => false, 'tasks' => [], 'modes' => (object) [], 'released' => (object) []]);
    $is('and makes a template', [202, ''], [$code, $code === 202 ? '' : (string) $last->getContent()]);
    $id = (int) DB::table('tplx_templates')->where('name', 'Creatx world')->value('id');
    $is('that is ready', true, $until(fn (): bool => DB::table('tplx_versions')->where(['template_id' => $id, 'status' => 'ready'])->exists(), 60));
    $is('it is offered', [200, [$id]], [$ask($owner, 'GET', $me("/games/$own->id")), array_column($json('templates') ?? [], 'id')]);
    $is('not to somebody else', [200, []], [$ask($helper, 'GET', $me("/games/$own->id")), $json('templates')]);
    $is('nor by a changed form', 409, $ask($helper, 'POST', $me(), $order($own, ['template' => $id])));
    $ask($owner, 'POST', $me(), $order($own, ['name' => 'Creatx from template', 'template' => $id]));
    $is('a server from it', true, $ready($newest()));
    $new = $newest()->server()->first();
    $is('has its files', true, $until(fn (): bool => rescue(fn (): string => Daemon::server($new)->files()->getContent('/our-world.txt'), '', false) === 'built by us', 60));
    $is('and starts', true, $until(fn (): bool => Runs::state($new) === 'running', 60));

    // Subdomains: only domains that are open are offered
    $row = fn (string $name, array $rule): int => \Subdomains\Domain::query()->create(['name' => $name, 'provider' => array_key_first(\Subdomains\Providers\Provider::ALL), 'keys' => [], 'zone' => ['id' => 'x', 'name' => $name, 'least' => 60], 'rules' => $rule])->id;
    $open = $row('creatx-open.test', ['open' => true]);
    $shut = $row('creatx-shut.test', ['open' => false]);
    $row('creatx-other.test', ['open' => true, 'eggs' => [999_999]]);
    $is('open domains only', [200, [$open]], [$ask($owner, 'GET', $me("/games/$own->id")), array_column($json('domains') ?? [], 'id')]);
    $count = Made::query()->count();
    foreach (['a closed domain' => ['domain' => $shut, 'name' => 'mine'], 'a name that is none' => ['domain' => $open, 'name' => 'a b;c'], 'too short' => ['domain' => $open, 'name' => 'a']] as $what => $address) {
        $is($what, true, in_array($ask($owner, 'POST', $me(), $order($own, ['address' => $address])), [409, 422], true));
    }
    $is('nothing was made of it', $count, Made::query()->count());
} finally {
    $clean();
    $away();
}
echo "$asked asked, $wrong wrong\n";
exit($wrong ? 1 : 0);
