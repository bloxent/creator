<?php

declare(strict_types=1);

use Creator\Count;
use Creator\Game;
use Creator\Options;
use Creator\Place;
use Creator\Refused;
use Creator\Shares;
use Creator\Words;

require __DIR__.'/setup.php';
try {
    // The most specific share counts, and the page can say why.
    $one = $person('one', 100);
    $fresh = $person('fresh', 2);
    $is('nobody has anything', [null, 0], [Shares::of($one)->share, Shares::of($one)->limits['memory']]);
    $all = $share('all', null, ['memory' => 1000, 'servers' => 1]);
    $new = $share('new', null, ['memory' => 500], ['days' => 7]);
    $mine = $share('person', $one, ['memory' => 9000]);
    $is('a person before everybody', $mine->id, Shares::of($one)->share->id);
    $is('why', [['person', 'counts'], ['all', 'behind']], array_map(fn (array $two): array => [$two['kind'], $two['state']], Shares::of($one)->why));
    $is('a missing amount has no limit', [9000, null], [Shares::of($one)->limits['memory'], Shares::of($one)->limits['disk']]);
    $is('new before everybody', $new->id, Shares::of($fresh)->share->id);
    $is('until the account is not new', $fresh->created_at->getTimestamp() + 7 * 86400, Shares::of($fresh)->until($fresh));
    $fresh->forceFill(['created_at' => now()->subDays(8)])->save();
    $is('and then not', $all->id, Shares::of($fresh->fresh())->share->id);
    $mine->forceFill(['ends_at' => time() - 10, 'after' => 'keep'])->save();
    $got = Shares::of($one);
    $is('over: the next one counts', [$all->id, $mine->id, 1000, 9000, false], [$got->share->id, $got->ended->id, $got->limits['memory'], $got->runs['memory'], $got->strictEnd()]);
    $is('over: said so', ['over', 'counts'], array_column($got->why, 'state'));
    $mine->forceFill(['after' => 'stop'])->save();
    $got = Shares::of($one);
    $is('over and stopped', [1000, true], [$got->runs['memory'], $got->strictEnd()]);
    $is('no role without Staff', [[null, null], false], [Shares::role($one), Shares::staff()]);

    // What is missing
    $some = Count::of($fresh);
    $limits = ['memory' => 1000, 'cpu' => 100, 'disk' => 1000, 'servers' => 1, 'databases' => 0, 'backups' => null, 'ports' => 1];
    $size = fn (array $more = []): array => $more + ['memory' => 1000, 'cpu' => 100, 'disk' => 1000, 'databases' => 0, 'backups' => 50, 'ports' => 1];
    $is('fits exactly', [], $some->missing($limits, $size()));
    $is('a bit too much', ['memory' => 1, 'databases' => 2], $some->missing($limits, $size(['memory' => 1001, 'databases' => 2])));

    // Ports
    $is('ranges', [[1, 5], [9, 9]], Place::ranges('1-5, 9'));
    $is('no ranges', [], Place::ranges(''));
    $ports = $game('Ports', ['ports' => [['name' => 'Query', 'env' => 'QUERY_PORT', 'offset' => 1], ['name' => 'Rcon', 'env' => null, 'offset' => null], ...array_map(fn (int $n): array => ['name' => "More $n", 'env' => null, 'offset' => null], range(1, 12))]]);
    $place = Place::find($ports, ['memory' => 128, 'cpu' => 10, 'disk' => 100]);
    $first = Pterodactyl\Models\Allocation::query()->find($place->port);
    $is('fourteen ports, no limit of ten', [14, (string) ($first->port + 1)], [count($place->more), $place->values['QUERY_PORT']]);
    $is('all of them different', 15, count(array_unique([$place->port, ...$place->more])));
    $none = $game('Far', ['ports' => [['name' => 'Query', 'env' => null, 'offset' => 200]]]);
    $word = function (callable $do): ?string {
        try {
            $do();

            return null;
        } catch (Refused $no) {
            return $no->word;
        }
    };
    $is('a port that is not there', 'no_port', $word(fn () => Place::find($none, ['memory' => 128, 'cpu' => 10, 'disk' => 100])));
    $is('no room', 'no_room', $word(fn () => Place::find($ports, ['memory' => 99_999_999, 'cpu' => 10, 'disk' => 100])));
    $node->forceFill(['maintenance_mode' => true])->save();
    $is('in maintenance', 'no_node', $word(fn () => Place::find($ports, ['memory' => 128, 'cpu' => 10, 'disk' => 100])));
    $node->forceFill(['maintenance_mode' => false])->save();

    // Words
    $is('amounts', ['1.5 GB', '512 MB', '150%'], [Words::much('memory', 1536), Words::much('disk', 512), Words::much('cpu', 150)]);
    foreach (['en', 'ar', 'de', 'fr', 'es', 'ru', 'zh-Hans'] as $language) {
        $said = (new Refused('short_memory', ['missing' => '1 GB']))->say($language);
        $is("said in $language", [true, false], [str_contains($said, '1 GB'), str_contains($said, 'short_memory')]);
    }
    $is('kinds of fields', ['switch', 'truth', 'choice', 'number', 'text'], array_map(fn (string $rule): string => Game::kind($rule)['kind'], ['required|in:0,1', 'in:true,false', 'required|in:a,b', 'integer|min:1', 'nullable|string']));
} finally {
    $clean();
}
echo "$asked asked, $wrong wrong\n";
exit($wrong ? 1 : 0);
