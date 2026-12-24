<div class="space-y-6">
    <section class="panel">
        <h2 class="font-semibold mb-3">گزارش فعالیت مدیران</h2>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>زمان</th><th>کاربر</th><th>عملیات</th><th>هدف</th><th>IP</th></tr></thead>
                <tbody>
                    @forelse ($audit as $log)
                        <tr>
                            <td class="text-xs muted">{{ jalali($log->created_at, true) }}</td>
                            <td>{{ $log->user?->displayName() ?? 'سیستم' }}</td>
                            <td><bdi class="ltr-num text-xs">{{ $log->action }}</bdi></td>
                            <td class="text-xs muted">{{ $log->target_type ? class_basename($log->target_type).' #'.$log->target_id : '—' }}</td>
                            <td><bdi class="ltr-num text-xs">{{ $log->ip }}</bdi></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center muted py-5">رویدادی ثبت نشده است.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $audit->onEachSide(2)->links('components.pagination') }}</div>
    </section>

    <section class="panel">
        <h2 class="font-semibold mb-3">رویدادهای ورود و امنیت</h2>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>زمان</th><th>شناسه</th><th>نوع</th><th>نتیجه</th><th>IP</th><th>دستگاه</th></tr></thead>
                <tbody>
                    @forelse ($logins as $event)
                        <tr>
                            <td class="text-xs muted">{{ jalali($event->created_at, true) }}</td>
                            <td><bdi class="ltr-num text-xs">{{ $event->identifier }}</bdi></td>
                            <td class="text-xs">{{ ['customer_login' => 'ورود مشتری', 'customer_otp_failed' => 'OTP ناموفق', 'admin_login' => 'ورود مدیر'][$event->event] ?? $event->event }}</td>
                            <td>@if($event->success)<span class="badge badge-success">موفق</span>@else<span class="badge badge-danger">ناموفق</span>@endif</td>
                            <td><bdi class="ltr-num text-xs">{{ $event->ip }}</bdi></td>
                            <td class="text-xs muted">{{ \Illuminate\Support\Str::limit($event->user_agent, 40) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center muted py-5">رویدادی ثبت نشده است.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $logins->onEachSide(2)->links('components.pagination') }}</div>
    </section>
</div>
