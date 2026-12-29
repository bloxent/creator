<?php

declare(strict_types=1);

namespace Creator;

use Cron\CronExpression;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Models\Schedule;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Task;

/** The list of games as the owner writes it. */
final class Games
{
    /** A game with every rule filled in, for the form. @return array<string, mixed> */
    public static function shown(Game $game): array
    {
        return $game->only(['id', 'egg_id', 'name', 'text', 'group', 'position', 'shown', 'picture', 'scene', 'version']) + [
            'rules' => array_merge(Game::RULES, $game->rules, ['values' => (object) $game->rule('values')]), 'picture_url' => PictureController::url($game->picture), 'egg' => $game->egg?->name,
            'files' => $game->files === null ? null : array_diff_key($game->files, ['path' => 1]), 'servers' => Made::query()->where('game_id', $game->id)->whereNotNull('server_id')->count(),
            'guess' => self::hints($game),
        ];
    }

    /** What the drawing of the landscape is guessed from. @return list<string> */
    public static function hints(Game $game): array
    {
        $egg = $game->egg;

        return $egg === null ? [$game->name] : [$game->name, (string) $egg->name, implode(' ', $egg->tagSlugs()), implode(' ', array_values((array) $egg->docker_images))];
    }

    /** Everything a form needs to know of an egg. @return array<string, mixed> */
    public static function egg(Egg $egg): array
    {
        return ['id' => $egg->id, 'name' => $egg->name, 'startup' => (string) $egg->startup, 'images' => array_values((array) $egg->docker_images), 'labels' => array_keys((array) $egg->docker_images),
            'variables' => $egg->variables->map(fn (EggVariable $one): array => ['env' => $one->env_variable, 'name' => (string) $one->name, 'help' => mb_substr((string) $one->description, 0, 300), 'value' => (string) $one->default_value, 'editable' => (bool) $one->user_editable, ...Game::kind((string) $one->rules)])->values()->all()];
    }

    /** @return array<string, mixed> columns of a game */
    public static function read(Request $request, ?Game $game): array
    {
        $size = ['required', 'array:memory,cpu,disk'];
        $much = ['memory' => 'between:16,4194304', 'cpu' => 'between:1,100000', 'disk' => 'between:16,1073741824'];
        $sizes = [];
        foreach (['least', 'most', 'start'] as $which) {
            foreach ($much as $what => $between) {
                $sizes["rules.$which.$what"] = ['required', 'integer:strict', $between];
            }
        }
        $new = $request->validate([
            'egg_id' => ['required', 'integer:strict', 'exists:eggs,id'], 'name' => ['required', 'string', 'max:60', 'regex:/\S/u'], 'text' => ['present', 'nullable', 'string', 'max:300'], 'group' => ['present', 'nullable', 'string', 'max:20'],
            'shown' => ['required', 'boolean:strict'], 'picture' => ['present', 'nullable', 'string', 'regex:/^[a-f0-9]{40}$/D', 'exists:creator_pictures,id'], 'scene' => ['present', 'nullable', 'string', 'regex:/^[a-z0-9-]{1,20}$/D'], 'version' => ['nullable', 'integer:strict'],
            'rules' => ['required', 'array:'.implode(',', array_keys(Game::RULES))], 'rules.least' => $size, 'rules.most' => $size, 'rules.start' => ['required', 'array:memory,cpu,disk,databases,backups,ports'], ...$sizes,
            'rules.start.databases' => ['required', 'integer:strict', 'between:0,100'], 'rules.start.backups' => ['required', 'integer:strict', 'between:0,100'], 'rules.start.ports' => ['required', 'integer:strict', 'between:0,100'],
            'rules.swap' => ['required', 'integer:strict', 'between:-1,4194304'], 'rules.values' => ['present', 'array', 'max:500'], 'rules.values.*' => ['nullable', 'string', 'max:5000'],
            'rules.free' => ['present', 'array', 'list', 'max:100'], 'rules.free.*' => ['string', 'max:191', 'distinct'], 'rules.images' => ['present', 'array', 'list', 'max:50'], 'rules.images.*' => ['string', 'max:191', 'distinct', 'regex:~^[^\s]+$~D'],
            'rules.startup' => ['present', 'nullable', 'string', 'max:5000'],
            // No number is written here as a limit of the game: as many as the panel's own list of ports can hold for one server.
            'rules.ports' => ['present', 'array', 'list', 'max:1000'], 'rules.ports.*' => ['array:name,env,offset'], 'rules.ports.*.name' => ['required', 'string', 'max:40'], 'rules.ports.*.env' => ['present', 'nullable', 'string', 'max:191'],
            'rules.ports.*.offset' => ['present', 'nullable', 'integer:strict', 'between:-10000,10000', 'not_in:0'], 'rules.range' => ['present', 'nullable', 'string', 'max:300', 'regex:/^\s*(\d{1,5}(\s*-\s*\d{1,5})?(\s*,\s*\d{1,5}(\s*-\s*\d{1,5})?)*)?\s*$/D'],
            'rules.nodes' => ['present', 'array', 'list', 'max:500'], 'rules.nodes.*' => ['integer:strict', 'exists:nodes,id', 'distinct'], 'rules.templates' => ['required', 'boolean:strict'],
            'rules.schedules' => ['present', 'array', 'list', 'max:20'], 'rules.schedules.*' => ['array:name,cron,online,tasks'], 'rules.schedules.*.name' => ['required', 'string', 'max:100', 'distinct'], 'rules.schedules.*.online' => ['required', 'boolean:strict'],
            'rules.schedules.*.cron' => ['required', 'array', 'list', 'size:5'], 'rules.schedules.*.cron.*' => ['required', 'string', 'max:60', 'regex:/^[0-9A-Za-z*,\/?#-]+$/D'], 'rules.schedules.*.tasks' => ['required', 'array', 'list', 'min:1', 'max:'.max(1, (int) config('pterodactyl.client_features.schedules.per_schedule_task_limit', 10))],
            'rules.schedules.*.tasks.*' => ['array:action,payload,offset'], 'rules.schedules.*.tasks.*.action' => ['required', Rule::in(['command', 'power', 'backup'])], 'rules.schedules.*.tasks.*.payload' => ['present', 'nullable', 'string', 'max:1000'], 'rules.schedules.*.tasks.*.offset' => ['required', 'integer:strict', 'between:0,900'],
        ]);
        $rules = $new['rules'];
        foreach (Game::SIZES as $what) {
            $rules['least'][$what] <= $rules['start'][$what] && $rules['start'][$what] <= $rules['most'][$what] || throw new Refused('sizes');
        }
        $egg = Egg::query()->with('variables')->findOrFail($new['egg_id']);
        $known = $egg->variables->pluck('env_variable')->all();
        // A variable the egg has lost since then goes quietly; one that was never there does no harm either way.
        $rules['values'] = (object) array_map(fn (?string $one): string => (string) $one, array_intersect_key($rules['values'], array_flip($known)));
        $rules['free'] = array_values(array_intersect($rules['free'], $known));
        $rules['images'] = array_values($rules['images']);
        $rules['startup'] = trim((string) $rules['startup']) === '' || $rules['startup'] === $egg->startup ? null : $rules['startup'];
        $rules['range'] = trim((string) $rules['range']);
        foreach (Place::ranges($rules['range']) as [$low, $high]) {
            $low >= 1 && $high <= 65_535 && $low <= $high || throw new Refused('range');
        }
        foreach ($rules['ports'] as $port) {
            $port['env'] === null || in_array($port['env'], $known, true) || throw new Refused('port_env', ['env' => $port['env']]);
        }
        foreach ($rules['schedules'] as $at => $one) {
            CronExpression::isValidExpression(implode(' ', $one['cron'])) || throw new Refused('cron', ['name' => $one['name']]);
            foreach ($one['tasks'] as $task => $what) {
                $payload = trim((string) $what['payload']);
                $what['action'] === 'power' && ! in_array($payload, ['start', 'stop', 'restart', 'kill'], true) && throw new Refused('cron', ['name' => $one['name']]);
                $what['action'] === 'command' && $payload === '' && throw new Refused('cron', ['name' => $one['name']]);
                $rules['schedules'][$at]['tasks'][$task]['payload'] = $payload;
            }
        }
        $groups = array_column(Options::get('groups'), 'id');

        return ['egg_id' => $egg->id, 'name' => trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $new['name'])), 'text' => trim((string) $new['text']), 'group' => in_array($new['group'], $groups, true) ? $new['group'] : null, 'shown' => $new['shown'], 'picture' => $new['picture'],
            'scene' => $new['scene'], 'rules' => $rules];
    }

    /** A server as it stands becomes a game. It is not shown to anybody until the owner has looked at it. */
    public static function copy(Server $server, bool $files): Game
    {
        $server->loadMissing(['egg.variables', 'schedules.tasks', 'allocations', 'allocation']);
        $server->egg === null && throw new Refused('egg');
        $server->status === null && $server->transfer === null || throw new Refused('server_busy');
        $values = $free = [];
        $other = $server->allocations->where('id', '!=', $server->allocation_id)->sortBy('port')->values();
        $by = [];
        foreach ($server->variables()->get() as $one) {
            $value = (string) ($one->server_value ?? $one->default_value);
            $port = ctype_digit($value) ? $other->first(fn (object $two): bool => (int) $two->port === (int) $value && ! isset($by[$two->id])) : null;
            if ($port !== null) {
                $by[$port->id] = $one->env_variable;

                continue;
            }
            if (self::secret($one->env_variable) && $value !== '' && $value !== (string) $one->default_value) {
                // What only the owner of that server knows is not for everybody who makes a new one. They fill in their own.
                $free[] = $one->env_variable;

                continue;
            }
            $value === (string) $one->default_value || $values[$one->env_variable] = $value;
        }
        $first = (int) $server->allocation?->port;
        $ports = $other->map(fn (object $one): array => ['name' => $by[$one->id] ?? 'Port '.($other->search($one) + 2), 'env' => $by[$one->id] ?? null,
            // Close by most likely means that the game wants it there.
            'offset' => abs((int) $one->port - $first) <= 10 ? (int) $one->port - $first : null])->all();
        $size = ['memory' => max(0, (int) $server->memory) ?: 2048, 'cpu' => max(0, (int) $server->cpu) ?: 100, 'disk' => max(0, (int) $server->disk) ?: 5120];
        $rules = array_merge(Game::RULES, [
            'least' => $size, 'most' => $size, 'start' => $size + ['databases' => (int) $server->database_limit, 'backups' => (int) $server->backup_limit, 'ports' => 0], 'swap' => max(-1, (int) $server->swap),
            'values' => (object) $values, 'free' => $free, 'images' => [(string) $server->image], 'startup' => $server->startup === $server->egg->startup ? null : $server->startup, 'ports' => $ports,
            'schedules' => $server->schedules->filter(fn (Schedule $one): bool => $one->tasks->isNotEmpty())->take(20)->map(fn (Schedule $one): array => ['name' => (string) $one->name, 'online' => (bool) $one->only_when_online, 'cron' => array_map(strval(...), [$one->cron_minute, $one->cron_hour, $one->cron_day_of_month, $one->cron_month, $one->cron_day_of_week]),
                'tasks' => $one->tasks->sortBy('sequence_id')->filter(fn (Task $two): bool => in_array($two->action, ['command', 'power', 'backup'], true))->map(fn (Task $two): array => ['action' => $two->action, 'payload' => (string) $two->payload, 'offset' => (int) $two->time_offset])->values()->all()])->filter(fn (array $one): bool => $one['tasks'] !== [])->unique('name')->values()->all(),
        ]);
        $now = now()->getTimestamp();
        $game = Game::query()->create(['egg_id' => $server->egg_id, 'name' => mb_substr((string) $server->name, 0, 60), 'text' => '', 'position' => (int) Game::query()->max('position') + 1, 'shown' => false, 'rules' => $rules, 'created_at' => $now,
            'files' => $files ? ['state' => 'packing', 'path' => '', 'bytes' => 0, 'at' => $now] : null]);
        $files && PackFiles::dispatch($game->id, $server->id);

        return $game->refresh();
    }

    /** @param list<array{id: string|null, name: string}> $groups @param list<array{id: int, group: string|null}> $order */
    public static function sort(array $groups, array $order): void
    {
        DB::transaction(function () use ($groups, $order): void {
            Options::save(['groups' => $groups]);
            $known = array_column($groups, 'id');
            foreach ($order as $place => $one) {
                Game::query()->whereKey($one['id'])->update(['position' => $place, 'group' => in_array($one['group'], $known, true) ? $one['group'] : null]);
            }
            Game::query()->whereNotNull('group')->whereNotIn('group', $known)->update(['group' => null]);
        });
    }

    private static function secret(string $name): bool
    {
        return preg_match('/PASS|TOKEN|SECRET|API_?KEY|LICEN[CS]E|GSLT|_KEY$|^KEY$/i', $name) === 1;
    }
}
