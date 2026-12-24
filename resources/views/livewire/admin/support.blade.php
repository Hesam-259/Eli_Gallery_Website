<div class="space-y-5" wire:poll.6s>
    <div class="flex flex-wrap gap-2">
        @foreach (['open' => 'در انتظار پاسخ', 'pending' => 'پاسخ داده‌شده', 'resolved' => 'بسته‌شده', 'all' => 'همه'] as $k => $v)
            <button type="button" class="chip {{ $status === $k ? 'chip-active' : '' }}" wire:click="$set('status', '{{ $k }}')">{{ $v }}</button>
        @endforeach
    </div>

    <div class="grid gap-5 xl:grid-cols-[320px_1fr]">
        <aside class="panel p-3 space-y-1 self-start max-h-[70vh] overflow-y-auto">
            @forelse ($conversations as $c)
                <button type="button" wire:click="select({{ $c->id }})" class="w-full text-start p-3 rounded-xl transition-all {{ $selectedId === $c->id ? '' : 'hover:bg-surface-2' }}" style="{{ $selectedId === $c->id ? 'background: var(--accent-soft)' : '' }}" wire:key="conv-{{ $c->id }}">
                    <span class="flex items-center justify-between gap-2">
                        <span class="text-sm font-medium truncate">{{ $c->user?->displayName() }}</span>
                        @if ($c->unread_count > 0)<span class="badge badge-accent">{{ \App\Support\Persian::digits($c->unread_count) }}</span>@endif
                    </span>
                    <span class="block text-xs muted mt-0.5">{{ $c->subject }} · {{ ['open' => 'در انتظار پاسخ', 'pending' => 'پاسخ داده‌شده', 'resolved' => 'بسته'][$c->status] ?? $c->status }}</span>
                    <span class="block text-[11px] muted mt-0.5">{{ jalali($c->last_message_at ?? $c->created_at, true) }}</span>
                </button>
            @empty
                <p class="text-sm muted p-3">گفتگویی در این وضعیت وجود ندارد.</p>
            @endforelse
        </aside>

        <section class="panel">
            @if (! $selected)
                <div class="py-16 text-center">
                    <span class="w-16 h-16 rounded-full grid place-items-center mx-auto mb-4" style="background: var(--surface-2)"><x-icon name="chat" class="w-7 h-7 text-accent" /></span>
                    <p class="muted text-sm">برای مشاهده گفتگو، یک مورد را از فهرست انتخاب کنید.</p>
                </div>
            @else
                <div class="flex flex-wrap items-center justify-between gap-3 pb-4 mb-4 border-b" style="border-color: var(--line)">
                    <div>
                        <h2 class="font-semibold">{{ $selected->subject }}</h2>
                        <p class="text-xs muted mt-1">{{ $selected->user?->displayName() }} · <bdi class="ltr-num">{{ \App\Support\Persian::digits($selected->user?->mobile) }}</bdi> · مسئول: {{ $selected->assignee?->displayName() ?? 'بدون مسئول' }}</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" class="btn btn-sm btn-soft" wire:click="assignToMe">اختصاص به من</button>
                        <button type="button" class="btn btn-sm btn-soft" wire:click="setStatus('resolved')">بستن گفتگو</button>
                        <button type="button" class="btn btn-sm btn-ghost" wire:click="setStatus('open')">باز کردن مجدد</button>
                    </div>
                </div>

                <div class="grid gap-5 lg:grid-cols-[1fr_240px]">
                    <div>
                        <div class="space-y-3 max-h-[45vh] overflow-y-auto pe-1 mb-4">
                            @forelse ($messages as $message)
                                <div class="flex {{ $message->sender_type === 'customer' ? 'justify-start' : 'justify-end' }}" wire:key="sms-{{ $message->id }}">
                                    <div class="bubble {{ $message->is_internal_note ? 'bubble-note' : ($message->sender_type === 'customer' ? 'bubble-customer' : 'bubble-admin') }}">
                                        @if ($message->is_internal_note)<span class="block text-[10px] font-bold mb-1">یادداشت داخلی (برای مشتری نمایش داده نمی‌شود)</span>@endif
                                        <p class="whitespace-pre-line">{{ $message->body }}</p>
                                        @if ($message->attachment_path)
                                            @php $file = $this->attachmentData($message->id); @endphp
                                            @if ($file)
                                                @if (str_starts_with($file['mime'], 'image/'))
                                                    <img src="{{ $file['data'] }}" alt="پیوست" class="mt-2 rounded-xl max-h-48">
                                                @else
                                                    <a href="{{ $file['data'] }}" download="{{ $file['name'] }}" class="text-xs underline mt-1 inline-block">دانلود پیوست: {{ $file['name'] }}</a>
                                                @endif
                                            @endif
                                        @endif
                                        <span class="block text-[10px] mt-1 opacity-70">{{ $message->sender_type === 'customer' ? 'مشتری' : 'پشتیبانی' }} · {{ jalali($message->created_at, true) }}</span>
                                    </div>
                                </div>
                            @empty
                                <p class="text-sm muted text-center py-6">پیامی وجود ندارد.</p>
                            @endforelse
                        </div>

                        <form wire:submit="send" class="space-y-3 pt-4 border-t" style="border-color: var(--line)">
                            <textarea class="textarea !min-h-[80px]" wire:model="body" placeholder="پاسخ خود را بنویسید..." maxlength="2000" aria-label="متن پاسخ"></textarea>
                            @error('body') <p class="error-text">{{ $message }}</p> @enderror
                            <div class="flex flex-wrap items-center gap-3">
                                <label class="flex items-center gap-2 text-sm"><input type="checkbox" class="checkbox" wire:model="internalNote"> یادداشت داخلی</label>
                                <label class="btn btn-soft btn-sm cursor-pointer"><x-icon name="image" class="w-4 h-4" /> پیوست<input type="file" class="sr-only" wire:model="attachment" accept="image/jpeg,image/png,image/webp,application/pdf"></label>
                                @if ($attachment)<span class="text-xs muted">فایل انتخاب شد</span>@endif
                                <button type="submit" class="btn btn-primary btn-sm ms-auto" wire:loading.attr="disabled">ارسال پاسخ</button>
                            </div>
                            @error('attachment') <p class="error-text">{{ $message }}</p> @enderror
                        </form>
                    </div>

                    <aside class="space-y-3 text-sm">
                        <div class="p-3 rounded-xl" style="background: var(--surface-2)">
                            <h3 class="font-semibold text-xs mb-2">اطلاعات مشتری</h3>
                            <p class="text-xs leading-7">{{ $selected->user?->displayName() }}<br><bdi class="ltr-num">{{ \App\Support\Persian::digits($selected->user?->mobile) }}</bdi><br>{{ $selected->user?->email ?: 'بدون ایمیل' }}</p>
                        </div>
                        <div class="p-3 rounded-xl" style="background: var(--surface-2)">
                            <h3 class="font-semibold text-xs mb-2">سفارش‌های اخیر</h3>
                            @forelse ($customerOrders as $order)
                                <p class="text-xs leading-7 flex justify-between gap-1"><bdi class="ltr-num">{{ $order->order_number }}</bdi><span class="muted">{{ $order->statusLabel() }}</span></p>
                            @empty
                                <p class="text-xs muted">سفارشی ندارد.</p>
                            @endforelse
                        </div>
                    </aside>
                </div>
            @endif
        </section>
    </div>
</div>
