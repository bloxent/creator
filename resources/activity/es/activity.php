<?php

return [
    'user' => [
        'creator' => [
            'wish' => 'Pidió el servidor :name (:game)',
            'make' => 'Creó el servidor :name (:game)',
            'delete' => 'Borró su servidor :name',
        ],
    ],
    'server' => [
        'creator' => [
            'made' => 'Creado con Creator: :game',
            'resize' => 'Tamaño cambiado: :what',
            'held' => 'Se frenó un inicio: :why',
            'righted' => 'Corrió sin sitio y se detuvo: :why',
        ],
    ],
    'admin' => [
        'creator' => [
            'approve' => 'Permitió el servidor :name de :user',
            'refuse' => 'Rechazó el servidor :name de :user',
            'game' => 'Guardó el juego :name en Creator',
            'game_gone' => 'Quitó el juego :name de Creator',
            'copy' => 'Hizo el juego :name del servidor :server',
            'share' => 'Guardó una parte en Creator (:kind)',
            'share_gone' => 'Quitó una parte de Creator (:kind)',
            'options' => 'Cambió los ajustes de Creator',
            'ended' => 'Se borró el servidor :name de :user, su parte terminó',
        ],
    ],
];
