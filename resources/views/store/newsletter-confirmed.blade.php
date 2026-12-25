<div class="container-eli py-16">
    <div class="panel max-w-xl mx-auto text-center py-12">
        <h1 class="section-title mb-3">عضویت در خبرنامه</h1>
        @if ($ok)
            <p class="muted text-sm leading-8">عضویت شما در خبرنامه الی گالری تایید شد.</p>
        @else
            <p class="muted text-sm leading-8">لینک تایید معتبر نیست، منقضی شده یا قبلا استفاده شده است.</p>
        @endif
        <a href="{{ route('home') }}" class="btn btn-primary mt-6">بازگشت به فروشگاه</a>
    </div>
</div>
