<?php

declare(strict_types=1);

namespace Creator;

use Pterodactyl\Contracts\Servers\UpdatesServerDockerImage;
use Pterodactyl\Models\Server;

/** The same for the image. */
final readonly class HoldsImage implements UpdatesServerDockerImage
{
    public function __construct(private UpdatesServerDockerImage $inner) {}

    public function update(Server $server, string $image): Server
    {
        $game = Opened::game($server);
        if ($game !== null && ! in_array($image, $game->images(), true)) {
            throw new Refused('fixed_image');
        }

        return $this->inner->update($server, $image);
    }
}
