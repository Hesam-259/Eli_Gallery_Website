<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>به‌زودی بازمی‌گردیم | {{ setting('store_name', 'الی گالری') }}</title>
    <meta name="robots" content="noindex">
    <link rel="stylesheet" href="{{ asset('install.css') }}">
</head>
<body style="min-height:100vh;display:grid;place-items:center;background:#f6f1ea;color:#2a1f1a;font-family:Tahoma,sans-serif;padding:24px">
    <main style="max-width:480px;text-align:center;background:#fff;border:1px solid #e8dfd3;border-radius:24px;padding:40px 28px;box-shadow:0 20px 50px rgba(42,31,26,.08)">
        <div style="font-size:26px;font-weight:700;letter-spacing:.02em;margin-bottom:6px">{{ setting('logo_text', 'الی گالری') }}</div>
        <div style="font-size:11px;letter-spacing:.3em;color:#a0835f;margin-bottom:24px">ELI GALLERY</div>
        <h1 style="font-size:18px;margin:0 0 12px">به‌زودی بازمی‌گردیم</h1>
        <p style="font-size:14px;line-height:2;color:#6b5d52;margin:0">{{ $message }}</p>
        @if (setting('support_phone'))
            <p style="font-size:13px;margin-top:20px;color:#6b5d52">پشتیبانی: <bdi dir="ltr">{{ setting('support_phone') }}</bdi></p>
        @endif
    </main>
</body>
</html>
