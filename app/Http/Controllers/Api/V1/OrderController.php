<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Customer order endpoints for the mobile app. The cart lives in the app; send it here to place an order. */
class OrderController extends Controller
{
    public function index(Request $request)
    {
        return OrderResource::collection($request->user()->orders()->latest('id')->paginate(20))
            ->additional(['meta' => [
                'outstanding_due' => $request->user()->outstandingDue(),
                'credit_limit' => (float) $request->user()->credit_limit,
                'advance_balance' => (float) $request->user()->advance_balance,
                'available_credit' => $request->user()->availableCredit(),
            ]]);
    }

    public function show(Request $request, Order $order): OrderResource
    {
        abort_unless($order->customer_id === $request->user()->id, 404);

        return new OrderResource($order->load('items'));
    }

    public function options(OrderService $orders): JsonResponse
    {
        return response()->json(['data' => [
            'payment_methods' => collect(PaymentMethod::enabled())->map(fn ($m) => ['value' => $m->value, 'label' => $m->label()]),
            'shipping_charges' => [
                'inside_dhaka' => $orders->shippingCharge('inside_dhaka'),
                'outside_dhaka' => $orders->shippingCharge('outside_dhaka'),
            ],
        ]]);
    }

    public function store(Request $request, OrderService $orders): JsonResponse
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.variant_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'shipping_name' => ['required', 'string', 'max:255'],
            'shipping_phone' => ['required', 'string', 'regex:/^(\+?88)?01[3-9]\d{8}$/'],
            'shipping_address' => ['required', 'string', 'max:1000'],
            'shipping_city' => ['nullable', 'string', 'max:100'],
            'shipping_area' => ['required', Rule::in(['inside_dhaka', 'outside_dhaka'])],
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            'customer_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $order = $orders->place(
            customer: $request->user(),
            lines: $data['items'],
            shipping: collect($data)->only(['shipping_name', 'shipping_phone', 'shipping_address', 'shipping_city', 'shipping_area'])->all(),
            method: PaymentMethod::from($data['payment_method']),
            source: 'app',
            customerNote: $data['customer_note'] ?? null,
        );

        return (new OrderResource($order))->response()->setStatusCode(201);
    }
}
