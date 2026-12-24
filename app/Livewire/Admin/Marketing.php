<?php

namespace App\Livewire\Admin;

use App\Jobs\ProcessCampaignRecipients;
use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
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
use App\Services\AuditService;
use App\Services\Sms\SmsManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.admin')]
#[Title('بازاریابی، تخفیف‌ها و وفاداری')]
class Marketing extends Component
{
    use AuthorizesAdmin;

    #[Url(except: 'coupons')]
    public string $tab = 'coupons';

    public bool $showForm = false;

    public ?int $editingId = null;

    public array $form = [];

    public string $campaignResult = '';

    public function setTab(string $tab): void
    {
        $this->authorizeAdmin('marketing.manage');
        $this->tab = $tab;
        $this->showForm = false;
        $this->editingId = null;
        $this->campaignResult = '';
        $this->resetErrorBag();
    }

    private function formTemplate(string $tab): array
    {
        return match ($tab) {
            'coupons' => [
                'code' => '', 'description' => '', 'type' => 'percent', 'value' => 10, 'min_order_total' => 0,
                'max_discount' => '', 'usage_limit' => '', 'per_user_limit' => 1, 'category_id' => '',
                'product_id' => '', 'is_automatic' => false, 'is_active' => true, 'starts_at' => '', 'ends_at' => '',
            ],
            'giftcards' => [
                'code' => '', 'initial_balance' => 500000, 'expires_at' => '', 'recipient_note' => '',
                'is_test' => false, 'is_active' => true,
            ],
            'campaigns' => ['name' => '', 'channel' => 'in_app', 'segment' => 'all', 'subject' => '', 'body' => ''],
            'tiers' => [
                'name' => '', 'slug' => '', 'min_points' => 0, 'earning_multiplier' => 1,
                'discount_percent' => 0, 'perks' => '', 'is_active' => true, 'sort_order' => 0,
            ],
            default => [],
        };
    }

    public function create(): void
    {
        $this->authorizeAdmin('marketing.manage');
        $this->resetErrorBag();
        $this->editingId = null;
        $this->form = $this->formTemplate($this->tab);
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $this->authorizeAdmin('marketing.manage');
        $this->resetErrorBag();
        $this->form = $this->formTemplate($this->tab);
        $model = match ($this->tab) {
            'coupons' => Coupon::findOrFail($id),
            'giftcards' => GiftCard::findOrFail($id),
            'campaigns' => Campaign::findOrFail($id),
            'tiers' => LoyaltyTier::findOrFail($id),
            default => null,
        };
        $this->editingId = $id;
        if ($model) {
            $this->form = array_merge($this->form, $model->only(array_keys($this->form)));
        }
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
        $this->authorizeAdmin('marketing.manage');
        $this->resetErrorBag();
        if ($this->tab === 'coupons') {
            $rules = [
                'form.code' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9\-_]+$/'],
                'form.description' => ['nullable', 'string', 'max:190'],
                'form.type' => ['required', 'in:percent,fixed'],
                'form.value' => ['required', 'integer', 'min:1', 'max:1000000000'],
                'form.min_order_total' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
                'form.max_discount' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
                'form.usage_limit' => ['nullable', 'integer', 'min:1', 'max:100000000'],
                'form.per_user_limit' => ['required', 'integer', 'min:1', 'max:1000'],
                'form.category_id' => ['nullable', 'integer', 'exists:categories,id'],
                'form.product_id' => ['nullable', 'integer', 'exists:products,id'],
                'form.is_automatic' => ['boolean'],
                'form.is_active' => ['boolean'],
                'form.starts_at' => ['nullable', 'date'],
                'form.ends_at' => array_merge(['nullable', 'date'], ! empty($this->form['starts_at']) ? ['after:form.starts_at'] : []),
            ];
            $validated = $this->validate($rules, [
                'form.code.regex' => 'کد تخفیف فقط حروف انگلیسی، عدد، خط تیره و زیرخط.',
                'form.value.min' => 'مقدار تخفیف باید بیشتر از صفر باشد.',
            ]);
            $form = $validated['form'];
            if ($form['type'] === 'percent' && (int) $form['value'] > 100) {
                $this->addError('form.value', 'درصد تخفیف حداکثر ۱۰۰ است.');

                return;
            }
            $code = strtoupper($form['code']);
            $dup = Coupon::whereRaw('UPPER(code) = ?', [$code])->when($this->editingId, fn ($q) => $q->where('id', '!=', $this->editingId))->exists();
            if ($dup) {
                $this->addError('form.code', 'این کد تخفیف قبلا ثبت شده است.');

                return;
            }
            $payload = [
                'code' => $code, 'description' => ($form['description'] ?? '') ?: null, 'type' => $form['type'],
                'value' => (int) $form['value'], 'min_order_total' => (int) (($form['min_order_total'] ?? 0) ?: 0),
                'max_discount' => ($form['max_discount'] ?? '') !== '' && ($form['max_discount'] ?? null) !== null ? (int) $form['max_discount'] : null,
                'usage_limit' => ($form['usage_limit'] ?? '') !== '' && ($form['usage_limit'] ?? null) !== null ? (int) $form['usage_limit'] : null,
                'per_user_limit' => (int) $form['per_user_limit'],
                'category_id' => ($form['category_id'] ?? null) ?: null,
                'product_id' => ($form['product_id'] ?? null) ?: null,
                'is_automatic' => (bool) ($form['is_automatic'] ?? false),
                'is_active' => (bool) ($form['is_active'] ?? false),
                'starts_at' => ($form['starts_at'] ?? null) ?: null,
                'ends_at' => ($form['ends_at'] ?? null) ?: null,
            ];
            // Note: used_count is intentionally never written from the form.
            $coupon = $this->editingId ? Coupon::findOrFail($this->editingId) : new Coupon;
            $coupon->fill($payload)->save();
            $audit->log('coupon.save', 'Coupon', $coupon->id, ['code' => $code]);
        } elseif ($this->tab === 'giftcards') {
            $validated = $this->validate([
                'form.code' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9\-_]*$/'],
                'form.initial_balance' => ['required', 'integer', 'min:10000', 'max:1000000000'],
                'form.expires_at' => ['nullable', 'date', 'after:today'],
                'form.recipient_note' => ['nullable', 'string', 'max:500'],
                'form.is_test' => ['boolean'],
                'form.is_active' => ['boolean'],
            ]);
            $form = $validated['form'];
            if ($this->editingId) {
                // Editing an existing gift card must never issue a second card or reset its balance.
                $card = GiftCard::findOrFail($this->editingId);
                $card->update([
                    'recipient_note' => ($form['recipient_note'] ?? '') ?: null,
                    'expires_at' => ($form['expires_at'] ?? null) ?: null,
                    'is_active' => (bool) ($form['is_active'] ?? $card->is_active),
                    'is_test' => (bool) ($form['is_test'] ?? $card->is_test),
                ]);
                $audit->log('giftcard.update', 'GiftCard', $card->id, ['code' => $card->code]);
                $this->dispatch('toast', message: 'کارت هدیه ویرایش شد.', type: 'success');
            } else {
                $code = strtoupper(trim((string) ($form['code'] ?? ''))) ?: 'GIFT-'.strtoupper(Str::random(8));
                if (GiftCard::where('code', $code)->exists()) {
                    $this->addError('form.code', 'این کد کارت هدیه قبلا ثبت شده است.');

                    return;
                }
                $card = DB::transaction(function () use ($code, $form) {
                    $initial = (int) $form['initial_balance'];
                    $card = GiftCard::create([
                        'code' => $code, 'initial_balance' => $initial, 'balance' => $initial,
                        'recipient_note' => ($form['recipient_note'] ?? '') ?: null,
                        'expires_at' => ($form['expires_at'] ?? null) ?: null,
                        'is_active' => (bool) ($form['is_active'] ?? true),
                        'is_test' => (bool) ($form['is_test'] ?? false),
                    ]);
                    GiftCardTransaction::create([
                        'gift_card_id' => $card->id, 'amount' => $initial, 'type' => 'issue', 'is_test' => $card->is_test,
                        'reason' => 'صدور کارت هدیه توسط مدیر', 'created_at' => now(),
                    ]);

                    return $card;
                });
                $audit->log('giftcard.issue', 'GiftCard', $card->id, ['code' => $code]);
                $this->dispatch('toast', message: 'کارت هدیه صادر شد: '.$code, type: 'success');
            }
        } elseif ($this->tab === 'campaigns') {
            $validated = $this->validate([
                'form.name' => ['required', 'string', 'max:150'],
                'form.channel' => ['required', 'in:in_app,sms,email'],
                'form.segment' => ['required', 'in:all,vip,inactive,abandoned_cart,newsletter'],
                'form.subject' => ['nullable', 'string', 'max:190'],
                'form.body' => ['required', 'string', 'min:5', 'max:5000'],
            ]);
            $form = $validated['form'];
            if ($this->editingId) {
                $existing = Campaign::findOrFail($this->editingId);
                if (in_array($existing->status, ['queued', 'processing', 'sent'], true)) {
                    $this->addError('form.name', 'کمپین ارسال‌شده یا در حال ارسال قابل ویرایش نیست.');

                    return;
                }
                $payload = [
                    'name' => $form['name'], 'channel' => $form['channel'], 'segment' => $form['segment'],
                    'subject' => ($form['subject'] ?? '') ?: null, 'body' => $form['body'],
                ];
                $campaign = $existing;
            } else {
                $payload = [
                    'name' => $form['name'], 'channel' => $form['channel'], 'segment' => $form['segment'],
                    'subject' => ($form['subject'] ?? '') ?: null, 'body' => $form['body'], 'status' => 'draft',
                ];
                $campaign = new Campaign;
            }
            $campaign->fill($payload)->save();
            $audit->log('campaign.save', 'Campaign', $campaign->id);
        } elseif ($this->tab === 'tiers') {
            $validated = $this->validate([
                'form.name' => ['required', 'string', 'max:100'],
                'form.slug' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9\-]+$/'],
                'form.min_points' => ['required', 'integer', 'min:0', 'max:100000000'],
                'form.earning_multiplier' => ['required', 'numeric', 'min:1', 'max:5'],
                'form.discount_percent' => ['required', 'integer', 'min:0', 'max:90'],
                'form.perks' => ['nullable', 'string', 'max:255'],
                'form.is_active' => ['boolean'],
                'form.sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            ]);
            $form = $validated['form'];
            $dup = LoyaltyTier::where('slug', $form['slug'])->when($this->editingId, fn ($q) => $q->where('id', '!=', $this->editingId))->exists();
            if ($dup) {
                $this->addError('form.slug', 'این شناسه قبلا برای سطح دیگری ثبت شده است.');

                return;
            }
            $tier = $this->editingId ? LoyaltyTier::findOrFail($this->editingId) : new LoyaltyTier;
            $tier->fill([
                'name' => $form['name'], 'slug' => $form['slug'], 'min_points' => (int) $form['min_points'],
                'earning_multiplier' => (float) $form['earning_multiplier'], 'discount_percent' => (int) $form['discount_percent'],
                'perks' => ($form['perks'] ?? '') ?: null,
                'is_active' => (bool) ($form['is_active'] ?? false),
                'sort_order' => (int) ($form['sort_order'] ?? 0),
            ])->save();
            $audit->log('loyalty_tier.save', 'LoyaltyTier', $tier->id);
        }
        $this->showForm = false;
        $this->dispatch('toast', message: 'ذخیره شد.', type: 'success');
    }

    public function toggle(string $model, int $id, AuditService $audit): void
    {
        $this->authorizeAdmin('marketing.manage');
        $record = match ($model) {
            'coupon' => Coupon::findOrFail($id),
            'giftcard' => GiftCard::findOrFail($id),
            'tier' => LoyaltyTier::findOrFail($id),
            default => null,
        };
        if ($record) {
            $record->update(['is_active' => ! $record->is_active]);
            $audit->log($model.'.toggle', class_basename($record), $id, ['is_active' => $record->is_active]);
            $this->dispatch('toast', message: 'وضعیت به‌روزرسانی شد.', type: 'success');
        }
    }

    public function delete(string $model, int $id, AuditService $audit): void
    {
        $this->authorizeAdmin('marketing.manage');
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
        } else {
            return;
        }
        $audit->log($model.'.delete', $model, $id);
        $this->dispatch('toast', message: 'حذف شد.');
    }

    public function deleteSubscriber(int $id): void
    {
        $this->authorizeAdmin('marketing.manage');
        NewsletterSubscriber::find($id)?->delete();
        $this->dispatch('toast', message: 'عضویت خبرنامه حذف شد.');
    }

    public function sendCampaign(int $id, SmsManager $sms, AuditService $audit): void
    {
        $this->authorizeAdmin('marketing.manage');
        $campaign = Campaign::findOrFail($id);
        $already = null;
        $noRecipients = false;

        DB::transaction(function () use ($campaign, &$already, &$noRecipients) {
            // Row lock serialises concurrent send clicks so only one queue job is
            // created per campaign state transition.
            $locked = Campaign::whereKey($campaign->id)->lockForUpdate()->firstOrFail();
            if (in_array($locked->status, ['sent', 'queued', 'processing'], true)) {
                $already = $locked->status === 'sent'
                    ? 'این کمپین قبلا ارسال شده است.'
                    : 'این کمپین در حال ارسال است؛ لطفا منتظر بمانید.';

                return;
            }

            $recipients = $this->resolveRecipients($locked);
            if (empty($recipients)) {
                $locked->update([
                    'status' => 'failed', 'recipients_count' => 0, 'sent_count' => 0,
                    'logged_count' => 0, 'failed_count' => 0, 'uncertain_count' => 0, 'sent_at' => now(),
                ]);
                $noRecipients = true;

                return;
            }

            foreach ($recipients as $r) {
                $row = CampaignRecipient::firstOrCreate(
                    ['campaign_id' => $locked->id, 'recipient_key' => $r['key']],
                    [
                        'user_id' => $r['user_id'] ?? null,
                        'name' => $r['name'] ?? null,
                        'mobile' => $r['mobile'] ?? null,
                        'email' => $r['email'] ?? null,
                        'unsubscribe_token' => $r['token'] ?? null,
                        'channel' => $locked->channel,
                        'status' => 'pending',
                    ]
                );
                // Retry only permanent failures; delivered/logged/uncertain rows are never resent.
                if ($row->wasRecentlyCreated === false && $row->status === 'failed') {
                    $row->update([
                        'status' => 'pending', 'error' => null, 'attempts' => 0,
                        'claimed_at' => null, 'claimed_by' => null,
                    ]);
                }
            }
            $locked->update([
                'status' => 'queued',
                'recipients_count' => CampaignRecipient::where('campaign_id', $locked->id)->count(),
                'sent_count' => 0,
                'failed_count' => 0,
                'logged_count' => 0,
                'uncertain_count' => 0,
                'sent_at' => null,
            ]);
        });

        if ($already !== null) {
            $this->campaignResult = $already;

            return;
        }
        if ($noRecipients) {
            $this->campaignResult = 'هیچ گیرنده واجد شرایطی (با رضایت بازاریابی) برای این کمپین یافت نشد.';

            return;
        }

        ProcessCampaignRecipients::dispatch($campaign->id);

        $fresh = $campaign->fresh();
        $audit->log('campaign.send', 'Campaign', $id, [
            'status' => $fresh->status, 'recipients' => $fresh->recipients_count,
            'sent' => $fresh->sent_count, 'logged' => $fresh->logged_count,
            'failed' => $fresh->failed_count, 'uncertain' => $fresh->uncertain_count,
        ]);
        $note = '';
        if ($fresh->logged_count > 0) {
            $note = ' ('.$fresh->logged_count.' مورد فقط در لاگ ثبت شد و واقعا تحویل داده نشد؛ درگاه پیامک/SMTP را تنظیم کنید.)';
        }
        if ($fresh->uncertain_count > 0) {
            $note .= ' ('.$fresh->uncertain_count.' مورد به دلیل قطع کارگر نامشخص است و دوباره ارسال نشد.)';
        }
        if (in_array($fresh->status, ['queued', 'processing'], true)) {
            $this->campaignResult = 'کمپین در صف ارسال قرار گرفت ('.$fresh->recipients_count.' گیرنده). نتیجه نهایی پس از پردازش صف نمایش داده می‌شود.';
        } else {
            $this->campaignResult = 'نتیجه ارسال: '.$fresh->sent_count.' موفق/تاییدشده، '.$fresh->logged_count.' فقط ثبت در لاگ، '.$fresh->failed_count.' ناموفق، '.$fresh->uncertain_count.' نامشخص از '.$fresh->recipients_count.' گیرنده.'.$note;
        }
    }

    /**
     * Build consent-aware recipient list.
     *  - email: only active newsletter subscribers (promotional consent)
     *  - sms: only customers with explicit marketing_opt_in consent
     *  - in_app: active customers of the selected segment
     *
     * @return array<int, array{key:string,user_id:?int,name:?string,mobile:?string,email:?string,token:?string}>
     */
    private function resolveRecipients(Campaign $campaign): array
    {
        $segment = $campaign->segment;
        $channel = $campaign->channel;

        if ($channel === 'email') {
            $query = NewsletterSubscriber::where('is_active', true);
            if ($segment !== 'newsletter' && $segment !== 'all') {
                $emails = $this->segmentUsers($segment)->pluck('email')->filter()->map(fn ($e) => mb_strtolower($e))->all();
                if (empty($emails)) {
                    return [];
                }
                $query->whereIn(DB::raw('LOWER(email)'), $emails);
            }

            return $query->get()->map(fn ($s) => [
                'key' => 'email:'.mb_strtolower($s->email),
                'user_id' => null, 'name' => null, 'mobile' => null,
                'email' => $s->email, 'token' => $s->token,
            ])->unique('key')->values()->all();
        }

        if ($segment === 'newsletter') {
            return [];
        }

        $query = $this->segmentUsers($segment);
        if ($channel === 'sms') {
            $query->whereHas('profile', fn ($p) => $p->where('marketing_opt_in', true));
        }

        $out = [];
        foreach ($query->get() as $user) {
            if ($channel === 'sms') {
                if (blank($user->mobile)) {
                    continue;
                }
                $out[] = ['key' => 'sms:'.$user->mobile, 'user_id' => $user->id, 'name' => $user->name, 'mobile' => $user->mobile, 'email' => null, 'token' => null];
            } else {
                $out[] = ['key' => 'user:'.$user->id, 'user_id' => $user->id, 'name' => $user->name, 'mobile' => null, 'email' => null, 'token' => null];
            }
        }

        return $out;
    }

    private function segmentUsers(string $segment)
    {
        $query = User::where('is_admin', false)->where('is_active', true);
        if ($segment === 'vip') {
            $query->whereHas('loyaltyAccount', fn ($q) => $q->whereIn('tier_slug', ['gold', 'vip']));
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
