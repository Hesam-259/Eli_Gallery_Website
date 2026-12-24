<div class="container-eli py-16">
    <div class="panel max-w-xl mx-auto text-center py-12">
        <h1 class="section-title mb-3">لغو عضویت خبرنامه</h1>
        @if ($ok)
            <p class="muted text-sm leading-8">عضویت شما در خبرنامه الی گالری لغو شد. دیگر ایمیل تبلیغاتی دریافت نخواهید کرد.</p>
        @else
            <p class="muted text-sm leading-8">لینک لغو عضویت معتبر نیست یا قبلا استفاده شده است.</p>
        @endif
        <a href="{{ route('home') }}" class="btn btn-primary mt-6">بازگشت به فروشگاه</a>
    </div>
</div>
