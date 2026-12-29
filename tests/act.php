<?php

// One request at an exact moment, so that several of them meet: act.php <moment> <person> <method> <path> <json>
declare(strict_types=1);

use Pterodactyl\Models\User;

require __DIR__.'/start.php';
[, $at, $name, $method, $path, $body] = $argv;
getenv('CREATORX_QUEUE') || config(['queue.default' => 'nothing', 'queue.connections.nothing' => ['driver' => 'null']]);
$user = User::query()->where('username', $name)->firstOrFail();
time_sleep_until((float) $at);
$code = $ask($user, $method, $path, json_decode($body, true));
echo "\n", json_encode([$code, $says()]), "\n";
