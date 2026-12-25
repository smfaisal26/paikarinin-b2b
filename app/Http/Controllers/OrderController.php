<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('orders.index', [
            'orders' => $user->orders()->latest('id')->paginate(15),
            'due' => $user->outstandingDue(),
            'user' => $user,
        ]);
    }

    public function show(Request $request, Order $order): View
    {
        $this->authorizeView($request, $order);

        return view('orders.show', ['order' => $order->load(['items', 'payments'])]);
    }

    public function invoice(Request $request, Order $order): View
    {
        $this->authorizeView($request, $order);

        return view('orders.invoice', [
            'order' => $order->load(['items', 'customer', 'payments']),
            'previousDue' => $order->isCancelled() ? 0.0 : $order->previousDue(),
        ]);
    }

    private function authorizeView(Request $request, Order $order): void
    {
        $user = $request->user();
        abort_unless($user->isBackoffice() || $order->customer_id === $user->id, 404);
    }
}
