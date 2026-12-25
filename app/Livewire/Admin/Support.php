<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Services\AuditService;
use App\Services\MediaService;
use App\Services\NotificationService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.admin')]
#[Title('پشتیبانی مشتریان')]
class Support extends Component
{
    use AuthorizesAdmin, WithFileUploads;

    #[Url(except: '')]
    public string $status = 'open';

    #[Url(except: null)]
    public ?int $selectedId = null;

    public string $body = '';

    public bool $internalNote = false;

    public $attachment = null;

    public function select(int $id): void
    {
        // Reading a conversation only needs support.view. Marking it read is a
        // mutation and happens only when the user also has support.manage.
        $this->authorizeAdmin('support.view');
        $conversation = SupportConversation::findOrFail($id);
        $this->selectedId = $conversation->id;
        $this->resetErrorBag();
        if (auth()->user()->hasPermission('support.manage')) {
            SupportMessage::where('conversation_id', $conversation->id)->where('sender_type', 'customer')->where('is_read', false)->update(['is_read' => true]);
        }
    }

    public function assignToMe(): void
    {
        $this->authorizeAdmin('support.manage');
        if (! $this->selectedId) {
            return;
        }
        $conversation = SupportConversation::findOrFail($this->selectedId);
        $conversation->update(['assigned_to' => auth()->id()]);
        $this->dispatch('toast', message: 'گفتگو به شما اختصاص یافت.', type: 'success');
    }

    public function setStatus(string $status): void
    {
        $this->authorizeAdmin('support.manage');
        if (! $this->selectedId || ! in_array($status, ['open', 'pending', 'resolved'], true)) {
            return;
        }
        $conversation = SupportConversation::findOrFail($this->selectedId);
        $conversation->update(['status' => $status]);
        app(AuditService::class)->log('support.status', 'SupportConversation', $conversation->id, ['status' => $status]);
        $this->dispatch('toast', message: 'وضعیت گفتگو تغییر کرد.', type: 'success');
    }

    public function send(MediaService $media, NotificationService $notifications, AuditService $audit): void
    {
        $this->authorizeAdmin('support.manage');
        $this->resetErrorBag();
        if (! $this->selectedId) {
            return;
        }
        $this->validate([
            'body' => ['required_without:attachment', 'nullable', 'string', 'max:2000'],
            'attachment' => ['nullable', 'file', 'max:4096'],
        ], ['body.required_without' => 'متن پیام یا پیوست لازم است.']);

        $conversation = SupportConversation::with('user')->findOrFail($this->selectedId);
        $file = null;
        if ($this->attachment) {
            try {
                $file = $media->storeAttachment($this->attachment);
            } catch (ValidationException $e) {
                $this->addError('attachment', collect($e->errors())->flatten()->first());

                return;
            }
        }

        SupportMessage::create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'admin',
            'sender_id' => auth()->id(),
            'body' => trim($this->body) ?: 'پیوست',
            'attachment_path' => $file['path'] ?? null,
            'attachment_name' => $file['name'] ?? null,
            'attachment_mime' => $file['mime'] ?? null,
            'is_read' => false,
            'is_internal_note' => $this->internalNote,
            'created_at' => now(),
        ]);
        $conversation->update(['last_message_at' => now(), 'assigned_to' => $conversation->assigned_to ?: auth()->id()]);
        if (! $this->internalNote) {
            $conversation->update(['status' => 'pending']);
            $notifications->notify($conversation->user, 'پاسخ جدید پشتیبانی', 'کارشناسان الی گالری به گفتگوی شما پاسخ دادند.', route('account.support'));
        }
        $audit->log('support.reply', 'SupportConversation', $conversation->id, ['internal' => $this->internalNote]);
        $this->reset(['body', 'attachment', 'internalNote']);
    }

    public function attachmentData(int $messageId): ?array
    {
        $this->authorizeAdmin('support.view');
        $message = SupportMessage::find($messageId);
        if (! $message || ! $message->attachment_path) {
            return null;
        }
        $data = Storage::disk('media')->get($message->attachment_path);

        return $data ? ['name' => $message->attachment_name, 'mime' => $message->attachment_mime, 'data' => 'data:'.($message->attachment_mime ?: 'application/octet-stream').';base64,'.base64_encode($data)] : null;
    }

    public function render()
    {
        $this->authorizeAdmin('support.view');
        $conversations = SupportConversation::with('user')
            ->withCount(['messages as unread_count' => fn ($q) => $q->where('sender_type', 'customer')->where('is_read', false)->where('is_internal_note', false)])
            ->when($this->status !== '' && $this->status !== 'all', fn ($q) => $q->where('status', $this->status))
            ->when($this->status === 'all', fn ($q) => $q)
            ->orderByDesc('last_message_at')->limit(60)->get();
        $selected = $this->selectedId ? SupportConversation::with(['user', 'assignee'])->find($this->selectedId) : null;
        $messages = $selected ? $selected->messages()->get() : collect();
        $customerOrders = $selected ? $selected->user->orders()->latest()->limit(5)->get() : collect();

        return view('livewire.admin.support', compact('conversations', 'selected', 'messages', 'customerOrders'));
    }
}
