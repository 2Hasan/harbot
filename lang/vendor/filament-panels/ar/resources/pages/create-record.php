<?php

// Filament's create page in Arabic says "إضافة", which §12 reserves for plugins. Creating a record is "إنشاء".
return [

    'title' => 'إنشاء :label',

    'breadcrumb' => 'إنشاء',

    'form' => [

        'actions' => [

            'cancel' => [
                'label' => 'إلغاء',
            ],

            'create' => [
                'label' => 'إنشاء',
            ],

            'create_another' => [
                'label' => 'إنشاء وبدء إنشاء آخر',
            ],

        ],

    ],

    'notifications' => [

        'created' => [
            'title' => 'تم الإنشاء',
        ],

    ],

];
