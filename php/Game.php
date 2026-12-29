<?php

declare(strict_types=1);

namespace Creator;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\EggVariable;

/**
 * Something people can choose: an egg with everything the owner has settled for it.
 *
 * @property int $id
 * @property int $egg_id
 * @property string $name
 * @property string $text
 * @property string|null $group
 * @property int $position
 * @property bool $shown
 * @property string|null $picture
 * @property string|null $scene
 * @property array<string, mixed> $rules
 * @property array{path: string, bytes: int, state: string, at: int, problem?: string, from?: string}|null $files
 * @property int $version
 * @property int $created_at
 * @property-read Egg|null $egg
 */
final class Game extends Model
{
    public const array SIZES = ['memory', 'cpu', 'disk'];

    public const array EXTRAS = ['databases', 'backups', 'ports'];

    public const array RULES = [
        'least' => ['memory' => 1024, 'cpu' => 50, 'disk' => 2048],
        'most' => ['memory' => 8192, 'cpu' => 400, 'disk' => 20480],
        'start' => ['memory' => 2048, 'cpu' => 100, 'disk' => 5120, 'databases' => 0, 'backups' => 1, 'ports' => 0],
        'swap' => 0,
        // Values the owner has fixed. Whatever is neither here nor free has the value of the egg.
        'values' => [],
        // Variables people fill in themselves.
        'free' => [],
        // The images people may choose from, the first is the usual one. Empty: the first of the egg.
        'images' => [],
        // A start command of its own, from a copied server. Null: the one of the egg.
        'startup' => null,
        // More ports the game needs: [{name, env, offset}]. An offset of 1 is the port right after the first one.
        'ports' => [],
        // First ports people may get, "25565-25600, 27015". Empty: any free one.
        'range' => '',
        'nodes' => [],
        'schedules' => [],
        'templates' => true,
    ];

    protected $table = 'creator_games';

    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['egg_id' => 'integer', 'position' => 'integer', 'shown' => 'boolean', 'rules' => 'array', 'files' => 'array', 'version' => 'integer', 'created_at' => 'integer'];
    }

    /** @return BelongsTo<Egg, $this> */
    public function egg(): BelongsTo
    {
        return $this->belongsTo(Egg::class);
    }

    public function rule(string $key): mixed
    {
        return $this->rules[$key] ?? self::RULES[$key];
    }

    /** @return list<string> */
    public function images(): array
    {
        return $this->rule('images') ?: array_slice(array_values((array) $this->egg?->docker_images), 0, 1);
    }

    public function hasFiles(): bool
    {
        return ($this->files['state'] ?? '') === 'ready';
    }

    /**
     * What the server gets before anybody has filled in anything.
     *
     * @return array<string, string>
     */
    public function environment(): array
    {
        $own = $this->rule('values');

        return $this->egg === null ? [] : $this->egg->variables->mapWithKeys(fn (EggVariable $one): array => [$one->env_variable => (string) ($own[$one->env_variable] ?? $one->default_value)])->all();
    }

    /** The variables people fill in, with what a form needs to know. @return list<array<string, mixed>> */
    public function fields(): array
    {
        $values = $this->environment();
        $taken = array_filter(array_column($this->rule('ports'), 'env'));

        return $this->egg === null ? [] : array_values($this->egg->variables->filter(fn (EggVariable $one): bool => in_array($one->env_variable, $this->rule('free'), true) && ! in_array($one->env_variable, $taken, true))
            ->map(fn (EggVariable $one): array => ['env' => $one->env_variable, 'name' => (string) $one->name, 'help' => mb_substr((string) $one->description, 0, 300), 'value' => $values[$one->env_variable], ...self::kind((string) $one->rules)])->all());
    }

    /** @return array{kind: string, options?: list<string>, needed: bool} */
    public static function kind(string $rules): array
    {
        $all = explode('|', $rules);
        $needed = in_array('required', $all, true);
        foreach ($all as $rule) {
            if (str_starts_with($rule, 'in:')) {
                $options = array_map(fn (string $one): string => trim($one, '"'), explode(',', substr($rule, 3)));

                return ['kind' => array_diff($options, ['0', '1']) === [] ? 'switch' : (array_diff($options, ['true', 'false']) === [] ? 'truth' : 'choice'), 'options' => $options, 'needed' => $needed];
            }
        }

        return ['kind' => in_array('boolean', $all, true) ? 'switch' : (array_intersect($all, ['numeric', 'integer', 'int']) !== [] ? 'number' : 'text'), 'needed' => $needed];
    }

    /** The largest size for somebody: what the game allows and what the share can hold at all. @param array<string, int|null> $limits @return array<string, int> */
    public function most(array $limits): array
    {
        $most = $this->rule('most');
        foreach (self::SIZES as $what) {
            $most[$what] = min((int) $most[$what], $limits[$what] ?? PHP_INT_MAX);
        }

        return $most;
    }
}
