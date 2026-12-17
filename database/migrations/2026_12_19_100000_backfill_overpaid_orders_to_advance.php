<?php

use App\Models\Order;
use App\Services\AdvanceService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * One-time: orders paid above their total before the advance balance existed.
 * Moves the extra into the customer's advance balance, the same way a new
 * overpayment is handled. Cancelled/returned/deleted orders are left as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        $advance = app(AdvanceService::class);
        Order::query()->whereColumn('paid_amount', '>', 'total')->orderBy('id')->get()
            ->reject(fn (Order $o) => $o->isCancelled())
            ->each(fn (Order $o) => DB::transaction(fn () => $advance->settle($o)));
    }

    public function down(): void
    {
        // Data move only; reverse by hand from the customer's advance balance if ever needed.
    }
};
