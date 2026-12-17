<?php

namespace App\Filament\Pages;

use App\Models\Expense;
use App\Models\Payment;
use App\Services\ReportService;
use BackedEnum;
use Carbon\Carbon;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/** All business reports on one page: pick a report and a date range, view, print or download CSV. */
class BusinessReport extends Page
{
    protected string $view = 'filament.pages.business-report';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static string|UnitEnum|null $navigationGroup = 'হিসাব';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'বিজনেস রিপোর্ট';

    protected static ?string $title = 'বিজনেস রিপোর্ট';

    protected static ?string $slug = 'business-report';

    public const REPORTS = [
        'pl' => 'লাভ-ক্ষতি (Profit & Loss)',
        'daily' => 'দৈনিক বিক্রি ও লাভ',
        'products' => 'পণ্যভিত্তিক বিক্রি ও লাভ',
        'customers' => 'কাস্টমারভিত্তিক বিক্রি',
        'categories' => 'ক্যাটাগরিভিত্তিক বিক্রি',
        'expenses' => 'খরচের রিপোর্ট (ধরন অনুযায়ী)',
        'expense_list' => 'খরচের তালিকা',
        'statuses' => 'অর্ডার স্ট্যাটাস রিপোর্ট',
        'payments' => 'টাকা আদায় (পেমেন্ট) রিপোর্ট',
        'dues' => 'বাকির রিপোর্ট (এখন পর্যন্ত)',
        'stock' => 'স্টক ও স্টকের মূল্য (এখন)',
        'vendors' => 'ভেন্ডরভিত্তিক বিক্রি ও কমিশন',
    ];

    public string $report = 'pl';

    public string $from = '';

    public string $to = '';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission('reports.view') && Schema::hasTable('expenses');
    }

    public function mount(): void
    {
        $this->report = array_key_exists((string) request('report'), self::REPORTS) ? (string) request('report') : 'pl';
        $this->from = today()->startOfMonth()->toDateString();
        $this->to = today()->toDateString();
    }

    public function setRange(string $range): void
    {
        [$from, $to] = match ($range) {
            'today' => [today(), today()],
            'yesterday' => [today()->subDay(), today()->subDay()],
            '7' => [today()->subDays(6), today()],
            'month' => [today()->startOfMonth(), today()],
            'last_month' => [today()->subMonthNoOverflow()->startOfMonth(), today()->subMonthNoOverflow()->endOfMonth()],
            'year' => [today()->startOfYear(), today()],
            default => [today()->startOfMonth(), today()],
        };
        $this->from = $from->toDateString();
        $this->to = $to->toDateString();
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function range(): array
    {
        try {
            $from = Carbon::parse($this->from ?: today()->startOfMonth())->startOfDay();
            $to = Carbon::parse($this->to ?: today())->startOfDay();
        } catch (\Throwable) {
            [$from, $to] = [today()->startOfMonth(), today()];
        }
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }
        // Daily rows are built in PHP: keep the range sane.
        if ($from->diffInDays($to) > 1100) {
            $from = $to->copy()->subDays(1100);
        }

        return [$from, $to];
    }

    /**
     * The selected report as a table: columns (key => [label, type]), rows, totals.
     * type: text | int | money | pct
     */
    public function data(): array
    {
        $r = app(ReportService::class);
        [$from, $to] = $this->range();
        $methods = Expense::PAYMENT_METHODS + ['sslcommerz' => 'অনলাইন', 'wallet' => 'ওয়ালেট', 'credit' => 'ক্রেডিট'];

        $t = match ($this->report) {
            'daily' => [
                'columns' => ['date' => ['তারিখ', 'text'], 'orders' => ['অর্ডার', 'int'], 'sales' => ['বিক্রি', 'money'], 'cost' => ['ক্রয়মূল্য', 'money'],
                    'gross_profit' => ['মোট লাভ', 'money'], 'expenses' => ['খরচ', 'money'], 'net_profit' => ['নিট লাভ', 'money']],
                'rows' => $r->daily($from, $to)->map(fn ($d) => ['date' => Carbon::parse($d['date'])->format('d/m/Y')] + $d)->reverse()->values(),
                'sum' => ['orders', 'sales', 'cost', 'gross_profit', 'expenses', 'net_profit'],
            ],
            'products' => [
                'columns' => ['name' => ['পণ্য', 'text'], 'sku' => ['SKU', 'text'], 'orders' => ['অর্ডার', 'int'], 'qty' => ['পরিমাণ', 'int'],
                    'sales' => ['বিক্রি', 'money'], 'cost' => ['ক্রয়মূল্য', 'money'], 'profit' => ['লাভ', 'money'], 'margin' => ['মার্জিন', 'pct']],
                'rows' => $r->products($from, $to),
                'sum' => ['orders', 'qty', 'sales', 'cost', 'profit'],
            ],
            'customers' => [
                'columns' => ['name' => ['কাস্টমার', 'text'], 'phone' => ['ফোন', 'text'], 'orders' => ['অর্ডার', 'int'],
                    'sales' => ['কেনাকাটা', 'money'], 'paid' => ['পরিশোধ', 'money'], 'due' => ['বাকি', 'money']],
                'rows' => $r->customers($from, $to),
                'sum' => ['orders', 'sales', 'paid', 'due'],
            ],
            'categories' => [
                'columns' => ['name' => ['ক্যাটাগরি', 'text'], 'qty' => ['পরিমাণ', 'int'], 'sales' => ['বিক্রি', 'money'], 'cost' => ['ক্রয়মূল্য', 'money'], 'profit' => ['লাভ', 'money']],
                'rows' => $r->categories($from, $to),
                'sum' => ['qty', 'sales', 'cost', 'profit'],
            ],
            'expenses' => [
                'columns' => ['category' => ['খরচের ধরন', 'text'], 'count' => ['এন্ট্রি', 'int'], 'amount' => ['টাকা', 'money']],
                'rows' => $r->expensesByCategory($from, $to),
                'sum' => ['count', 'amount'],
            ],
            'expense_list' => [
                'columns' => ['date' => ['তারিখ', 'text'], 'category' => ['ধরন', 'text'], 'title' => ['বিবরণ', 'text'], 'method' => ['মাধ্যম', 'text'], 'amount' => ['টাকা', 'money']],
                'rows' => $r->expenseList($from, $to)->map(fn (Expense $e) => [
                    'date' => $e->expense_date->format('d/m/Y'), 'category' => $e->category, 'title' => $e->title,
                    'method' => $methods[$e->payment_method] ?? $e->payment_method, 'amount' => (float) $e->amount,
                ]),
                'sum' => ['amount'],
            ],
            'statuses' => [
                'columns' => ['status' => ['স্ট্যাটাস', 'text'], 'count' => ['অর্ডার', 'int'], 'total' => ['মোট টাকা', 'money']],
                'rows' => $r->statuses($from, $to),
                'sum' => ['count', 'total'],
            ],
            'payments' => [
                'columns' => ['method' => ['মাধ্যম', 'text'], 'count' => ['পেমেন্ট', 'int'], 'amount' => ['টাকা', 'money']],
                'rows' => $r->payments($from, $to)->map(fn ($p) => ['method' => Payment::methodLabel($p['method'])] + $p),
                'sum' => ['count', 'amount'],
            ],
            'dues' => [
                'columns' => ['name' => ['কাস্টমার', 'text'], 'phone' => ['ফোন', 'text'], 'orders' => ['বাকি থাকা অর্ডার', 'int'], 'oldest' => ['পুরনো অর্ডারের তারিখ', 'text'], 'due' => ['বাকি', 'money']],
                'rows' => $r->dues(),
                'sum' => ['orders', 'due'],
            ],
            'stock' => [
                'columns' => ['name' => ['পণ্য', 'text'], 'sku' => ['SKU', 'text'], 'stock' => ['স্টক', 'int'], 'purchase_price' => ['ক্রয়মূল্য', 'money'],
                    'base_price' => ['পাইকারি দাম', 'money'], 'cost_value' => ['স্টকের ক্রয়মূল্য', 'money'], 'sale_value' => ['স্টকের বিক্রয়মূল্য', 'money']],
                'rows' => $r->stock(),
                'sum' => ['stock', 'cost_value', 'sale_value'],
            ],
            'vendors' => [
                'columns' => ['name' => ['ভেন্ডর', 'text'], 'qty' => ['পরিমাণ', 'int'], 'sales' => ['বিক্রি', 'money'], 'vendor_payable' => ['ভেন্ডরের পাওনা', 'money'], 'commission' => ['আমাদের কমিশন', 'money']],
                'rows' => $r->vendors($from, $to),
                'sum' => ['qty', 'sales', 'vendor_payable', 'commission'],
            ],
            default => null,
        };

        if ($t === null) {
            $s = $r->summary($from, $to);

            return ['type' => 'pl', 'summary' => $s, 'expenses' => $r->expensesByCategory($from, $to), 'from' => $from, 'to' => $to];
        }

        $rows = collect($t['rows'])->values();
        $totals = collect($t['sum'])->mapWithKeys(fn ($k) => [$k => $rows->sum($k)])->all();

        return ['type' => 'table', 'columns' => $t['columns'], 'rows' => $rows, 'totals' => $totals, 'from' => $from, 'to' => $to];
    }

    public function downloadCsv(): StreamedResponse
    {
        $d = $this->data();
        [$from, $to] = [$d['from']->format('Y-m-d'), $d['to']->format('Y-m-d')];
        $name = "paikarinin-{$this->report}-{$from}-{$to}.csv";

        return response()->streamDownload(function () use ($d) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM so Excel shows Bangla correctly
            if ($d['type'] === 'pl') {
                foreach ($this->plLines($d['summary']) as [$label, $value]) {
                    fputcsv($out, [$label, round($value, 2)]);
                }
                foreach ($d['expenses'] as $e) {
                    fputcsv($out, ['খরচ: '.$e['category'], round($e['amount'], 2)]);
                }
            } else {
                fputcsv($out, array_map(fn ($c) => $c[0], $d['columns']));
                foreach ($d['rows'] as $row) {
                    fputcsv($out, array_map(fn ($k) => is_float($row[$k] ?? null) ? round($row[$k], 2) : ($row[$k] ?? ''), array_keys($d['columns'])));
                }
                fputcsv($out, array_map(fn ($k) => array_key_exists($k, $d['totals']) ? round($d['totals'][$k], 2) : ($k === array_key_first($d['columns']) ? 'মোট' : ''), array_keys($d['columns'])));
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** P&L lines: [label, amount, emphasis]. */
    public function plLines(array $s): array
    {
        return [
            ['মোট বিক্রি (পণ্যের দাম)', $s['subtotal'], false],
            ['(−) ডিসকাউন্ট', $s['discount'], false],
            ['নিট বিক্রি', $s['net_sales'], true],
            ['(−) বিক্রি হওয়া পণ্যের ক্রয়মূল্য', $s['cost'], false],
            ['মোট লাভ (Gross Profit)', $s['gross_profit'], true],
            ['(−) এক্সপেন্স / খরচ', $s['expenses'], false],
            ['নিট লাভ (Net Profit)', $s['net_profit'], true],
        ];
    }

    protected function getViewData(): array
    {
        return ['d' => $this->data(), 'reports' => self::REPORTS];
    }
}
