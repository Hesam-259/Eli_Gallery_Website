<div class="container-eli py-10">
    <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
        <div>
            <h1 class="section-title">پشتیبانی</h1>
            <p class="muted text-sm mt-1">سوال‌های خود را بنویسید؛ کارشناسان الی گالری پاسخ می‌دهند.</p>
        </div>
        <button type="button" class="btn btn-outline" wire:click="newConversation">گفتگوی جدید</button>
    </div>

    <div class="grid gap-6 lg:grid-cols-[280px_1fr]">
        <aside class="panel p-3 space-y-1 self-start">
            @forelse ($conversations as $item)
                <button type="button" wire:click="selectConversation({{ $item->id }})" class="w-full text-start p-3 rounded-xl transition-all {{ $conversationId === $item->id ? '' : 'hover:bg-surface-2' }}" style="{{ $conversationId === $item->id ? 'background: var(--accent-soft)' : '' }}">
                    <span class="flex items-center justify-between gap-2">
                        <span class="text-sm font-medium truncate">{{ $item->subject }}</span>
                        @if ($item->unread_count > 0)
                            <span class="badge badge-accent">{{ \App\Support\Persian::digits($item->unread_count) }}</span>
                        @endif
                    </span>
                    <span class="block text-xs muted mt-1">{{ $item->status === 'resolved' ? 'بسته شده' : ($item->status === 'pending' ? 'در انتظار پاسخ' : 'باز') }} · {{ jalali($item->last_message_at ?? $item->created_at) }}</span>
                </button>
            @empty
                <p class="text-sm muted p-3">هنوز گفتگویی ندارید.</p>
            @endforelse
        </aside>

        <section class="panel flex flex-col" style="min-height: 520px">
            @if (! $conversation)
                <div class="flex-1 grid place-items-center text-center py-10">
                    <div>
                        <span class="w-16 h-16 rounded-full grid place-items-center mx-auto mb-4" style="background: var(--surface-2)"><x-icon name="chat" class="w-7 h-7 text-accent" /></span>
                        <p class="muted text-sm leading-8">پیام خود را بنویسید تا اولین گفتگو شروع شود.</p>
                    </div>
                </div>
            @else
                <div class="flex items-center justify-between pb-4 mb-4 border-b" style="border-color: var(--line)">
                    <div>
                        <h2 class="font-semibold">{{ $conversation->subject }}</h2>
                        <span class="text-xs muted">وضعیت: {{ $conversation->status === 'resolved' ? 'پاسخ داده شده و بسته' : ($conversation->status === 'pending' ? 'در انتظار پاسخ' : 'باز') }}</span>
                    </div>
                </div>
                <div class="flex-1 overflow-y-auto space-y-3 pe-1" wire:poll.5s style="max-height: 420px" id="chat-thread">
                    @forelse ($messages as $message)
                        <div class="flex {{ $message->sender_type === 'customer' ? 'justify-start' : 'justify-end' }}" wire:key="msg-{{ $message->id }}">
                            <div class="bubble {{ $message->sender_type === 'customer' ? 'bubble-customer' : 'bubble-admin' }}">
                                <p class="whitespace-pre-line">{{ $message->body }}</p>
                                @if ($message->attachment_path)
                                    @php $url = route('account.support.attachment', $message->id); @endphp
                                    @if (str_starts_with($message->attachment_mime ?? '', 'image/'))
                                        <img src="{{ $url }}" alt="پیوست {{ $message->attachment_name }}" class="mt-2 rounded-xl max-h-56">
                                    @else
                                        <a href="{{ $url }}" class="text-xs underline mt-1 inline-block">دانلود پیوست: {{ $message->attachment_name }}</a>
                                    @endif
                                @endif
                                <span class="block text-[10px] mt-1 opacity-70">{{ jalali($message->created_at, true) }}</span>
                            </div>
                        </div>
                    @empty
                        <p class="text-sm muted text-center py-6">هنوز پیامی در این گفتگو نیست.</p>
                    @endforelse
                </div>
            @endif

            <form wire:submit="send" class="mt-4 pt-4 border-t space-y-3" style="border-color: var(--line)">
                <label for="chat-body" class="sr-only">پیام شما</label>
                <textarea id="chat-body" class="textarea !min-h-[80px]" wire:model="body" placeholder="پیام خود را بنویسید..." maxlength="2000"></textarea>
                @error('body') <p class="error-text">{{ $message }}</p> @enderror
                <div class="flex flex-wrap items-center gap-3">
                    <label class="btn btn-soft btn-sm cursor-pointer">
                        <x-icon name="image" class="w-4 h-4" /> پیوست (اختیاری)
                        <input type="file" class="sr-only" wire:model="attachment" accept="image/jpeg,image/png,image/webp,application/pdf">
                    </label>
                    @if ($attachment)<span class="text-xs muted">فایل انتخاب شد</span>@endif
                    <span wire:loading wire:target="attachment" class="text-xs muted">در حال بارگذاری...</span>
                    <button type="submit" class="btn btn-primary btn-sm ms-auto" wire:loading.attr="disabled">ارسال پیام</button>
                </div>
                @error('attachment') <p class="error-text">{{ $message }}</p> @enderror
            </form>
        </section>
    </div>
</div>
