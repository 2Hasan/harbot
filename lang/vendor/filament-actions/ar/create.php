<?php

// Filament's create action in Arabic says "إضافة", which §12 reserves for plugins. Creating a record is "إنشاء".
return [

    'single' => [

        'label' => 'إنشاء :label',

        'modal' => [

            'heading' => 'إنشاء :label',

            'actions' => [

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

    ],

];
