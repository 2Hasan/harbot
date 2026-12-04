<?php

/*
|--------------------------------------------------------------------------
| Messages the bots send to users, and errors from the Telegram client.
|--------------------------------------------------------------------------
|
| Called from app/Telegram. These are the built-in replies; plugins bring their own text.
|
*/

return [

    'commands' => [
        'start' => 'بدء المحادثة',
        'help' => 'عرض المساعدة',
        'ping' => 'اختبار الاستجابة',
    ],

    'replies' => [
        'start' => 'أهلًا بك. أرسل /help لمعرفة ما يمكنني فعله.',
        'help' => "الأوامر المتاحة:\n/start بدء المحادثة\n/help عرض هذه الرسالة\n/ping اختبار الاستجابة",
        'ping' => 'pong',
        'unknown_command' => 'هذا الأمر غير معروف. أرسل /help لعرض الأوامر المتاحة.',
        'callback_unhandled' => 'هذا الزر لم يعد يعمل.',
    ],

    'errors' => [
        'invalid_token' => 'التوكن غير صالح. انسخه من BotFather وحاول مرة أخرى.',
        'unreachable' => 'تعذّر الاتصال بتيليجرام. حاول مرة أخرى بعد قليل.',
    ],

];
