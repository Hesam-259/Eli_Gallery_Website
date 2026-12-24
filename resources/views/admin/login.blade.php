<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>ورود مدیران | {{ setting('store_name', 'الی گالری') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen grid place-items-center p-4" style="background: var(--bg)">
    <div class="w-full max-w-md panel">
        <div class="text-center mb-7">
            <span class="w-14 h-14 rounded-full grid place-items-center mx-auto mb-4 font-bold text-2xl" style="background: var(--accent); color: var(--accent-ink); font-family: var(--font-serif)">E</span>
            <h1 class="section-title">ورود به پنل مدیریت</h1>
            <p class="muted text-sm mt-2">این بخش فقط برای مدیران فروشگاه است.</p>
        </div>
        @if ($errors->any())
            <div class="p-3 rounded-xl mb-4 text-sm" style="background: color-mix(in srgb, var(--danger) 12%, transparent); color: var(--danger)">{{ $errors->first() }}</div>
        @endif
        <form method="POST" action="{{ route('admin.login.submit') }}" class="space-y-4">
            @csrf
            <div>
                <label for="email" class="label">ایمیل</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" class="input ltr-num" dir="ltr" required autofocus autocomplete="username">
            </div>
            <div>
                <label for="password" class="label">رمز عبور</label>
                <input id="password" type="password" name="password" class="input ltr-num" dir="ltr" required autocomplete="current-password">
            </div>
            <label class="flex items-center gap-2 text-sm muted"><input type="checkbox" name="remember" value="1" class="checkbox"> مرا به خاطر بسپار</label>
            <button type="submit" class="btn btn-primary btn-block">ورود به پنل مدیریت</button>
        </form>
        <p class="help-text text-center mt-4">ورود با محدودیت تعداد تلاش محافظت می‌شود و در گزارش رویدادها ثبت می‌گردد.</p>
    </div>
</body>
</html>
