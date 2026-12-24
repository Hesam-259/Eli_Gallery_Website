<?php

namespace App\Livewire\Admin;

use App\Models\Campaign;
use App\Models\Cart;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\GiftCard;
use App\Models\GiftCardTransaction;
use App\Models\LoyaltyAccount;
use App\Models\LoyaltyTier;
use App\Models\NewsletterSubscriber;
use App\Models\Product;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\AuditService;
use App\Services\Sms\SmsManager;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.admin')]
#[Title('بازاریابی، تخفیف‌ها و وفاداری')]
class Marketing extends Component
{
    #[Url(except: 'coupons')]
    public string $tab = 'coupons';

    public bool $showForm = false;

    public ?int $editingId = null;

    public array $form = [];

    public string $campaignResult = '';

    public function setTab(string $tab): void
    {
        $this->tab = $tab;
        $this->showForm = false;
        $this->editingId = null;
        $this->campaignResult = '';
        $this->resetErrorBag();
    }

    public function create(): void
    {
        $this->resetErrorBag();
        $this->editingId = null;
        $this->form = match ($this->tab) {
            'coupons' => ['code' => '', 'description' => '', 'type' => 'percent', 'value' => 10, 'min_order_total' => 0, 'max_discount' => '', 'usage_limit' => '', 'per_user_limit' => 1, 'category_id' => '', 'product_id' => '', 'is_automatic' => false, 'is_active' => true, 'starts_at' => '', 'ends_at' => ''],
            'giftcards' => ['code' => '', 'initial_balance' => 500000, 'expires_at' => '', 'recipient_note' => '', 'is_test' => false],
            'campaigns' => ['name' => '', 'channel' => 'in_app', 'segment' => 'all', 'subject' => '', 'body' => ''],
            'tiers' => ['name' => '', 'slug' => '', 'min_points' => 0, 'earning_multiplier' => 1, 'discount_percent' => 0, 'perks' => '', 'is_active' => true, 'sort_order' => 0],
            default => [],
        };
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $this->resetErrorBag();
        $model = match ($this->tab) {
            'coupons' => Coupon::findOrFail($id),
            'giftcards' => GiftCard::findOrFail($id),
            'campaigns' => Campaign::findOrFail($id),
            'tiers' => LoyaltyTier::findOrFail($id),
            default => null,
        };
        $this->editingId = $id;
        $this->form = array_merge($this->form, $model->only(array_keys($this->form)));
        if ($model instanceof Coupon) {
            $this->form['starts_at'] = $model->starts_at?->format('Y-m-d\TH:i') ?? '';
            $this->form['ends_at'] = $model->ends_at?->format('Y-m-d\TH:i') ?? '';
        }
        if ($model instanceof GiftCard) {
            $this->form['expires_at'] = $model->expires_at?->format('Y-m-d') ?? '';
        }
        $this->showForm = true;
    }

    public function save(AuditService $audit): void
    {
        $this->resetErrorBag();
        if ($this->tab === 'coupons') {
            $data = $this->validate([
                'form.code' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9\-_]+$/'],
                'form.description' => ['nullable', 'string', 'max:190'],
                'form.type' => ['required', 'in:percent,fixed'],
                'form.value' => ['required', 'integer', 'min:1', 'max:1000000000'],
                'form.min_order_total' => ['nullable', 'integer', 'min:0'],
                'form.max_discount' => ['nullable', 'integer', 'min:0'],
                'form.usage_limit' => ['nullable', 'integer', 'min:1'],
                'form.per_user_limit' => ['required', 'integer', 'min:1', 'max:1000'],
                'form.starts_at' => ['nullable', 'date'],
                'form.ends_at' => ['nullable', 'date', 'after:form.starts_at'],
            ], ['form.code.regex' => 'کد تخفیف فقط حروف انگلیسی، عدد، خط تیره و زیرخط.', 'form.value.min' => 'مقدار تخفیف باید بیشتر از صفر باشد.']);
            if ($data['form']['type'] === 'percent' && $data['form']['value'] > 100) {
                $this->addError('form.value', 'درصد تخفیف حداکثر ۱۰۰ است.');

                return;
            }
            $code = strtoupper($data['form']['code']);
            $dup = Coupon::whereRaw('UPPER(code) = ?', [$code])->when($this->editingId, fn ($q) => $q->where('id', '!=', $this->editingId))->exists();
            if ($dup) {
                $this->addError('form.code', 'این کد تخفیف قبلا ثبت شده است.');

                return;
            }
            $payload = [
                'code' => $code, 'description' => $data['form']['description'] ?: null, 'type' => $data['form']['type'],
                'value' => (int) $data['form']['value'], 'min_order_total' => (int) ($data['form']['min_order_total'] ?: 0),
                'max_discount' => $data['form']['max_discount'] !== '' && $data['form']['max_discount'] !== null ? (int) $data['form']['max_discount'] : null,
                'usage_limit' => $data['form']['usage_limit'] !== '' && $data['form']['usage_limit'] !== null ? (int) $data['form']['usage_limit'] : null,
                'per_user_limit' => (int) $data['form']['per_user_limit'], 'category_id' => $data['form']['category_id'] ?: null,
                'product_id' => $data['form']['product_id'] ?: null, 'is_automatic' => (bool) $data['form']['is_automatic'],
                'is_active' => (bool) $data['form']['is_active'], 'starts_at' => $data['form']['starts_at'] ?: null, 'ends_at' => $data['form']['ends_at'] ?: null,
            ];
            $coupon = $this->editingId ? Coupon::findOrFail($this->editingId) : new Coupon;
            $coupon->fill($payload)->save();
            $audit->log('coupon.save', 'Coupon', $coupon->id, ['code' => $code]);
        } elseif ($this->tab === 'giftcards') {
            $data = $this->validate([
                'form.code' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9\-_]*$/'],
                'form.initial_balance' => ['required', 'integer', 'min:10000', 'max:1000000000'],
                'form.expires_at' => ['nullable', 'date', 'after:today'],
            ]);
            $code = strtoupper(trim((string) ($data['form']['code'] ?? ''))) ?: 'GIFT-'.strtoupper(Str::random(8));
            if (GiftCard::where('code', $code)->exists()) {
                $this->addError('form.code', 'این کد کارت هدیه قبلا ثبت شده است.');

                return;
            }
            $card = GiftCard::create([
                'code' => $code, 'initial_balance' => (int) $data['form']['initial_balance'], 'balance' => (int) $data['form']['initial_balance'],
                'recipient_note' => $data['form']['recipient_note'] ?: null, 'expires_at' => $data['form']['expires_at'] ?: null,
                'is_active' => true, 'is_test' => (bool) $data['form']['is_test'],
            ]);
            GiftCardTransaction::create(['gift_card_id' => $card->id, 'amount' => $card->initial_balance, 'type' => 'issue', 'reason' => 'صدور کارت هدیه توسط مدیر', 'created_at' => now()]);
            $audit->log('giftcard.issue', 'GiftCard', $card->id, ['code' => $code]);
            $this->dispatch('toast', message: 'کارت هدیه صادر شد: '.$code, type: 'success');
        } elseif ($this->tab === 'campaigns') {
            $data = $this->validate([
                'form.name' => ['required', 'string', 'max:150'],
                'form.channel' => ['required', 'in:in_app,sms,email'],
                'form.segment' => ['required', 'in:all,vip,inactive,abandoned_cart,newsletter'],
                'form.subject' => ['nullable', 'string', 'max:190'],
                'form.body' => ['required', 'string', 'min:5', 'max:5000'],
            ]);
            $payload = ['name' => $data['form']['name'], 'channel' => $data['form']['channel'], 'segment' => $data['form']['segment'], 'subject' => $data['form']['subject'] ?: null, 'body' => $data['form']['body'], 'status' => 'draft'];
            $campaign = $this->editingId ? Campaign::findOrFail($this->editingId) : new Campaign;
            $campaign->fill($payload)->save();
            $audit->log('campaign.save', 'Campaign', $campaign->id);
        } elseif ($this->tab === 'tiers') {
            $data = $this->validate([
                'form.name' => ['required', 'string', 'max:100'],
                'form.slug' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9\-]+$/'],
                'form.min_points' => ['required', 'integer', 'min:0'],
                'form.earning_multiplier' => ['required', 'numeric', 'min:1', 'max:5'],
                'form.discount_percent' => ['required', 'integer', 'min:0', 'max:90'],
                'form.perks' => ['nullable', 'string', 'max:255'],
                'form.sort_order' => ['nullable', 'integer', 'min:0'],
            ]);
            $tier = $this->editingId ? LoyaltyTier::findOrFail($this->editingId) : new LoyaltyTier;
            $tier->fill([
                'name' => $data['form']['name'], 'slug' => $data['form']['slug'], 'min_points' => (int) $data['form']['min_points'],
                'earning_multiplier' => (float) $data['form']['earning_multiplier'], 'discount_percent' => (int) $data['form']['discount_percent'],
                'perks' => $data['form']['perks'] ?: null, 'is_active' => (bool) ($data['form']['is_active'] ?? true), 'sort_order' => (int) ($data['form']['sort_order'] ?? 0),
            ])->save();
            $audit->log('loyalty_tier.save', 'LoyaltyTier', $tier->id);
        }
        $this->showForm = false;
        $this->dispatch('toast', message: 'ذخیره شد.', type: 'success');
    }

    public function toggle(string $model, int $id, AuditService $audit): void
    {
        $record = match ($model) {
            'coupon' => Coupon::findOrFail($id),
            'giftcard' => GiftCard::findOrFail($id),
            'tier' => LoyaltyTier::findOrFail($id),
            default => null,
        };
        if ($record) {
            $record->update(['is_active' => ! $record->is_active]);
            $audit->log($model.'.toggle', class_basename($record), $id, ['is_active' => $record->is_active]);
        }
    }

    public function delete(string $model, int $id, AuditService $audit): void
    {
        if ($model === 'coupon') {
            $coupon = Coupon::findOrFail($id);
            if ($coupon->usages()->exists()) {
                $this->dispatch('toast', message: 'این کد استفاده شده است؛ به جای حذف آن را غیرفعال کنید.', type: 'error');

                return;
            }
            $coupon->delete();
        } elseif ($model === 'tier') {
            $tier = LoyaltyTier::findOrFail($id);
            if (LoyaltyAccount::where('tier_slug', $tier->slug)->exists()) {
                $this->dispatch('toast', message: 'این سطح به مشتریانی اختصاص دارد و حذف نمی‌شود؛ آن را غیرفعال کنید.', type: 'error');

                return;
            }
            $tier->delete();
        }
        $audit->log($model.'.delete', $model, $id);
        $this->dispatch('toast', message: 'حذف شد.');
    }

    public function deleteSubscriber(int $id): void
    {
        NewsletterSubscriber::find($id)?->delete();
        $this->dispatch('toast', message: 'عضویت خبرنامه حذف شد.');
    }

    public function sendCampaign(int $id, SmsManager $sms, AuditService $audit): void
    {
        $campaign = Campaign::findOrFail($id);
        if ($campaign->status === 'sent') {
            $this->campaignResult = 'این کمپین قبلا ارسال شده است.';

            return;
        }
        $recipients = $this->resolveRecipients($campaign->segment);
        $sent = 0;
        $failed = 0;

        foreach ($recipients as $recipient) {
            try {
                if ($campaign->channel === 'in_app' && $recipient['user']) {
                    UserNotification::create(['user_id' => $recipient['user']->id, 'title' => $campaign->subject ?: $campaign->name, 'body' => $campaign->body, 'channel' => 'in_app', 'status' => 'sent']);
                    $sent++;
                } elseif ($campaign->channel === 'sms' && $recipient['mobile']) {
                    $ok = $sms->driver()->send($recipient['mobile'], ($campaign->subject ? $campaign->subject.' - ' : '').$campaign->body);
                    $ok ? $sent++ : $failed++;
                } elseif ($campaign->channel === 'email' && $recipient['email']) {
                    Mail::raw($campaign->body, function ($message) use ($recipient, $campaign) {
                        $message->to($recipient['email'])->subject($campaign->subject ?: $campaign->name);
                    });
                    $sent++;
                } else {
                    $failed++;
                }
            } catch (\Throwable) {
                $failed++;
            }
        }

        $campaign->update([
            'status' => $sent > 0 ? 'sent' : 'failed',
            'recipients_count' => count($recipients), 'sent_count' => $sent, 'sent_at' => now(),
        ]);
        $audit->log('campaign.send', 'Campaign', $id, ['sent' => $sent, 'failed' => $failed, 'recipients' => count($recipients)]);
        $note = $campaign->channel === 'email' && config('mail.default') === 'log'
            ? ' (ایمیل‌ها با درایور log ثبت شدند و واقعا تحویل داده نشدند — تنظیمات SMTP را کامل کنید.)'
            : ($campaign->channel === 'sms' && in_array(config('eli.sms.driver'), ['log', 'array'], true) ? ' (پیامک‌ها با درایور آزمایشی ارسال شدند و به مشتری واقعی نرسیدند — درگاه پیامک را تنظیم کنید.)' : '');
        $this->campaignResult = 'نتیجه ارسال: '.$sent.' موفق، '.$failed.' ناموفق از '.count($recipients).' گیرنده.'.$note;
    }

    /**
     * @return array<int, array{user:?User,mobile:?string,email:?string}>
     */
    private function resolveRecipients(string $segment): array
    {
        if ($segment === 'newsletter') {
            return NewsletterSubscriber::where('is_active', true)->get()->map(fn ($s) => ['user' => null, 'mobile' => null, 'email' => $s->email])->all();
        }
        if ($segment === 'abandoned_cart') {
            $userIds = Cart::where('status', 'active')->whereNotNull('user_id')->where('last_activity_at', '<', now()->subMinutes(60))
                ->whereHas('items')->pluck('user_id')->unique();
            return User::whereIn('id', $userIds)->where('is_active', true)->get()->map(fn ($u) => ['user' => $u, 'mobile' => $u->mobile, 'email' => $u->email])->all();
        }
        $query = User::where('is_admin', false)->where('is_active', true);
        if ($segment === 'vip') {
            $query->whereHas('loyaltyAccount', fn ($q) => $q->whereIn('tier_slug', ['gold', 'vip']));
        }
        if ($segment === 'inactive') {
            $query->whereDoesntHave('orders', fn ($q) => $q->where('created_at', '>=', now()->subDays(60)));
        }

        return $query->get()->map(fn ($u) => ['user' => $u, 'mobile' => $u->mobile, 'email' => $u->email])->all();
    }

    public function render()
    {
        return view('livewire.admin.marketing', [
            'coupons' => Coupon::with('category', 'product')->latest()->get(),
            'giftCards' => GiftCard::latest()->limit(50)->get(),
            'campaigns' => Campaign::latest()->get(),
            'tiers' => LoyaltyTier::orderBy('min_points')->get(),
            'subscribers' => NewsletterSubscriber::latest()->limit(100)->get(),
            'categories' => Category::orderBy('name')->get(),
            'products' => Product::orderBy('name')->get(['id', 'name']),
            'segmentCounts' => [
                'all' => User::where('is_admin', false)->where('is_active', true)->count(),
                'vip' => User::where('is_admin', false)->whereHas('loyaltyAccount', fn ($q) => $q->whereIn('tier_slug', ['gold', 'vip']))->count(),
                'inactive' => User::where('is_admin', false)->whereDoesntHave('orders', fn ($q) => $q->where('created_at', '>=', now()->subDays(60)))->count(),
                'abandoned_cart' => Cart::where('status', 'active')->whereNotNull('user_id')->where('last_activity_at', '<', now()->subMinutes(60))->whereHas('items')->distinct('user_id')->count('user_id'),
                'newsletter' => NewsletterSubscriber::where('is_active', true)->count(),
            ],
        ]);
    }
}
