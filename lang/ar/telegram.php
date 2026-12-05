<?php

/*
|--------------------------------------------------------------------------
| Messages the bots send to users, and errors from the Telegram client.
|--------------------------------------------------------------------------
|
| Called from app/Telegram and app/Plugins. These are the system's own replies; plugins bring their own text.
|
*/

return [

    'commands' => [
        'start' => 'بدء المحادثة',
        'help' => 'عرض المساعدة',
    ],

    'replies' => [
        'start' => 'أهلًا بك. أرسل /help لمعرفة ما يمكنني فعله.',
        'help_heading' => 'الأوامر المتاحة:',
        'unknown_command' => 'هذا الأمر غير معروف. أرسل /help لعرض الأوامر المتاحة.',
        'callback_unhandled' => 'هذا الزر لم يعد يعمل.',
        'callback_failed' => 'تعذّر تنفيذ هذا الإجراء. حاول مرة أخرى.',
        'plugin_failed' => 'حدث خطأ أثناء معالجة طلبك. حاول مرة أخرى بعد قليل.',
    ],

    'errors' => [
        'invalid_token' => 'التوكن غير صالح. انسخه من BotFather وحاول مرة أخرى.',
        'unreachable' => 'تعذّر الاتصال بتيليجرام. حاول مرة أخرى بعد قليل.',
    ],

];
