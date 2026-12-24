<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserNotification;
use App\Services\Sms\SmsManager;

class NotificationService
{
    public function __construct(private SmsManager $sms, private AuditService $audit) {}

    /**
     * Create an in-app notification and optionally try SMS delivery.
     * Delivery is only reported as "sent" when the provider accepted it.
     */
    public function notify(User $user, string $title, string $body, ?string $link = null, array $channels = ['in_app']): UserNotification
    {
        $record = UserNotification::create([
            'user_id' => $user->id, 'title' => $title, 'body' => $body, 'link' => $link,
            'channel' => 'in_app', 'status' => 'sent',
        ]);

        if (in_array('sms', $channels, true) && $user->mobile) {
            try {
                $result = $this->sms->driver()->send($user->mobile, $title.' - '.strip_tags($body));
                $status = match (true) {
                    $result->isAccepted() => 'sent',
                    $result->isUncertain() => 'uncertain',
                    default => 'failed',
                };
            } catch (\Throwable) {
                $status = 'uncertain';
            }
            UserNotification::create([
                'user_id' => $user->id, 'title' => $title, 'body' => 'پیامک', 'link' => $link,
                'channel' => 'sms', 'status' => $status,
            ]);
        }

        return $record;
    }

    public function notifyAdmins(string $title, string $body): void
    {
        $admins = User::where('is_admin', true)->where('is_active', true)->get();
        foreach ($admins as $admin) {
            UserNotification::create([
                'user_id' => $admin->id, 'title' => $title, 'body' => $body,
                'channel' => 'admin', 'status' => 'sent',
            ]);
        }
    }
}
