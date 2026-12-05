<?php

/*
|--------------------------------------------------------------------------
| Plugin packages and installs (§4).
|--------------------------------------------------------------------------
|
| Shown to the owner in the panel and in the artisan commands.
|
*/

return [

    'errors' => [
        'not_zip' => 'الملف ليس أرشيف ZIP صالحاً.',
        'too_many_entries' => 'يحتوي الأرشيف على أكثر من :max ملفاً.',
        'too_large' => 'حجم الملفات بعد فك الضغط يتجاوز :max ميغابايت.',
        'compression_ratio' => 'أحد الملفات مضغوط بنسبة غير معقولة، وهذا يُشتبه في أنه ملف مضغوط مخادع.',
        'unsafe_path' => 'اسم ملف غير آمن داخل الأرشيف: :name',
        'symlink' => 'الأرشيف يحتوي على رابط رمزي، وهو غير مسموح: :name',
        'forbidden_extension' => 'امتداد ملف غير مسموح: :name. المسموح فقط: php و json و md.',
        'no_manifest' => 'الأرشيف لا يحتوي على plugin.json في جذره أو داخل مجلد واحد.',
        'manifest_invalid' => 'ملف plugin.json غير صالح: :reason',
        'already_installed' => 'هذه الإضافة مثبتة بالفعل بالإصدار :version. للتحديث ارفع إصداراً أعلى.',
        'not_newer' => 'الإصدار :new ليس أعلى من المثبت :old. التحديث يقبل الإصدار الأعلى فقط.',
        'not_installed' => 'هذه الإضافة غير مثبتة، فلا يمكن تحديثها.',
        'command_taken' => 'الأمر /:command موجود بالفعل في إضافة أخرى.',
        'verification_failed' => 'فشل التحقق من الإضافة في عملية منفصلة: :reason',
        'unprefixed_table' => 'أنشأت الإضافة جدولاً لا يبدأ بـ plugin_:slug_، وهذا غير مسموح: :table',
        'migration_failed' => 'فشل تشغيل ترحيلات الإضافة، وتم التراجع عنها: :reason',
        'rollback_failed' => 'تعذّر التراجع عن ترحيلات الإضافة، لأن ملف الترحيل :name غير موجود.',
        'broken' => 'الإضافة معطّلة: :reason',
    ],

    'panel' => [
        'navigation' => 'الإضافات',
        'singular' => 'إضافة',
        'upload' => 'رفع إضافة',
        'package' => 'ملف الإضافة (ZIP)',
        'name' => 'الاسم',
        'version' => 'الإصدار',
        'status' => 'الحالة',
        'reason' => 'السبب',
        'uninstall' => 'إزالة',
        'uninstall_help' => 'ستُزال الإضافة من كل البوتات. تُحفظ جداولها وبياناتها ما لم تختر حذفها.',
        'drop_data' => 'حذف الجداول والإعدادات أيضاً',
        'empty' => 'لا توجد إضافات مثبتة بعد',
    ],

    'notifications' => [
        'installed' => 'تم تثبيت الإضافة :name بالإصدار :version.',
        'updated' => 'تم تحديث الإضافة :name إلى الإصدار :version.',
        'uninstalled' => 'تمت إزالة الإضافة :name.',
        'uninstalled_with_data' => 'تمت إزالة الإضافة :name، مع بياناتها وجداولها.',
    ],

];
