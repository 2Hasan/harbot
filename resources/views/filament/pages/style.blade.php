<x-filament-panels::page>
    <div class="space-y-12" style="color: var(--color-ink); font-family: var(--font-sans);">

        <p style="color: var(--color-ink-muted);">{{ __('app.style.description') }}</p>

        {{-- Tokens --}}
        <section class="space-y-4">
            <h2 class="text-xl font-bold">الألوان</h2>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                @foreach ([
                    ['الحبر', 'var(--color-ink)'],
                    ['الحبر الثانوي', 'var(--color-ink-muted)'],
                    ['الورق', 'var(--color-paper)'],
                    ['السطح', 'var(--color-surface)'],
                    ['الخط الفاصل', 'var(--color-line)'],
                    ['الزعفراني (اللون الوحيد)', 'var(--color-saffron)'],
                    ['نجاح', 'var(--color-success)'],
                    ['تحذير', 'var(--color-warning)'],
                    ['خطأ', 'var(--color-danger)'],
                ] as [$name, $value])
                    <div class="rounded-md border p-3" style="border-color: var(--color-line); background: var(--color-surface);">
                        <div class="h-10 rounded-sm" style="background: {{ $value }};"></div>
                        <div class="mt-2 text-sm">{{ $name }}</div>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Type --}}
        <section class="space-y-3">
            <h2 class="text-xl font-bold">الخطوط</h2>
            <div class="rounded-md border p-5 space-y-3" style="border-color: var(--color-line); background: var(--color-surface);">
                <p class="text-3xl font-bold" style="font-family: var(--font-display);">عنوان الصفحة بخط Noto Kufi Arabic</p>
                <p class="text-base">نص الجسم بخط Noto Sans Arabic. الأوامر والرموز تُكتب بخط أحادي المسافات مثل <bdi dir="ltr" style="font-family: var(--font-mono);">/start</bdi> و<bdi dir="ltr" style="font-family: var(--font-mono);">123456:abcd</bdi>.</p>
                <p class="text-sm" style="color: var(--color-ink-muted);">الأرقام بخط متساوي العرض: <span dir="ltr" style="font-variant-numeric: tabular-nums;">1,204 &nbsp; 98 &nbsp; 7</span></p>
            </div>
        </section>

        {{-- Bot marks --}}
        <section class="space-y-3">
            <h2 class="text-xl font-bold">علامة البوت</h2>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                @foreach ($marks as $mark)
                    <div class="rounded-md border p-4 flex flex-col items-start gap-3" style="border-color: var(--color-line); background: var(--color-surface);">
                        <div class="h-14 w-14">{!! $mark['svg'] !!}</div>
                        <div class="min-w-0 w-full">
                            <div class="text-sm font-semibold truncate" dir="ltr" style="font-family: var(--font-mono);">{{ '@'.$mark['username'] }}</div>
                            <div class="text-xs" style="color: var(--color-ink-muted);">مشتقة من المعرّف الرقمي</div>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Buttons and fields --}}
        <section class="space-y-3">
            <h2 class="text-xl font-bold">الأزرار والحقول</h2>
            <div class="flex flex-wrap items-center gap-3">
                <button type="button" class="rounded-sm px-4 py-2 text-sm font-semibold text-white" style="background: var(--color-saffron);">حفظ الإعدادات</button>
                <button type="button" class="rounded-sm border px-4 py-2 text-sm" style="border-color: var(--color-line); color: var(--color-ink);">إلغاء</button>
                <button type="button" class="rounded-sm px-4 py-2 text-sm" style="color: var(--color-danger);">حذف البوت</button>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <label class="space-y-1 text-sm">
                    <span>رمز البوت</span>
                    <input type="text" readonly dir="ltr" value="123456:••••••abcd" class="w-full rounded-sm border px-3 py-2 text-sm" style="border-color: var(--color-line); background: var(--color-surface); font-family: var(--font-mono);">
                </label>
                <label class="space-y-1 text-sm">
                    <span>الوصف</span>
                    <input type="text" readonly value="إرسال رسالة نصية عبر مزود خارجي" class="w-full rounded-sm border px-3 py-2 text-sm" style="border-color: var(--color-line); background: var(--color-surface);">
                </label>
            </div>
        </section>

        {{-- Status --}}
        <section class="space-y-3">
            <h2 class="text-xl font-bold">الحالة</h2>
            <ul class="space-y-2 text-sm">
                <li class="flex items-center gap-2"><span class="inline-block h-2 w-2" style="background: var(--color-success);"></span> يعمل</li>
                <li class="flex items-center gap-2"><span class="inline-block h-2 w-2" style="background: var(--color-warning);"></span> متوقف مؤقتاً</li>
                <li class="flex items-center gap-2"><span class="inline-block h-2 w-2" style="background: var(--color-danger);"></span> يحتاج إلى انتباه</li>
                <li class="flex items-center gap-2"><span class="inline-block h-2 w-2" style="background: var(--color-ink-muted);"></span> غير معروف</li>
            </ul>
        </section>

        {{-- Table --}}
        <section class="space-y-3">
            <h2 class="text-xl font-bold">الجدول</h2>
            <div class="overflow-x-auto rounded-md border" style="border-color: var(--color-line);">
                <table class="w-full text-sm">
                    <thead style="background: var(--color-surface); color: var(--color-ink-muted);">
                        <tr>
                            <th class="px-3 py-2 text-start font-semibold">البوت</th>
                            <th class="px-3 py-2 text-start font-semibold">الحالة</th>
                            <th class="px-3 py-2 text-end font-semibold">المستخدمون</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr style="border-top: 1px solid var(--color-line);">
                            <td class="px-3 py-2">مرسال الدعم</td>
                            <td class="px-3 py-2"><span class="inline-block h-2 w-2 align-middle" style="background: var(--color-success);"></span> يعمل</td>
                            <td class="px-3 py-2 text-end" style="font-variant-numeric: tabular-nums;">1,204</td>
                        </tr>
                        <tr style="border-top: 1px solid var(--color-line);">
                            <td class="px-3 py-2">مرسال المبيعات</td>
                            <td class="px-3 py-2"><span class="inline-block h-2 w-2 align-middle" style="background: var(--color-warning);"></span> متوقف مؤقتاً</td>
                            <td class="px-3 py-2 text-end" style="font-variant-numeric: tabular-nums;">98</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        {{-- Empty state --}}
        <section class="space-y-3">
            <h2 class="text-xl font-bold">حالة فارغة</h2>
            <div class="rounded-md border border-dashed p-8 text-center" style="border-color: var(--color-line);">
                <p class="text-sm" style="color: var(--color-ink-muted);">لا توجد إضافات مثبّتة بعد.</p>
                <button type="button" class="mt-3 rounded-sm px-4 py-2 text-sm font-semibold text-white" style="background: var(--color-saffron);">رفع إضافة</button>
            </div>
        </section>

        {{-- Chat --}}
        <section class="space-y-3">
            <h2 class="text-xl font-bold">المحادثة</h2>
            <div class="rounded-md border p-4 space-y-3" style="border-color: var(--color-line); background: var(--color-surface);">
                <div class="text-center text-xs" style="color: var(--color-ink-muted);">اليوم</div>
                <div class="flex justify-start">
                    <div class="max-w-xs rounded-lg px-3 py-2 text-sm" style="background: var(--color-paper);">مرحبا، أريد معرفة مواعيد العمل</div>
                </div>
                <div class="flex justify-end items-end gap-2">
                    <div class="max-w-xs rounded-lg px-3 py-2 text-sm" style="background: var(--color-saffron); color: #fff;">نعمل من التاسعة إلى الخامسة</div>
                    <div class="h-6 w-6 shrink-0">{!! $marks->first()['svg'] !!}</div>
                </div>
                <div class="flex justify-end">
                    <div class="flex gap-2">
                        <span class="rounded-sm border px-3 py-1 text-xs" style="border-color: var(--color-line);">الأسعار</span>
                        <span class="rounded-sm border px-3 py-1 text-xs" style="border-color: var(--color-line);">الدعم</span>
                    </div>
                </div>
            </div>
        </section>

    </div>
</x-filament-panels::page>
