<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Models\Vendor;
use App\Models\VendorOrder;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Printable list of goods to collect from vendors (ready, not yet in the warehouse). */
class PickupListController extends Controller
{
    public function __invoke(Request $request): View
    {
        abort_unless($request->user()?->hasPermission('vendors.pickup'), 403);

        $parts = VendorOrder::query()
            ->with(['vendor', 'order:id,order_number,status'])
            ->where('status', 'ready')->where('pickup_status', 'pending')
            ->whereHas('order', fn ($q) => $q->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::Returned->value, OrderStatus::Delivered->value]))
            ->when($request->integer('vendor'), fn ($q, $id) => $q->where('vendor_id', $id))
            ->orderBy('vendor_id')->orderBy('ready_at')
            ->get();

        return view('admin.pickup-list', [
            'groups' => $parts->groupBy('vendor_id')->map(fn ($rows) => ['vendor' => $rows->first()->vendor, 'rows' => $rows]),
            'siteName' => Settings::get('site_name'),
            'vendorFilter' => $request->integer('vendor') ? Vendor::find($request->integer('vendor')) : null,
        ]);
    }
}
