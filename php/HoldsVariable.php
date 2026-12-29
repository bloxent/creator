<?php

declare(strict_types=1);

namespace Creator;

use Pterodactyl\Contracts\Servers\UpdatesServerVariable;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Models\Server;

/** The panel's own start page lets people change what the egg allows. On a server from here only what the owner of the game has opened. */
final readonly class HoldsVariable implements UpdatesServerVariable
{
    public function __construct(private UpdatesServerVariable $inner) {}

    public function update(Server $server, int $variableId, string $value): void
    {
        $game = Opened::game($server);
        if ($game !== null && ! in_array((string) EggVariable::query()->whereKey($variableId)->value('env_variable'), array_column($game->fields(), 'env'), true)) {
            throw new Refused('fixed');
        }
        $this->inner->update($server, $variableId, $value);
    }
}
