<?php

declare(strict_types=1);

namespace Creator;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Servers\VariableValidatorService;

/**
 * Reads what somebody typed, against what the owner has opened. Whatever a form sends beyond that is refused by name, not left out in silence:
 * a page of ours never sends it.
 */
final readonly class Wish
{
    private const array KNOWN = ['game', 'name', 'press', 'version', 'size', 'fields', 'image', 'template', 'address'];

    /** @param array<string, mixed> $spec */
    private function __construct(public Game $game, public string $name, public string $press, public array $spec) {}

    /** @param array<string, mixed> $asked */
    public static function read(User $user, Shares $shares, array $asked): self
    {
        array_diff(array_keys($asked), self::KNOWN) === [] || throw new Refused('changed');
        $asked = Validator::make($asked, [
            'game' => ['required', 'integer'],
            'version' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:60', 'regex:/[^\s]/u', 'not_regex:/[\x00-\x1f\x7f]/u'],
            'press' => ['required', 'string', 'regex:/^[a-f0-9]{32}$/D'],
            'size' => ['required', 'array:memory,cpu,disk,databases,backups,ports'],
            'size.*' => ['required', 'integer', 'min:0', 'max:100000000'],
            'fields' => ['sometimes', 'array', 'max:100'],
            'fields.*' => ['nullable', 'string', 'max:2000'],
            'image' => ['sometimes', 'nullable', 'string', 'max:191'],
            'template' => ['sometimes', 'nullable', 'integer'],
            'address' => ['sometimes', 'nullable', 'array:domain,name'],
            'address.domain' => ['required_with:address', 'integer'],
            'address.name' => ['required_with:address', 'string', 'max:63'],
        ])->validate();
        $game = self::game($shares, (int) $asked['game']);
        $game->version === (int) $asked['version'] || throw new Refused('newer');
        $size = self::size($game, $asked['size']);

        $fields = (array) ($asked['fields'] ?? []);
        $open = array_column($game->fields(), 'env');
        array_diff(array_keys($fields), $open) === [] || throw new Refused('changed');
        $environment = array_map(fn (?string $one): string => (string) $one, $fields) + $game->environment();
        self::valid($game, $environment);

        $image = $asked['image'] ?? $game->images()[0] ?? throw new Refused('egg');
        in_array($image, $game->images(), true) || throw new Refused('changed');
        $template = isset($asked['template']) ? Near::template($user, $game, (int) $asked['template']) : null;
        $address = isset($asked['address']) ? Near::address($game, (int) $asked['address']['domain'], (string) $asked['address']['name']) : null;

        return new self($game, trim((string) preg_replace('/\s+/u', ' ', (string) $asked['name'])), (string) $asked['press'],
            ['size' => $size, 'environment' => $environment, 'image' => $image, 'template' => $template, 'address' => $address, 'asked' => array_map(fn (?string $one): string => (string) $one, $fields)]);
    }

    public static function game(Shares $shares, int $id): Game
    {
        $game = Game::query()->with('egg.variables', 'egg.tags')->where('shown', true)->find($id);
        // One that belongs to another share is not there for this person.
        if ($game?->egg === null || ($shares->share !== null && $shares->share->games !== [] && ! in_array($game->id, $shares->share->games, true))) {
            throw new Refused('game_gone');
        }

        return $game;
    }

    /** @param array<string, mixed> $asked @return array<string, int> */
    public static function size(Game $game, array $asked): array
    {
        $size = [];
        foreach (Game::SIZES as $what) {
            $size[$what] = (int) ($asked[$what] ?? 0);
            if ($size[$what] < max(1, (int) $game->rule('least')[$what]) || $size[$what] > (int) $game->rule('most')[$what]) {
                throw new Refused("size_$what", ['least' => Words::much($what, (int) $game->rule('least')[$what]), 'most' => Words::much($what, (int) $game->rule('most')[$what])]);
            }
        }
        foreach (Game::EXTRAS as $what) {
            $size[$what] = (int) ($asked[$what] ?? 0);
            $size[$what] <= 100 || throw new Refused('changed');
        }

        return $size;
    }

    /** The egg has its own rules for its variables. @param array<string, string> $environment */
    public static function valid(Game $game, array $environment): void
    {
        foreach (array_filter(array_column($game->rule('ports'), 'env')) as $env) {
            // The port is known only when a place is found.
            $environment[$env] = '25565';
        }
        try {
            app(VariableValidatorService::class)->validate($game->egg, $environment, User::USER_LEVEL_ADMIN);
        } catch (ValidationException $problem) {
            throw new Refused('field', ['what' => implode(' ', array_slice($problem->validator->errors()->all(), 0, 3))]);
        }
    }
}
