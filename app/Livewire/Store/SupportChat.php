<?php

namespace App\Livewire\Store;

use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Services\MediaService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.store')]
class SupportChat extends Component
{
    use WithFileUploads;

    public ?int $conversationId = null;

    public string $body = '';

    public $attachment = null;

    public function mount(): void
    {
        $conversation = auth()->user()->hasMany(SupportConversation::class)->latest('last_message_at')->first();
        if ($conversation) {
            $this->conversationId = $conversation->id;
            $this->markAdminMessagesRead();
        }
    }

    public function selectConversation(int $id): void
    {
        $conversation = SupportConversation::where('user_id', auth()->id())->findOrFail($id);
        $this->conversationId = $conversation->id;
        $this->markAdminMessagesRead();
    }

    public function newConversation(): void
    {
        $conversation = SupportConversation::create(['user_id' => auth()->id(), 'subject' => 'گفتگو با پشتیبانی', 'status' => 'open', 'last_message_at' => now()]);
        $this->conversationId = $conversation->id;
    }

    public function send(MediaService $media): void
    {
        $this->resetErrorBag();
        $this->validate([
            'body' => ['required_without:attachment', 'nullable', 'string', 'max:2000'],
            'attachment' => ['nullable', 'file', 'max:4096'],
        ], ['body.required_without' => 'متن پیام را بنویسید یا فایل پیوست کنید.']);

        $conversation = $this->conversation();
        if (! $conversation) {
            $conversation = SupportConversation::create(['user_id' => auth()->id(), 'subject' => 'گفتگو با پشتیبانی', 'status' => 'open', 'last_message_at' => now()]);
            $this->conversationId = $conversation->id;
        }
        if ($conversation->status === 'resolved') {
            $conversation->update(['status' => 'open']);
        }

        $file = null;
        if ($this->attachment) {
            try {
                $file = $media->storeAttachment($this->attachment);
            } catch (ValidationException $e) {
                $this->addError('attachment', collect($e->errors())->flatten()->first());
                $this->attachment = null;

                return;
            }
        }

        SupportMessage::create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'customer',
            'sender_id' => auth()->id(),
            'body' => trim($this->body) ?: 'پیوست',
            'attachment_path' => $file['path'] ?? null,
            'attachment_name' => $file['name'] ?? null,
            'attachment_mime' => $file['mime'] ?? null,
            'is_read' => false,
            'created_at' => now(),
        ]);
        $conversation->update(['last_message_at' => now()]);
        $this->reset(['body', 'attachment']);
    }

    public function attachmentUrl(int $messageId): ?string
    {
        $message = SupportMessage::whereHas('conversation', fn ($q) => $q->where('user_id', auth()->id()))
            ->where('is_internal_note', false)->find($messageId);
        if (! $message || ! $message->attachment_path) {
            return null;
        }
        if (str_starts_with($message->attachment_mime ?? '', 'image/')) {
            $data = Storage::disk('media')->get($message->attachment_path);

            return $data ? 'data:'.$message->attachment_mime.';base64,'.base64_encode($data) : null;
        }

        return null;
    }

    private function conversation(): ?SupportConversation
    {
        return $this->conversationId ? SupportConversation::where('user_id', auth()->id())->find($this->conversationId) : null;
    }

    private function markAdminMessagesRead(): void
    {
        if ($this->conversationId) {
            SupportMessage::where('conversation_id', $this->conversationId)->where('sender_type', 'admin')
                ->where('is_internal_note', false)->where('is_read', false)->update(['is_read' => true]);
        }
    }

    public function render()
    {
        $conversations = SupportConversation::where('user_id', auth()->id())->withCount(['messages as unread_count' => fn ($q) => $q->where('sender_type', 'admin')->where('is_read', false)])->latest('last_message_at')->get();
        $conversation = $this->conversation();
        $messages = $conversation ? $conversation->messages()->where('is_internal_note', false)->get() : collect();

        return view('livewire.store.support-chat', compact('conversations', 'conversation', 'messages'))
            ->title('پشتیبانی | '.setting('store_name', 'الی گالری'));
    }
}
