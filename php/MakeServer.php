<?php

declare(strict_types=1);

namespace Creator;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** One step on the way of a server: making it, or what follows its installation. */
final class MakeServer implements ShouldQueue
{
    use Queueable;

    // The wish counts its tries itself.
    public int $tries = 1;

    public int $timeout = 80;

    public function __construct(public int $made)
    {
        $this->afterCommit();
    }

    public function handle(): void
    {
        gc_collect_cycles();
        Options::fresh();
        try {
            Lock::with("made-$this->made", 0, fn () => Maker::step($this->made));
        } catch (Refused $no) {
            // Somebody else is at it.
            $no->word === 'busy' || throw $no;
        }
    }
}
