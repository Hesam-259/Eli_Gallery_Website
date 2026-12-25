<?php

namespace App\Services;

use App\Models\Campaign;
use App\Models\Cart;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Streams campaign recipients in small chunks. Callers never hold the whole
 * audience (or all recipient rows) in memory, so large shops stay within
 * shared-hosting memory limits.
 */
class CampaignAudience
{
    /**
     * Call $callback with an array of recipient descriptors for each chunk.
     *
     * @param  callable(array<int, array{key:string,user_id:?int,name:?string,mobile:?string,email:?string}>): void  $callback
     */
    public function eachChunk(Campaign $campaign, int $size, callable $callback): int
    {
        $segment = $campaign->segment;
        $channel = $campaign->channel;
        $total = 0;

        if ($channel === 'email') {
            if ($segment === 'newsletter' || $segment === 'all') {
                NewsletterSubscriber::where('is_active', true)->where('status', 'active')
                    ->orderBy('id')
                    ->chunkById($size, function ($rows) use ($callback, &$total) {
                        $mapped = [];
                        foreach ($rows as $s) {
                            $mapped[] = [
                                'key' => 'email:'.mb_strtolower($s->email),
                                'user_id' => null, 'name' => null, 'mobile' => null,
                                'email' => $s->email,
                            ];
                        }
                        $total += count($mapped);
                        $callback($mapped);
                    });

                return $total;
            }

            // Segment + email: walk matching users in chunks and fetch their
            // active newsletter rows per chunk.
            $this->segmentUsers($segment)->orderBy('id')->chunkById($size, function ($users) use ($callback, &$total) {
                $emails = $users->pluck('email')->filter()->map(fn ($e) => mb_strtolower((string) $e))->unique()->values()->all();
                if ($emails === []) {
                    return;
                }
                $subs = NewsletterSubscriber::where('is_active', true)->where('status', 'active')
                    ->whereIn(DB::raw('LOWER(email)'), $emails)->get();
                $mapped = [];
                foreach ($subs as $s) {
                    $mapped[] = [
                        'key' => 'email:'.mb_strtolower($s->email),
                        'user_id' => null, 'name' => null, 'mobile' => null,
                        'email' => $s->email,
                    ];
                }
                if ($mapped !== []) {
                    $total += count($mapped);
                    $callback($mapped);
                }
            });

            return $total;
        }

        if ($segment === 'newsletter') {
            return 0;
        }

        $query = $this->segmentUsers($segment);
        if ($channel === 'sms') {
            $query->whereHas('profile', fn ($p) => $p->where('marketing_opt_in', true));
        }
        $query->with('profile:id,user_id,marketing_opt_in');

        $query->orderBy('id')->chunkById($size, function ($users) use ($callback, $channel, &$total) {
            $mapped = [];
            foreach ($users as $user) {
                if ($channel === 'sms') {
                    if (blank($user->mobile)) {
                        continue;
                    }
                    $mapped[] = [
                        'key' => 'sms:'.$user->mobile, 'user_id' => $user->id, 'name' => $user->name,
                        'mobile' => $user->mobile, 'email' => null,
                    ];
                } else {
                    $mapped[] = [
                        'key' => 'user:'.$user->id, 'user_id' => $user->id, 'name' => $user->name,
                        'mobile' => null, 'email' => null,
                    ];
                }
            }
            if ($mapped !== []) {
                $total += count($mapped);
                $callback($mapped);
            }
        });

        return $total;
    }

    private function segmentUsers(string $segment): Builder
    {
        $query = User::where('is_admin', false)->where('is_active', true);
        if ($segment === 'vip') {
            // Purchasing customers (real paid orders) without any loyalty tier dependency.
            $query->whereHas('orders', fn ($q) => $q->where('is_test_transaction', false)
                ->where('payment_status', 'paid')->whereNotIn('status', ['refunded', 'cancelled']));
        }
        if ($segment === 'inactive') {
            $query->whereDoesntHave('orders', fn ($q) => $q->where('created_at', '>=', now()->subDays(60)));
        }
        if ($segment === 'abandoned_cart') {
            $userIds = Cart::where('status', 'active')->whereNotNull('user_id')
                ->where('last_activity_at', '<', now()->subMinutes(60))->whereHas('items')->pluck('user_id')->unique();
            $query->whereIn('id', $userIds);
        }

        return $query;
    }
}
