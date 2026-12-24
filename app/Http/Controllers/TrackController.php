<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\Request;

class TrackController extends Controller
{
    public function index()
    {
        return $this->layout('store.track', ['order' => null], ['title' => 'رهگیری سفارش | '.setting('store_name', 'الی گالری')]);
    }

    public function lookup(Request $request)
    {
        $data = $request->validate([
            'order_number' => ['required', 'string', 'max:40'],
            'mobile' => ['required', 'string', 'max:20'],
        ]);
        $mobile = \App\Support\Persian::mobile($data['mobile']);
        $number = \App\Support\Persian::toLatinDigits(strtoupper(trim($data['order_number'])));

        $order = null;
        if ($mobile) {
            $order = Order::where('order_number', $number)->whereHas('user', fn ($q) => $q->where('mobile', $mobile))
                ->with(['events' => fn ($q) => $q->where('is_customer_visible', true), 'items'])->first();
        }
        if (! $order) {
            return back()->withInput()->withErrors(['order_number' => 'سفارشی با این شماره و شماره موبایل یافت نشد.']);
        }

        return $this->layout('store.track', compact('order'), ['title' => 'رهگیری سفارش | '.setting('store_name', 'الی گالری')]);
    }
}
