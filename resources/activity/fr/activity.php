<?php

return [
    'user' => [
        'creator' => [
            'wish' => 'A demandé le serveur :name (:game)',
            'make' => 'A créé le serveur :name (:game)',
            'delete' => 'A supprimé son serveur :name',
        ],
    ],
    'server' => [
        'creator' => [
            'made' => 'Créé avec Creator : :game',
            'resize' => 'Taille modifiée : :what',
            'held' => 'Un démarrage a été retenu : :why',
            'righted' => 'A tourné sans place et a été arrêté : :why',
        ],
    ],
    'admin' => [
        'creator' => [
            'approve' => 'A autorisé le serveur :name de :user',
            'refuse' => 'A refusé le serveur :name de :user',
            'game' => 'A enregistré le jeu :name dans Creator',
            'game_gone' => 'A retiré le jeu :name de Creator',
            'copy' => 'A fait le jeu :name du serveur :server',
            'share' => 'A enregistré une part dans Creator (:kind)',
            'share_gone' => 'A retiré une part de Creator (:kind)',
            'options' => 'A modifié les réglages de Creator',
            'ended' => 'Serveur :name de :user supprimé, sa part a pris fin',
        ],
    ],
];
