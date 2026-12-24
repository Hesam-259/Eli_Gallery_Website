<?php

namespace App\Livewire\Store;

use App\Models\Address;
use App\Models\ShippingMethod;
use App\Services\CartService;
use App\Services\LoyaltyService;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\ShippingService;
use App\Support\Persian;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.store')]
class Checkout extends Component
{
    public int $step = 1;

    public string $name = '';

    public string $note = '';

    public ?int $selectedAddressId = null;

    public bool $newAddress = false;

    public array $address = [
        'title' => 'خانه', 'receiver_name' => '', 'receiver_mobile' => '', 'province' => 'تهران',
        'city' => '', 'postal_code' => '', 'address' => '', 'plate' => '', 'unit' => '',
    ];

    public ?int $shippingMethodId = null;

    public int $redeemPoints = 0;

    public string $paymentMethod = 'fake';

    public function mount(CartService $cart): void
    {
        $user = auth()->user();
        $this->name = $user->name ?: trim(($user->profile?->first_name ?? '').' '.($user->profile?->last_name ?? ''));
        $default = $user->addresses()->orderByDesc('is_default')->orderBy('id')->first();
        if ($default) {
            $this->selectedAddressId = $default->id;
            $this->address['province'] = $default->province;
            $this->address['city'] = $default->city;
            $this->address['receiver_name'] = $default->receiver_name;
            $this->address['receiver_mobile'] = $default->receiver_mobile;
        } else {
            $this->newAddress = true;
            $this->address['receiver_mobile'] = $user->mobile;
            $this->address['receiver_name'] = $this->name;
        }
    }

    public function updatedSelectedAddressId(): void
    {
        $address = Address::where('user_id', auth()->id())->find($this->selectedAddressId);
        if ($address) {
            $this->address['province'] = $address->province;
            $this->address['city'] = $address->city;
            $this->shippingMethodId = null;
        }
    }

    public function goToStep(int $step): void
    {
        if ($step < $this->step) {
            $this->step = max(1, $step);
        }
    }

    public function nextStep(CartService $cart, ShippingService $shipping): void
    {
        $this->resetErrorBag();
        if ($this->step === 1) {
            $data = $this->validate(['name' => ['required', 'string', 'min:3', 'max:100']], ['name.required' => 'نام و نام خانوادگی را وارد کنید.']);
            $user = auth()->user();
            $user->update(['name' => $data['name']]);
            $this->step = 2;
        } elseif ($this->step === 2) {
            if ($this->newAddress) {
                $data = $this->validate([
                    'address.title' => ['required', 'string', 'max:60'],
                    'address.receiver_name' => ['required', 'string', 'max:100'],
                    'address.receiver_mobile' => ['required', 'string', 'max:20'],
                    'address.province' => ['required', 'string', 'max:80'],
                    'address.city' => ['required', 'string', 'max:80'],
                    'address.postal_code' => ['nullable', 'string', 'max:12'],
                    'address.address' => ['required', 'string', 'min:10', 'max:500'],
                    'address.plate' => ['nullable', 'string', 'max:20'],
                    'address.unit' => ['nullable', 'string', 'max:20'],
                ]);
                if (! Persian::mobile($data['address']['receiver_mobile'])) {
                    $this->addError('address.receiver_mobile', 'شماره موبایل گیرنده معتبر نیست.');

                    return;
                }
                $data['address']['receiver_mobile'] = Persian::mobile($data['address']['receiver_mobile']);
                $address = auth()->user()->addresses()->create($data['address'] + ['is_default' => auth()->user()->addresses()->count() === 0]);
                $this->selectedAddressId = $address->id;
                $this->newAddress = false;
            } else {
                $address = Address::where('user_id', auth()->id())->find($this->selectedAddressId);
                if (! $address) {
                    $this->addError('selectedAddressId', 'لطفا یک نشانی انتخاب کنید یا نشانی جدید اضافه کنید.');

                    return;
                }
            }
            $this->step = 3;
        } elseif ($this->step === 3) {
            $this->validate(['shippingMethodId' => ['required', 'integer']], ['shippingMethodId.required' => 'روش ارسال را انتخاب کنید.']);
            $method = ShippingMethod::find($this->shippingMethodId);
            if (! $method || ! $method->is_active) {
                $this->addError('shippingMethodId', 'روش ارسال انتخاب‌شده در دسترس نیست.');

                return;
            }
            $address = $this->newAddress ? null : Address::where('user_id', auth()->id())->find($this->selectedAddressId);
            $province = $this->newAddress ? ($this->address['province'] ?? null) : $address?->province;
            if (! $this->newAddress && ! $address) {
                $this->addError('selectedAddressId', 'لطفا یک نشانی انتخاب کنید.');
                $this->step = 2;

                return;
            }
            $totals = $cart->totals($method, 0);
            try {
                $shipping->assertEligible($method, $province, (int) $totals['subtotal'], (int) $totals['quantity']);
            } catch (ValidationException $e) {
                $this->addError('shippingMethodId', collect($e->errors())->flatten()->first());

                return;
            }
            $this->redeemPoints = max(0, $this->redeemPoints);
            $this->step = 4;
        }
    }

    public function previousStep(): void
    {
        $this->step = max(1, $this->step - 1);
        $this->resetErrorBag();
    }

    public function placeOrder(CartService $cart, OrderService $orders, PaymentService $payments, LoyaltyService $loyalty): void
    {
        $this->resetErrorBag();
        $user = auth()->user();
        $address = Address::where('user_id', $user->id)->find($this->selectedAddressId);
        if (! $address) {
            $this->step = 2;
            $this->addError('selectedAddressId', 'نشانی ارسال یافت نشد.');

            return;
        }
        $method = ShippingMethod::find($this->shippingMethodId);
        if (! $method) {
            $this->step = 3;
            $this->addError('shippingMethodId', 'روش ارسال را انتخاب کنید.');

            return;
        }
        $cartModel = $cart->cart();
        if (! $cartModel || $cartModel->items()->count() === 0) {
            $this->dispatch('toast', message: 'سبد خرید شما خالی است.', type: 'error');

            return;
        }

        // Clamp redeem points to the server-side maximum before placing the order.
        $totals = $cart->totals($method, 0);
        $max = $loyalty->maxRedeemable($user, $totals['before_loyalty']);
        $points = min(max(0, $this->redeemPoints), $max['points']);

        try {
            $order = $orders->placeOrder($cartModel, $address->toSnapshot(), $method, $user, $points, $this->note ?: null);
            $attempt = $payments->start($order);
            $this->dispatch('cart-updated');
            $this->redirectRoute('payment.test', ['attempt' => $attempt->reference], navigate: false);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $messages) {
                if ($key === 'shipping') {
                    $this->step = 3;
                    $this->addError('shippingMethodId', $messages[0] ?? 'خطا');
                } elseif ($key === 'address') {
                    $this->step = 2;
                    $this->addError('selectedAddressId', $messages[0] ?? 'خطا');
                } else {
                    $this->addError($key, $messages[0] ?? 'خطا');
                }
            }
            $this->dispatch('toast', message: collect($e->errors())->flatten()->first() ?? 'ثبت سفارش ناموفق بود.', type: 'error');
            if ($e->errors() && array_key_exists('cart', $e->errors())) {
                $this->redirectRoute('cart.show', navigate: false);
            }
        }
    }

    public static function provinces(): array
    {
        return ['آذربایجان شرقی', 'آذربایجان غربی', 'اردبیل', 'اصفهان', 'البرز', 'ایلام', 'بوشهر', 'تهران', 'چهارمحال و بختیاری', 'خراسان جنوبی', 'خراسان رضوی', 'خراسان شمالی', 'خوزستان', 'زنجان', 'سمنان', 'سیستان و بلوچستان', 'فارس', 'قزوین', 'قم', 'کردستان', 'کرمان', 'کرمانشاه', 'کهگیلویه و بویراحمد', 'گلستان', 'گیلان', 'لرستان', 'مازندران', 'مرکزی', 'هرمزگان', 'همدان', 'یزد'];
    }

    public function render(CartService $cart, ShippingService $shipping, LoyaltyService $loyalty)
    {
        $user = auth()->user();
        $method = $this->shippingMethodId ? ShippingMethod::find($this->shippingMethodId) : null;
        $totals = $cart->totals($method, 0);
        $province = $this->address['province'] ?? null;
        $options = $shipping->options($province, $totals['subtotal'], $totals['quantity']);
        $addresses = $user->addresses()->orderByDesc('is_default')->get();
        $maxRedeem = $loyalty->maxRedeemable($user, max(0, $totals['before_loyalty']));
        $pointsBalance = $loyalty->realBalance($user);
        $provinces = self::provinces();
        $preview = $cart->totals($method, min($this->redeemPoints, $maxRedeem['points']));

        return view('livewire.store.checkout', compact('totals', 'options', 'addresses', 'maxRedeem', 'pointsBalance', 'provinces', 'preview', 'method'))
            ->title('تسویه حساب | '.setting('store_name', 'الی گالری'));
    }
}
