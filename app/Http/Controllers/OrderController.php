<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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

    /**
     * Public to anyone holding the order's share key. Without a valid key, staff and the order's own
     * customer are sent to the shareable link, so what they copy from the address bar works for others.
     */
    public function invoice(Request $request, Order $order): Response|RedirectResponse
    {
        $key = $request->query('k');

        if (! is_string($key) || ! hash_equals($order->invoiceKey(), $key)) {
            if (! $request->user()) {
                throw new AuthenticationException;
            }
            $this->authorizeView($request, $order);

            return redirect()->to($order->invoiceUrl());
        }

        return response()->view('orders.invoice', [
            'order' => $order->load(['items', 'customer', 'payments']),
            'previousDue' => $order->isCancelled() ? 0.0 : $order->previousDue(),
        ])->withHeaders(['X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'no-referrer']);
    }

    private function authorizeView(Request $request, Order $order): void
    {
        $user = $request->user();
        abort_unless($user->isBackoffice() || $order->customer_id === $user->id, 404);
    }
}
