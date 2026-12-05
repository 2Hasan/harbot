<?php

/*
|--------------------------------------------------------------------------
| Operations: flood control, maintenance, and alerts (§6).
|--------------------------------------------------------------------------
*/

return [

    'flood' => [
        'notice' => 'أرسلت رسائل كثيرة في وقت قصير. سأتجاهل رسائلك لبضع دقائق، ثم تعود المحادثة كالمعتاد.',
    ],

    'maintenance' => [
        'default' => 'البوت في صيانة الآن. سنعود قريبًا، شكرًا لصبرك.',
    ],

    'alerts' => [
        'types' => [
            'plugin_failure' => 'فشل إضافة',
            'webhook' => 'الـ webhook',
            'failed_job' => 'مهمة فاشلة',
            'queue_backlog' => 'تأخر الطابور',
            'backup' => 'النسخ الاحتياطي',
            'plugin_lifecycle' => 'تغيّر إضافة',
            'broadcast' => 'البث',
            'health' => 'صحة النظام',
        ],
        'test' => 'هذا تنبيه تجريبي من Harbot. إذا وصلك، فقناة التنبيهات تعمل.',
        'plugin_failure' => 'فشلت الإضافة «:plugin» :count مرة منذ آخر تنبيه بشأنها.',
        'plugin_installed' => 'تم تثبيت الإضافة «:plugin» بالإصدار :version.',
        'plugin_updated' => 'تم تحديث الإضافة «:plugin» إلى الإصدار :version.',
        'plugin_removed' => 'تمت إزالة الإضافة «:plugin».',
        'webhook_error' => 'أبلغ تيليجرام عن خطأ في الـ webhook للبوت :bot (:count مرة): :error',
        'webhook_pending' => 'عدد التحديثات المنتظرة للبوت :bot ارتفع إلى :count.',
        'failed_job' => 'فشلت مهمة «:job» في طابور «:queue» (:count مرة).',
        'queue_backlog' => 'انتظار طويل في طابور «:queue» بلغ :seconds ثانية.',
        'backup_failed' => 'فشل النسخ الاحتياطي. التفاصيل في سجل الخادم.',
        'link' => 'التفاصيل: :url',
    ],

    'panel' => [
        'alerts_nav' => 'التنبيهات',
        'alerts_title' => 'التنبيهات',
        'summary' => 'القناة: :bot · معرّفك: :owner',
        'not_set' => 'غير محدد',
        'edit' => 'تعديل الإعدادات',
        'send_test' => 'إرسال تنبيه تجريبي',
        'saved' => 'حُفظت إعدادات التنبيهات.',
        'test_sent' => 'وصل التنبيه التجريبي.',
        'test_failed' => 'تعذّر إرسال التنبيه التجريبي. التفاصيل في سجل الخادم.',
        'alerts_bot' => 'بوت التنبيهات',
        'alerts_bot_help' => 'بوت نشط يرسل التنبيهات إليك.',
        'backups_nav' => 'النسخ الاحتياطي',
        'backups_title' => 'النسخ الاحتياطي',
        'backups_help' => 'نسخة يومية لقاعدة البيانات ولمجلد الإضافات، مع الاحتفاظ بنسخ الأيام السبعة الأخيرة وأربعة أسابيع.',
        'back_up_now' => 'نسخ احتياطي الآن',
        'download' => 'تنزيل',
        'backup_name' => 'الملف',
        'backup_size' => 'الحجم',
        'backup_date' => 'التاريخ',
        'no_backups' => 'لا توجد نسخ بعد.',
        'backup_queued' => 'بدأ النسخ الاحتياطي في الطابور.',
        'maintenance_start' => 'تشغيل وضع الصيانة',
        'maintenance_stop' => 'إيقاف وضع الصيانة',
        'maintenance_message' => 'رسالة الصيانة',
        'maintenance_help' => 'تُرسل للمستخدمين بدلًا من الردود. اتركها فارغة لاستخدام الرسالة الافتراضية.',
        'maintenance_on' => 'البوت في وضع الصيانة',
        'maintenance_off' => 'البوت يعمل بشكل طبيعي',
        'maintenance_saved' => 'حُدّث وضع الصيانة.',
        'limits' => 'حدود الإغراق',
        'limit' => 'الحد الأقصى للرسائل في الدقيقة',
        'cooldown' => 'مدة التجاهل بالثواني',
        'limits_saved' => 'حُفظت حدود الإغراق.',
        'out_of_range' => 'القيمة خارج النطاق المسموح.',
        'maintenance' => 'وضع الصيانة',
        'limit_hits' => 'تجاوزات الحد',
        'horizon' => 'طوابير المهام',
        'operations_group' => 'العمليات',
    ],

];
