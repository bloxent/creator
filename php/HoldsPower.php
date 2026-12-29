<?php

declare(strict_types=1);

namespace Creator;

use Pterodactyl\Contracts\Servers\SendsServerPower;
use Pterodactyl\Models\Server;

/** The button and the API get the reason in words at once. What holds the start itself is the door, where the node asks. */
final readonly class HoldsPower implements SendsServerPower
{
    public function __construct(private SendsServerPower $inner) {}

    public function send(Server $server, string $signal): void
    {
        if (in_array($signal, ['start', 'restart'], true) && ($no = rescue(fn (): ?Refused => $this->no($server))) !== null) {
            Runs::note($server, $no);
            throw $no;
        }
        $this->inner->send($server, $signal);
    }

    private function no(Server $server): ?Refused
    {
        if (Made::query()->where(['server_id' => $server->id, 'status' => Made::CLEARING])->exists()) {
            return new Refused('clearing');
        }
        if (! Runs::watched() || $server->status !== null || ! Count::covers($server)) {
            return null;
        }

        return Runs::ask($server);
    }
}
