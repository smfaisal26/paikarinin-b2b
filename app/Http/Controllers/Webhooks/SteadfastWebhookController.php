<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Courier\SteadfastService;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Steadfast calls this on parcel status changes.
 * Set the URL and Bearer token shown in Admin › সাইট সেটিংস › Steadfast in the Steadfast merchant panel.
 */
class SteadfastWebhookController extends Controller
{
    public function __invoke(Request $request, SteadfastService $steadfast): JsonResponse
    {
        $expected = (string) Settings::get('steadfast_webhook_token');
        $given = (string) $request->header('Authorization');

        if ($expected === '' || ! hash_equals('Bearer '.$expected, $given)) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 401);
        }

        // Return-list and payout notifications have no parcel status; acknowledge and ignore.
        if (! $request->filled('status') || ! ($request->filled('consignment_id') || $request->filled('invoice'))) {
            Log::info('Steadfast webhook ignored', ['type' => $request->input('notification_type')]);

            return response()->json(['status' => 'success', 'message' => 'ignored']);
        }

        $order = Order::query()
            ->where('courier', 'steadfast')
            ->where(fn ($q) => $q->where('courier_consignment_id', (string) $request->input('consignment_id'))
                ->orWhere('order_number', (string) $request->input('invoice')))
            ->first();

        if (! $order) {
            return response()->json(['status' => 'error', 'message' => 'Order not found'], 404);
        }

        $cod = $request->filled('cod_amount') ? (float) $request->input('cod_amount') : null;
        $steadfast->applyStatus($order, (string) $request->input('status'), $cod);

        return response()->json(['status' => 'success', 'message' => 'Webhook received']);
    }
}
