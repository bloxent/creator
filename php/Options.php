<?php

declare(strict_types=1);

namespace Creator;

use Illuminate\Support\Facades\DB;

/** What the owner has settled. One row, read anew after a moment: the worker of the queue lives longer than a setting. */
final class Options
{
    public const string STRICT = 'strict';

    public const string RUNNING = 'running';

    public const array START = [
        // Whether servers can be made at the moment.
        'open' => true,
        // strict: every server counts always. running: memory and processor count only while a server runs.
        'mode' => self::STRICT,
        // Also servers a person has from elsewhere.
        'count_all' => false,
        // An administrator looks at each wish.
        'approve' => false,
        // How much of the memory of a machine may be promised, in percent of what the machine allows. More than 100 only makes sense with "running".
        'promise' => 100,
        // May people change the size later, and delete?
        'resize' => true,
        'delete' => true,
        // Minutes an installation may take before it counts as broken off.
        'install' => 120,
        // Sentence of the owner above the page.
        'text' => '',
        // Groups of games, in their order: [{id, name}].
        'groups' => [],
        // Set after a change of the way of counting: whatever runs at that moment is taken over, and nothing is stopped for it.
        'adopt' => false,
    ];

    /** @var array<string, mixed>|null */
    private static ?array $read = null;

    private static float $at = 0;

    /** @return array<string, mixed> */
    public static function all(): array
    {
        if (self::$read === null || microtime(true) - self::$at > 2) {
            self::$read = array_intersect_key(self::row(), self::START) + self::START;
            self::$at = microtime(true);
        }

        return self::$read;
    }

    /** As it is at this moment, for everything that takes from a share. @return array<string, mixed> */
    public static function fresh(): array
    {
        self::$read = null;

        return self::all();
    }

    public static function get(string $key): mixed
    {
        return self::all()[$key];
    }

    public static function running(): bool
    {
        return self::get('mode') === self::RUNNING;
    }

    /** @param array<string, mixed> $new */
    public static function save(array $new): void
    {
        DB::transaction(function () use ($new): void {
            $now = json_decode((string) DB::table('creator_options')->where('id', 1)->lockForUpdate()->value('value'), true) ?: [];
            DB::table('creator_options')->where('id', 1)->update(['value' => json_encode(array_intersect_key($new, self::START) + $now, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
        });
        self::$read = null;
    }

    /** @return array<string, mixed> */
    private static function row(): array
    {
        return json_decode((string) DB::table('creator_options')->where('id', 1)->value('value'), true) ?: [];
    }
}
