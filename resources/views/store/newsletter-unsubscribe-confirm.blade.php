<div class="container-eli py-16">
    <div class="panel max-w-xl mx-auto text-center py-12">
        <h1 class="section-title mb-3">لغو عضویت خبرنامه</h1>
        @if ($ok)
            <p class="muted text-sm leading-8">آیا مطمئن هستید که می‌خواهید عضویت خود را در خبرنامه الی گالری لغو کنید؟ پس از لغو، دیگر ایمیل تبلیغاتی دریافت نخواهید کرد.</p>
            <form method="POST" action="{{ route('newsletter.unsubscribe.post', ['token' => $token]) }}" class="mt-6">
                @csrf
                <button type="submit" class="btn btn-primary">تایید و لغو عضویت</button>
            </form>
            <a href="{{ route('home') }}" class="btn btn-ghost mt-3">انصراف و بازگشت به فروشگاه</a>
        @else
            <p class="muted text-sm leading-8">لینک لغو عضویت معتبر نیست.</p>
            <a href="{{ route('home') }}" class="btn btn-primary mt-6">بازگشت به فروشگاه</a>
        @endif
    </div>
</div>
