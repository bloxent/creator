<?php

return [
    'user' => [
        'creator' => [
            'wish' => 'Asked for the server :name (:game)',
            'make' => 'Made the server :name (:game)',
            'delete' => 'Deleted the own server :name',
        ],
    ],
    'server' => [
        'creator' => [
            'made' => 'Made with Creator: :game',
            'resize' => 'Changed the size: :what',
            'held' => 'A start was held: :why',
            'righted' => 'It ran without room and was stopped: :why',
        ],
    ],
    'admin' => [
        'creator' => [
            'approve' => 'Allowed the server :name of :user',
            'refuse' => 'Refused the server :name of :user',
            'game' => 'Saved the game :name in Creator',
            'game_gone' => 'Removed the game :name from Creator',
            'copy' => 'Made the game :name from the server :server',
            'share' => 'Saved a share in Creator (:kind)',
            'share_gone' => 'Removed a share from Creator (:kind)',
            'options' => 'Changed the settings of Creator',
            'ended' => 'Deleted the server :name of :user, their share has ended',
        ],
    ],
];
