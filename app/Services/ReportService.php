<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Expense;
use App\Models\Order;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Business numbers for the dashboard and the report page.
 *
 * A sale (and its profit) = a delivered, not deleted order, counted on the day it was delivered
 * (FAISAL, 2026-12-17: profit only counts once the order is delivered).
 * Cost = qty x unit cost frozen on the order line; older lines without one fall back to the
 * current purchase price (vendor goods: price minus commission). Lines with no cost at all count as 0
 * and are reported in missing_cost so the admin knows to fill purchase prices.
 */
class ReportService
{
    private const CLOSED = [OrderStatus::Cancelled->value, OrderStatus::Returned->value];

    /** SQL for the cost of one order_items row (aliases oi, p, pv). */
    private const UNIT_COST_SQL = 'COALESCE(oi.unit_cost, CASE WHEN oi.vendor_id IS NOT NULL'
        .' THEN oi.unit_price * (100 - COALESCE(oi.commission_percent, 0)) / 100'
        .' ELSE COALESCE(pv.purchase_price, p.purchase_price) END)';

    /** Sold order lines in the period, joined with order, product and variant. */
    public function lines(CarbonInterface $from, CarbonInterface $to): Builder
    {
        return DB::table('order_items as oi')
            ->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->leftJoin('products as p', 'p.id', '=', 'oi.product_id')
            ->leftJoin('product_variants as pv', 'pv.id', '=', 'oi.variant_id')
            ->whereNull('o.deleted_at')
            ->where('o.status', OrderStatus::Delivered->value)
            ->whereRaw(self::dateSql('o').' BETWEEN ? AND ?', self::bounds($from, $to));
    }

    public function orders(CarbonInterface $from, CarbonInterface $to): \Illuminate\Database\Eloquent\Builder
    {
        return Order::query()->where('orders.status', OrderStatus::Delivered->value)
            ->whereRaw(self::dateSql('orders').' BETWEEN ? AND ?', self::bounds($from, $to));
    }

    /** Day a sale counts on: delivery time (older rows without one fall back to order time). */
    private static function dateSql(string $table): string
    {
        return "COALESCE({$table}.delivered_at, {$table}.created_at)";
    }

    private static function bounds(CarbonInterface $from, CarbonInterface $to): array
    {
        return [$from->copy()->startOfDay()->format('Y-m-d H:i:s'), $to->copy()->endOfDay()->format('Y-m-d H:i:s')];
    }

    /** Open orders not delivered yet: their profit is still to come. */
    public function pendingDelivery(): array
    {
        $r = Order::query()->whereNotIn('status', [...self::CLOSED, OrderStatus::Delivered->value])->toBase()
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(subtotal - discount), 0) as sales')->first();

        return ['orders' => (int) $r->n, 'sales' => (float) $r->sales];
    }

    private function expenseQuery(CarbonInterface $from, CarbonInterface $to): \Illuminate\Database\Eloquent\Builder
    {
        return Expense::query()->whereDate('expense_date', '>=', $from->toDateString())->whereDate('expense_date', '<=', $to->toDateString());
    }

    private static function costSum(): string
    {
        return 'COALESCE(SUM(oi.quantity * '.self::UNIT_COST_SQL.'), 0)';
    }

    /** Profit & loss for the period. */
    public function summary(CarbonInterface $from, CarbonInterface $to): array
    {
        $o = $this->orders($from, $to)->toBase()
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(subtotal),0) as subtotal, COALESCE(SUM(discount),0) as discount, COALESCE(SUM(shipping_charge),0) as shipping, COALESCE(SUM(total),0) as total, COALESCE(SUM(due_amount),0) as due')
            ->first();
        $l = $this->lines($from, $to)
            ->selectRaw(self::costSum().' as cost, COALESCE(SUM(CASE WHEN '.self::UNIT_COST_SQL.' IS NULL THEN 1 ELSE 0 END),0) as missing, COALESCE(SUM(oi.quantity),0) as qty')
            ->first();
        $expenses = (float) $this->expenseQuery($from, $to)->sum('amount');

        $netSales = (float) $o->subtotal - (float) $o->discount;
        $gross = $netSales - (float) $l->cost;

        return [
            'orders' => (int) $o->n,
            'qty' => (int) $l->qty,
            'subtotal' => (float) $o->subtotal,
            'discount' => (float) $o->discount,
            'net_sales' => $netSales,
            'shipping' => (float) $o->shipping,
            'total' => (float) $o->total,
            'due' => (float) $o->due,
            'cost' => (float) $l->cost,
            'gross_profit' => $gross,
            'expenses' => $expenses,
            'net_profit' => $gross - $expenses,
            'margin' => $netSales > 0 ? round(($gross - $expenses) / $netSales * 100, 1) : 0.0,
            'missing_cost' => (int) $l->missing,
        ];
    }

    /** One row per day: orders, sales, cost, expenses, profit. Days without data are included. */
    public function daily(CarbonInterface $from, CarbonInterface $to): Collection
    {
        $orders = $this->orders($from, $to)->toBase()
            ->selectRaw('DATE('.self::dateSql('orders').') as d, COUNT(*) as n, SUM(subtotal - discount) as sales')
            ->groupBy('d')->get()->keyBy('d');
        $costs = $this->lines($from, $to)->selectRaw('DATE('.self::dateSql('o').') as d, '.self::costSum().' as cost')
            ->groupBy('d')->pluck('cost', 'd');
        $expenses = $this->expenseQuery($from, $to)
            ->toBase()->selectRaw('DATE(expense_date) as d, SUM(amount) as amount')->groupBy('d')->pluck('amount', 'd');

        $rows = collect();
        for ($day = $from->copy()->startOfDay(); $day->lte($to); $day->addDay()) {
            $d = $day->toDateString();
            $sales = (float) ($orders[$d]->sales ?? 0);
            $cost = (float) ($costs[$d] ?? 0);
            $exp = (float) ($expenses[$d] ?? 0);
            $rows->push([
                'date' => $d, 'orders' => (int) ($orders[$d]->n ?? 0), 'sales' => $sales, 'cost' => $cost,
                'gross_profit' => $sales - $cost, 'expenses' => $exp, 'net_profit' => $sales - $cost - $exp,
            ]);
        }

        return $rows;
    }

    /** Best-selling products by sales amount (or quantity). */
    public function products(CarbonInterface $from, CarbonInterface $to, ?int $limit = null, string $by = 'sales'): Collection
    {
        return $this->lines($from, $to)
            ->selectRaw('oi.product_id, MAX(oi.product_name) as name, MAX(oi.sku) as sku, SUM(oi.quantity) as qty, SUM(oi.line_total) as sales, '.self::costSum().' as cost, COUNT(DISTINCT o.id) as orders')
            ->groupBy('oi.product_id')
            ->orderByDesc($by === 'qty' ? 'qty' : 'sales')
            ->when($limit, fn ($q) => $q->limit($limit))
            ->get()
            ->map(fn ($r) => [
                'product_id' => $r->product_id, 'name' => $r->name, 'sku' => $r->sku, 'orders' => (int) $r->orders,
                'qty' => (int) $r->qty, 'sales' => (float) $r->sales, 'cost' => (float) $r->cost,
                'profit' => (float) $r->sales - (float) $r->cost,
                'margin' => (float) $r->sales > 0 ? round(((float) $r->sales - (float) $r->cost) / (float) $r->sales * 100, 1) : 0.0,
            ]);
    }

    /** Customers who bought the most. */
    public function customers(CarbonInterface $from, CarbonInterface $to, ?int $limit = null): Collection
    {
        return $this->orders($from, $to)->toBase()
            ->join('users as u', 'u.id', '=', 'orders.customer_id')
            ->selectRaw('orders.customer_id, MAX(u.name) as name, MAX(u.phone) as phone, MAX(u.business_name) as business, COUNT(*) as orders, SUM(orders.subtotal - orders.discount) as sales, SUM(orders.paid_amount) as paid, SUM(orders.due_amount) as due')
            ->groupBy('orders.customer_id')
            ->orderByDesc('sales')
            ->when($limit, fn ($q) => $q->limit($limit))
            ->get()
            ->map(fn ($r) => [
                'customer_id' => $r->customer_id, 'name' => $r->business ?: $r->name, 'phone' => $r->phone,
                'orders' => (int) $r->orders, 'sales' => (float) $r->sales, 'paid' => (float) $r->paid, 'due' => (float) $r->due,
            ]);
    }

    public function categories(CarbonInterface $from, CarbonInterface $to): Collection
    {
        return $this->lines($from, $to)
            ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
            ->selectRaw('p.category_id, MAX(c.name) as name, SUM(oi.quantity) as qty, SUM(oi.line_total) as sales, '.self::costSum().' as cost')
            ->groupBy('p.category_id')->orderByDesc('sales')->get()
            ->map(fn ($r) => [
                'name' => $r->name ?? 'ক্যাটাগরি নেই', 'qty' => (int) $r->qty, 'sales' => (float) $r->sales,
                'cost' => (float) $r->cost, 'profit' => (float) $r->sales - (float) $r->cost,
            ]);
    }

    public function expensesByCategory(CarbonInterface $from, CarbonInterface $to): Collection
    {
        return $this->expenseQuery($from, $to)->toBase()
            ->selectRaw('category, COUNT(*) as n, SUM(amount) as amount')->groupBy('category')->orderByDesc('amount')->get()
            ->map(fn ($r) => ['category' => $r->category, 'count' => (int) $r->n, 'amount' => (float) $r->amount]);
    }

    public function expenseList(CarbonInterface $from, CarbonInterface $to): Collection
    {
        return $this->expenseQuery($from, $to)
            ->orderBy('expense_date')->orderBy('id')->get();
    }

    /** Every status, including cancelled/returned, for the period. */
    public function statuses(CarbonInterface $from, CarbonInterface $to): Collection
    {
        $rows = Order::query()->whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])->toBase()
            ->selectRaw('status, COUNT(*) as n, SUM(total) as total')->groupBy('status')->get()->keyBy('status');

        return collect(OrderStatus::cases())->map(fn (OrderStatus $s) => [
            'status' => $s->label(), 'count' => (int) ($rows[$s->value]->n ?? 0), 'total' => (float) ($rows[$s->value]->total ?? 0),
        ]);
    }

    /**
     * Money received in the period, by method. Order payments moved to/from the advance balance are
     * not new money and are skipped; advance deposits/refunds the admin entered by hand are real cash
     * and are listed as advance_deposit / advance_refund.
     */
    public function payments(CarbonInterface $from, CarbonInterface $to): Collection
    {
        $range = [$from->copy()->startOfDay(), $to->copy()->endOfDay()];
        $rows = DB::table('payments')->where('status', 'completed')->where('method', '!=', 'advance')
            ->whereBetween('paid_at', $range)
            ->selectRaw('method, COUNT(*) as n, SUM(amount) as amount')->groupBy('method')->get()
            ->map(fn ($r) => ['method' => $r->method, 'count' => (int) $r->n, 'amount' => (float) $r->amount]);

        if (Schema::hasTable('advance_transactions')) {
            $manual = DB::table('advance_transactions')->where('type', 'adjusted')->whereBetween('created_at', $range)
                ->selectRaw("CASE WHEN amount >= 0 THEN 'advance_deposit' ELSE 'advance_refund' END as method, COUNT(*) as n, SUM(amount) as amount")
                ->groupBy('method')->get()
                ->map(fn ($r) => ['method' => $r->method, 'count' => (int) $r->n, 'amount' => (float) $r->amount]);
            $rows = $rows->concat($manual);
        }

        return $rows->sortByDesc('amount')->values();
    }

    /** Customers who owe money now (all open orders, not limited to the period). */
    public function dues(): Collection
    {
        return Order::query()->whereNotIn('orders.status', self::CLOSED)->where('orders.due_amount', '>', 0)->toBase()
            ->join('users as u', 'u.id', '=', 'orders.customer_id')
            ->selectRaw('orders.customer_id, MAX(u.name) as name, MAX(u.business_name) as business, MAX(u.phone) as phone, COUNT(*) as orders, SUM(orders.due_amount) as due, MIN(orders.created_at) as oldest')
            ->groupBy('orders.customer_id')->orderByDesc('due')->get()
            ->map(fn ($r) => [
                'name' => $r->business ?: $r->name, 'phone' => $r->phone, 'orders' => (int) $r->orders,
                'due' => (float) $r->due, 'oldest' => substr((string) $r->oldest, 0, 10),
            ]);
    }

    /** Stock on hand valued at purchase price and at wholesale price (own products). */
    public function stock(): Collection
    {
        return DB::table('products')->whereNull('deleted_at')->whereNull('vendor_id')->where('track_stock', true)
            ->select('id', 'name', 'sku', 'stock_qty', 'purchase_price', 'base_price')->orderBy('name')->get()
            ->map(fn ($r) => [
                'name' => $r->name, 'sku' => $r->sku, 'stock' => (int) $r->stock_qty,
                'purchase_price' => $r->purchase_price !== null ? (float) $r->purchase_price : null,
                'base_price' => (float) $r->base_price,
                'cost_value' => max(0, (int) $r->stock_qty) * (float) ($r->purchase_price ?? 0),
                'sale_value' => max(0, (int) $r->stock_qty) * (float) $r->base_price,
            ]);
    }

    public function vendors(CarbonInterface $from, CarbonInterface $to): Collection
    {
        return $this->lines($from, $to)->whereNotNull('oi.vendor_id')
            ->join('vendors as v', 'v.id', '=', 'oi.vendor_id')
            ->selectRaw('oi.vendor_id, MAX(v.name) as name, SUM(oi.quantity) as qty, SUM(oi.line_total) as sales, '.self::costSum().' as cost')
            ->groupBy('oi.vendor_id')->orderByDesc('sales')->get()
            ->map(fn ($r) => [
                'name' => $r->name, 'qty' => (int) $r->qty, 'sales' => (float) $r->sales,
                'vendor_payable' => (float) $r->cost, 'commission' => (float) $r->sales - (float) $r->cost,
            ]);
    }

    /**
     * Sales candles: each candle is one week (or month) built from its daily net sales.
     * open = first day, close = last day, high/low = best/worst day, total = whole period.
     */
    public function candles(string $period = 'week', int $count = 12): Collection
    {
        $now = now();
        $start = $period === 'month'
            ? $now->copy()->startOfMonth()->subMonths($count - 1)
            : $now->copy()->startOfWeek(CarbonInterface::SATURDAY)->subWeeks($count - 1);
        $days = $this->daily($start, $now->copy());

        return $days->groupBy(fn ($d) => $period === 'month'
            ? substr($d['date'], 0, 7)
            : Carbon::parse($d['date'])->startOfWeek(CarbonInterface::SATURDAY)->toDateString())
            ->map(function (Collection $g, string $key) {
                $sales = $g->pluck('sales');

                return [
                    'key' => $key, 'open' => (float) $sales->first(), 'close' => (float) $sales->last(),
                    'high' => (float) $sales->max(), 'low' => (float) $sales->min(), 'total' => (float) $sales->sum(),
                    'days' => $g->count(),
                ];
            })->values();
    }
}
