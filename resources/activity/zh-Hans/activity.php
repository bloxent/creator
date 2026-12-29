<?php

return [
    'user' => [
        'creator' => [
            'wish' => '申请了服务器 :name（:game）',
            'make' => '创建了服务器 :name（:game）',
            'delete' => '删除了自己的服务器 :name',
        ],
    ],
    'server' => [
        'creator' => [
            'made' => '由 Creator 创建：:game',
            'resize' => '调整了大小：:what',
            'held' => '启动被阻止：:why',
            'righted' => '在没有空位时运行，已停止：:why',
        ],
    ],
    'admin' => [
        'creator' => [
            'approve' => '批准了 :user 的服务器 :name',
            'refuse' => '拒绝了 :user 的服务器 :name',
            'game' => '在 Creator 中保存了游戏 :name',
            'game_gone' => '从 Creator 中移除了游戏 :name',
            'copy' => '由服务器 :server 制作了游戏 :name',
            'share' => '在 Creator 中保存了份额（:kind）',
            'share_gone' => '从 Creator 中移除了份额（:kind）',
            'options' => '更改了 Creator 的设置',
            'ended' => '由于份额结束，删除了 :user 的服务器 :name',
        ],
    ],
];
