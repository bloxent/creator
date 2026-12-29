<?php

return [
    'user' => [
        'creator' => [
            'wish' => 'Запрошен сервер :name (:game)',
            'make' => 'Создан сервер :name (:game)',
            'delete' => 'Удалён свой сервер :name',
        ],
    ],
    'server' => [
        'creator' => [
            'made' => 'Создан через Creator: :game',
            'resize' => 'Размер изменён: :what',
            'held' => 'Запуск удержан: :why',
            'righted' => 'Работал без места и остановлен: :why',
        ],
    ],
    'admin' => [
        'creator' => [
            'approve' => 'Разрешён сервер :name пользователя :user',
            'refuse' => 'Отклонён сервер :name пользователя :user',
            'game' => 'Сохранена игра :name в Creator',
            'game_gone' => 'Убрана игра :name из Creator',
            'copy' => 'Из сервера :server сделана игра :name',
            'share' => 'Сохранена доля в Creator (:kind)',
            'share_gone' => 'Убрана доля из Creator (:kind)',
            'options' => 'Изменены настройки Creator',
            'ended' => 'Удалён сервер :name пользователя :user, доля закончилась',
        ],
    ],
];
