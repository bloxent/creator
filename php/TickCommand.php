<?php

declare(strict_types=1);

namespace Creator;

use Illuminate\Support\Facades\Cache;
use Throwable;

/** What the scheduler of the panel calls. */
final class TickCommand
{
    /** Asked before anything starts. */
    public static function waits(): bool
    {
        try {
            return Clock::waits() || ((int) now()->format('i') === 37 && Cache::add('creator:tidied', 1, 86_000));
        } catch (Throwable) {
            // The tables are not there yet, or not any more.
            return false;
        }
    }

    public static function run(): void
    {
        Clock::minute();
        (int) now()->format('i') === 37 && Clock::tidy();
    }
}
