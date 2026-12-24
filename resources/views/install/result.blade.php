<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>نتیجه نصب الی گالری</title>
    <link rel="stylesheet" href="{{ asset('install.css') }}">
</head>
<body>
<main class="install-wrap">
    <div class="install-head">
        <span class="monogram">E</span>
        <div><h1>نتیجه نصب</h1></div>
    </div>
    <section class="card">
        <p class="alert {{ $status === 'success' ? 'alert-success' : ($status === 'blocked' ? 'alert-warn' : 'alert-error') }}">{{ $message }}</p>
        @if (! empty($details))
            <pre class="details">{{ $details }}</pre>
        @endif
        <div class="actions">
            @if ($status === 'success')
                <a class="btn" href="{{ url('/') }}">مشاهده فروشگاه</a>
                <a class="btn btn-ghost" href="{{ url('/admin/login') }}">ورود به پنل مدیریت</a>
            @else
                <a class="btn btn-ghost" href="{{ url('/') }}">بازگشت به سایت</a>
            @endif
        </div>
    </section>
</main>
</body>
</html>
