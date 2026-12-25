<div class="container-eli py-16">
    <div class="panel max-w-xl mx-auto text-center py-12">
        <h1 class="section-title mb-3">تایید عضویت خبرنامه</h1>
        @if ($ok)
            <p class="muted text-sm leading-8">برای فعال‌شدن عضویت خود در خبرنامه الی گالری، دکمه زیر را بزنید.</p>
            <form method="POST" action="{{ route('newsletter.confirm.post', ['token' => $token]) }}" class="mt-6">
                @csrf
                <button type="submit" class="btn btn-primary">تایید عضویت</button>
            </form>
            <a href="{{ route('home') }}" class="btn btn-ghost mt-3">بازگشت به فروشگاه</a>
        @else
            <p class="muted text-sm leading-8">{{ $expired ? 'لینک تایید عضویت منقضی شده است. لطفا دوباره فرم خبرنامه را پر کنید.' : 'لینک تایید عضویت معتبر نیست.' }}</p>
            <a href="{{ route('home') }}" class="btn btn-primary mt-6">بازگشت به فروشگاه</a>
        @endif
    </div>
</div>
