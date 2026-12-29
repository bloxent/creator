<?php

declare(strict_types=1);

namespace Creator;

use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Throwable;

/** Says what happened: to the person (Zrzur or e-mail), and to the rooms the administrator chose. */
final class Tell
{
    public static function ready(Made $made, Server $server): void
    {
        self::person($made->user, 'ready', ['server' => $server->name], "/server/$server->uuidShort");
    }

    public static function failed(Made $made): void
    {
        self::person($made->user, 'failed', ['server' => $made->name, 'why' => ['why', (string) $made->problem]]);
    }

    public static function refused(Made $made, string $note): void
    {
        self::person($made->user, 'refused', ['server' => $made->name, 'why' => $note === '' ? '-' : $note]);
    }

    public static function wish(Made $made, User $by): void
    {
        Zrzur::event('wish', null, ['user' => $by->username, 'server' => $made->name, 'game' => $made->game], Words::page('/panel/creator?tab=wishes'));
    }

    public static function righted(Server $server, Refused $no): void
    {
        self::person($server->user, 'righted', ['server' => $server->name, 'why' => ['no', $no]], "/server/$server->uuidShort");
        Zrzur::event('righted', $server, ['server' => $server->name, 'why' => $no->say('en')], Words::page('/panel/creator'));
    }

    public static function ends(User $user, Share $share): bool
    {
        return self::person($user, 'ends', ['day' => ['day', (int) $share->ends_at]]);
    }

    public static function ended(User $user): bool
    {
        return self::person($user, 'ended', []);
    }

    /** @param list<string> $names */
    public static function deletes(User $user, array $names, int $at): bool
    {
        return self::person($user, 'deletes', ['servers' => implode(', ', $names), 'day' => ['day', $at]], must: true);
    }

    public static function deleted(User $user, string $name): void
    {
        self::person($user, 'deleted', ['server' => $name]);
    }

    /**
     * @param  array<string, string|array{0: string, 1: mixed}>  $facts  a pair is said in the language of the person
     * @param  bool  $must  now, and with an answer whether it went out
     */
    private static function person(?User $user, string $kind, array $facts, string $path = '/account/new-server', bool $must = false): bool
    {
        if ($user === null) {
            return false;
        }
        try {
            $words = array_map(fn (string|array $fact): string => is_string($fact) ? $fact : match ($fact[0]) {
                'day' => Words::day((int) $fact[1], $user->language),
                'why' => Words::why((string) $fact[1], $user->language),
                'no' => $fact[1]->say(Words::known($user->language)),
            }, $facts);
            if (Zrzur::person($user, $kind, $words, Words::page($path))) {
                return true;
            }
            $letter = new Letter($kind, Words::known($user->language), $words, Words::page($path));
            $must ? \Illuminate\Support\Facades\Notification::sendNow($user, $letter) : $user->notify($letter);

            return ! $must || ! in_array(config('mail.default'), ['log', 'array', null], true);
        } catch (Throwable $trouble) {
            report($trouble);

            return false;
        }
    }
}
