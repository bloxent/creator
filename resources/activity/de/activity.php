<?php

return [
    'user' => [
        'creator' => [
            'wish' => 'Hat den Server :name (:game) angefragt',
            'make' => 'Hat den Server :name (:game) erstellt',
            'delete' => 'Hat den eigenen Server :name gelöscht',
        ],
    ],
    'server' => [
        'creator' => [
            'made' => 'Mit Creator erstellt: :game',
            'resize' => 'Größe geändert: :what',
            'held' => 'Ein Start wurde aufgehalten: :why',
            'righted' => 'Lief ohne Platz und wurde gestoppt: :why',
        ],
    ],
    'admin' => [
        'creator' => [
            'approve' => 'Hat den Server :name von :user erlaubt',
            'refuse' => 'Hat den Server :name von :user abgelehnt',
            'game' => 'Hat das Spiel :name in Creator gespeichert',
            'game_gone' => 'Hat das Spiel :name aus Creator entfernt',
            'copy' => 'Hat aus dem Server :server das Spiel :name gemacht',
            'share' => 'Hat einen Anteil in Creator gespeichert (:kind)',
            'share_gone' => 'Hat einen Anteil aus Creator entfernt (:kind)',
            'options' => 'Hat die Einstellungen von Creator geändert',
            'ended' => 'Server :name von :user gelöscht, der Anteil ist zu Ende',
        ],
    ],
];
