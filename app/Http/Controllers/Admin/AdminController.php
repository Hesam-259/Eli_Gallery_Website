<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\Request;

class AdminController extends Controller
{
    public function invoice(Request $request, Order $order)
    {
        $order->load('items', 'user', 'events');

        return view('admin.invoice', compact('order'));
    }
}
