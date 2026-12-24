<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>نصب الی گالری</title>
    <link rel="stylesheet" href="{{ asset('install.css') }}">
</head>
<body>
<main class="install-wrap">
    <div class="install-head">
        <span class="monogram">E</span>
        <div>
            <h1>نصب {{ $mode === 'upgrade' ? 'به‌روزرسانی' : 'الی گالری' }}</h1>
            <p>{{ $mode === 'upgrade' ? 'اجرای مهاجرت‌های جدید پایگاه داده' : 'راه‌اندازی اولیه فروشگاه — فقط یک بار قابل اجراست' }}</p>
        </div>
    </div>

    @if ($mode === 'install')
        <section class="card">
            <h2>بررسی پیش‌نیازها</h2>
            <ul class="req-list">
                @foreach ($requirements as $label => $ok)
                    <li><span class="{{ $ok ? 'ok' : 'fail' }}">{{ $ok ? '✓' : '✗' }}</span> {{ $label }}</li>
                @endforeach
            </ul>
            @if (in_array(false, $requirements, true))
                <p class="alert alert-error">برخی پیش‌نیازها برقرار نیست. پیش از ادامه، موارد قرمز را در هاست اصلاح کنید.</p>
            @endif
        </section>

        <form method="POST" action="{{ route('install.store') }}" class="card" autocomplete="off">
            @csrf
            <input type="hidden" name="mode" value="install">
            @if ($errors->any())
                <div class="alert alert-error">
                    @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
                </div>
            @endif
            <h2>اطلاعات مدیر و کلید نصب</h2>
            <label for="install_key">کلید نصب (مقدار INSTALL_KEY در فایل .env)</label>
            <input id="install_key" type="password" name="install_key" required>
            <div class="grid2">
                <div><label for="admin_name">نام مدیر</label><input id="admin_name" type="text" name="admin_name" value="{{ old('admin_name') }}" required></div>
                <div><label for="admin_email">ایمیل مدیر (ورود به پنل)</label><input id="admin_email" type="email" dir="ltr" name="admin_email" value="{{ old('admin_email') }}" required></div>
                <div><label for="admin_mobile">موبایل مدیر (اختیاری)</label><input id="admin_mobile" type="tel" dir="ltr" name="admin_mobile" value="{{ old('admin_mobile') }}"></div>
                <div><label for="admin_password">رمز عبور مدیر (حداقل ۱۰ کاراکتر)</label><input id="admin_password" type="password" name="admin_password" required minlength="10"></div>
                <div><label for="admin_password_confirmation">تکرار رمز عبور</label><input id="admin_password_confirmation" type="password" name="admin_password_confirmation" required minlength="10"></div>
            </div>
            <p class="hint">پایگاه داده از روی مقادیر DB_ در فایل .env ساخته می‌شود. این عملیات جداول را می‌سازد، نقش‌ها و تنظیمات پیش‌فرض را وارد می‌کند و حساب مدیر ارشد را ایجاد می‌کند.</p>
            <button type="submit" class="btn">شروع نصب</button>
        </form>
    @else
        <form method="POST" action="{{ route('install.store') }}" class="card" autocomplete="off">
            @csrf
            <input type="hidden" name="mode" value="upgrade">
            <h2>به‌روزرسانی پایگاه داده</h2>
            <label for="install_key">کلید نصب (INSTALL_KEY)</label>
            <input id="install_key" type="password" name="install_key" required>
            <p class="hint">فقط مهاجرت‌های جدید اجرا می‌شوند و داده‌های موجود حذف نمی‌شوند. پیش از اجرا از پایگاه داده پشتیبان بگیرید.</p>
            <button type="submit" class="btn">اجرای به‌روزرسانی</button>
        </form>
    @endif
</main>
</body>
</html>
