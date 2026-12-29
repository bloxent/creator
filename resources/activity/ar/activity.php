<?php

return [
    'user' => [
        'creator' => [
            'wish' => 'طلب الخادم :name (:game)',
            'make' => 'أنشأ الخادم :name (:game)',
            'delete' => 'حذف خادمه :name',
        ],
    ],
    'server' => [
        'creator' => [
            'made' => 'أُنشئ عبر Creator: :game',
            'resize' => 'غيّر الحجم: :what',
            'held' => 'مُنع التشغيل: :why',
            'righted' => 'عمل دون مكان فأُوقف: :why',
        ],
    ],
    'admin' => [
        'creator' => [
            'approve' => 'سمح بالخادم :name للمستخدم :user',
            'refuse' => 'رفض الخادم :name للمستخدم :user',
            'game' => 'حفظ اللعبة :name في Creator',
            'game_gone' => 'أزال اللعبة :name من Creator',
            'copy' => 'صنع اللعبة :name من الخادم :server',
            'share' => 'حفظ حصة في Creator (:kind)',
            'share_gone' => 'أزال حصة من Creator (:kind)',
            'options' => 'غيّر إعدادات Creator',
            'ended' => 'حُذف الخادم :name للمستخدم :user لانتهاء حصته',
        ],
    ],
];
