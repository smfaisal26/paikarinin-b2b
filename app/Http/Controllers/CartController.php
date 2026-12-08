<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Models\Product;
use App\Services\FacebookConversions;
use App\Services\OrderService;
use App\Services\PricingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Session cart: ["productId" or "productId:variantId" => quantity]. Prices are always recalculated, never stored. */
class CartController extends Controller
{
    private function cart(Request $request): array
    {
        return $request->session()->get('cart', []);
    }

    private function lines(Request $request, PricingService $pricing): array
    {
        abort_unless($request->user()->canViewPrices(), 403, 'আপনার অ্যাকাউন্ট এখনো অনুমোদিত হয়নি।');
        $cart = $this->cart($request);
        $group = $request->user()->pricingGroup();
        $ids = collect(array_keys($cart))->map(fn ($k) => OrderService::parseKey((string) $k)[0])->unique();
        $products = Product::active()->whereIn('id', $ids)->with(['groupPrices', 'priceTiers', 'activeVariants'])->get()->keyBy('id');

        return collect($cart)->map(function ($qty, $key) use ($products, $group, $pricing) {
            [$productId, $variantId] = OrderService::parseKey((string) $key);
            $p = $products->get($productId);
            $variant = $variantId ? $p?->activeVariants->firstWhere('id', $variantId) : null;
            if (! $p || ($variantId && ! $variant)) {
                return null;
            }
            $qty = (int) $qty;
            $unit = $pricing->unitPrice($p, $group, $qty, $variant);
            $errors = $pricing->validateQuantity($p, $qty, $variant);
            if (! $variant && $p->activeVariants->isNotEmpty()) {
                $errors[] = 'ভ্যারিয়েশন (সাইজ/রং) বাছাই করে আবার যোগ করুন';
            }

            return [
                'key' => (string) $key, 'product' => $p, 'variant' => $variant, 'quantity' => $qty, 'unit_price' => $unit,
                'line_total' => round($unit * $qty, 2), 'errors' => $errors,
            ];
        })->filter()->values()->all();
    }

    public function index(Request $request, PricingService $pricing): View
    {
        $lines = $this->lines($request, $pricing);

        return view('store.cart', [
            'lines' => $lines,
            'subtotal' => array_sum(array_column($lines, 'line_total')),
        ]);
    }

    public function add(Request $request, Product $product): RedirectResponse
    {
        abort_unless($product->isAvailable(), 404);
        if ($request->user()->isBackoffice() || $request->user()->isVendor()) {
            return back()->withErrors(['qty' => 'অ্যাডমিন/স্টাফ অ্যাকাউন্ট দিয়ে কার্ট ব্যবহার হয় না। প্যানেলের "কাস্টমারের পক্ষে অর্ডার" ব্যবহার করুন।']);
        }
        abort_unless($request->user()->canViewPrices(), 403, 'আপনার অ্যাকাউন্ট এখনো অনুমোদিত হয়নি।');
        $data = $request->validate(['qty' => ['required', 'integer', 'min:1', 'max:1000000'], 'variant_id' => ['nullable', 'integer']]);
        $qty = (int) $data['qty'];
        $variant = null;
        if ($product->hasVariants()) {
            $variant = $product->activeVariants()->find($data['variant_id'] ?? 0);
            if (! $variant) {
                return back()->withErrors(['variant_id' => 'ভ্যারিয়েশন (সাইজ/রং) বাছাই করুন।'])->withInput();
            }
        }
        $key = OrderService::lineKey(['product_id' => $product->id, 'variant_id' => $variant?->id]);
        $cart = $this->cart($request);
        $cart[$key] = ($cart[$key] ?? 0) + $qty;
        $request->session()->put('cart', $cart);
        app(FacebookConversions::class)->queueBrowser('AddToCart', [
            'content_ids' => [$product->sku], 'content_type' => 'product', 'content_name' => $product->name,
        ]);

        return redirect()->route('cart.index')->with('status', $product->name.($variant ? " ({$variant->name})" : '').' কার্টে যোগ হয়েছে।');
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['qty' => ['array'], 'qty.*' => ['integer', 'min:0', 'max:1000000']]);
        $cart = collect($data['qty'] ?? [])->map(fn ($q) => (int) $q)->filter(fn ($q) => $q > 0)
            ->filter(fn ($q, $key) => preg_match('/^\d+(:\d+)?$/', (string) $key))->all();
        $request->session()->put('cart', $cart);

        return back()->with('status', 'কার্ট আপডেট হয়েছে।');
    }

    public function remove(Request $request, Product $product): RedirectResponse
    {
        $cart = $this->cart($request);
        unset($cart[OrderService::lineKey(['product_id' => $product->id, 'variant_id' => $request->input('variant_id')])]);
        $request->session()->put('cart', $cart);

        return back();
    }

    public function checkout(Request $request, PricingService $pricing, OrderService $orders)
    {
        $lines = $this->lines($request, $pricing);
        if (! $lines) {
            return redirect()->route('cart.index');
        }

        app(FacebookConversions::class)->queueBrowser('InitiateCheckout', ['num_items' => count($lines)], now: true);

        return view('store.checkout', [
            'lines' => $lines,
            'subtotal' => array_sum(array_column($lines, 'line_total')),
            'user' => $request->user(),
            'methods' => PaymentMethod::enabled(),
            'shipping' => ['inside_dhaka' => $orders->shippingCharge('inside_dhaka'), 'outside_dhaka' => $orders->shippingCharge('outside_dhaka')],
        ]);
    }

    public function placeOrder(Request $request, OrderService $orders): RedirectResponse
    {
        $data = $request->validate([
            'shipping_name' => ['required', 'string', 'max:255'],
            'shipping_phone' => ['required', 'string', 'regex:/^(\+?88)?01[3-9]\d{8}$/'],
            'shipping_address' => ['required', 'string', 'max:1000'],
            'shipping_city' => ['nullable', 'string', 'max:100'],
            'shipping_area' => ['required', Rule::in(['inside_dhaka', 'outside_dhaka'])],
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            'customer_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $lines = collect($this->cart($request))->map(function ($qty, $key) {
            [$productId, $variantId] = OrderService::parseKey((string) $key);

            return ['product_id' => $productId, 'variant_id' => $variantId, 'quantity' => $qty];
        })->values()->all();

        $order = $orders->place(
            customer: $request->user(),
            lines: $lines,
            shipping: collect($data)->only(['shipping_name', 'shipping_phone', 'shipping_address', 'shipping_city', 'shipping_area'])->all(),
            method: PaymentMethod::from($data['payment_method']),
            source: 'web',
            customerNote: $data['customer_note'] ?? null,
        );

        $request->session()->forget('cart');
        $order->loadMissing('items');
        app(FacebookConversions::class)->track('Purchase', [
            'value' => (float) $order->total, 'currency' => 'BDT', 'content_type' => 'product',
            'content_ids' => $order->items->pluck('sku')->filter()->values()->all(),
            'num_items' => (int) $order->items->sum('quantity'),
        ], 'order-'.$order->order_number, $request->user(), $request);

        return redirect()->route('orders.show', $order)->with('status', "অর্ডার {$order->order_number} সফলভাবে হয়েছে! শীঘ্রই আমরা যোগাযোগ করব।");
    }
}
