<?php

declare(strict_types=1);

namespace Creator;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Looks whether the servers are off by now, and starts the other one. */
final class GoOn implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public int $move) {}

    public function handle(): void
    {
        gc_collect_cycles();
        Options::fresh();
        try {
            Lock::with("move-$this->move", 0, function (): void {
                $move = Move::query()->find($this->move);
                if ($move !== null && $move->step()) {
                    self::dispatch($this->move)->delay(3);
                }
            });
        } catch (Refused $no) {
            $no->word === 'busy' || throw $no;
        }
    }
}
