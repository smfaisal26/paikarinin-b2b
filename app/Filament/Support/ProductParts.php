<?php

namespace App\Filament\Support;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Services\InventoryService;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;

/** Form/table pieces shared by the admin and vendor product screens. */
class ProductParts
{
    public static function variantsSection(bool $withCost = false): Section
    {
        return Section::make('ভ্যারিয়েশন (সাইজ / রং ইত্যাদি)')->columnSpan(2)->collapsible()
            ->description('ভ্যারিয়েশন থাকলে কাস্টমারকে একটি বেছে নিতে হবে, স্টক প্রতিটির আলাদা। দাম খালি রাখলে পণ্যের দামই প্রযোজ্য।')
            ->schema([
                Repeater::make('variants')->hiddenLabel()->relationship()->columns($withCost ? 6 : 5)->defaultItems(0)
                    ->orderColumn('sort')->addActionLabel('ভ্যারিয়েশন যোগ করুন')
                    ->schema([
                        TextInput::make('name')->label('নাম (যেমন লাল / XL)')->required()->maxLength(100)->columnSpan(2),
                        TextInput::make('sku')->label('SKU (ঐচ্ছিক)')->maxLength(100),
                        TextInput::make('price')->label('দাম (ঐচ্ছিক)')->prefix('৳')->numeric()->minValue(0),
                        TextInput::make('purchase_price')->label('ক্রয়মূল্য (ঐচ্ছিক)')->prefix('৳')->numeric()->minValue(0)
                            ->visible($withCost)->dehydrated($withCost),
                        TextInput::make('stock_qty')->label('স্টক')->numeric()->integer()->minValue(0)->default(0)
                            ->disabled(fn (?ProductVariant $record) => $record !== null)
                            ->dehydrated(fn (?ProductVariant $record) => $record === null)
                            ->helperText(fn (?ProductVariant $record) => $record ? 'বদলাতে "Stock"' : null),
                        Toggle::make('is_active')->label('চালু')->default(true),
                    ]),
            ]);
    }

    public static function adjustStockAction(): Action
    {
        return Action::make('adjustStock')->label('Stock')->icon(Heroicon::OutlinedArrowsUpDown)->color('gray')
            ->visible(fn (Product $r) => $r->track_stock)
            ->schema(fn (Product $r) => [
                Select::make('variant_id')->label('ভ্যারিয়েশন')->required()
                    ->options($r->variants()->get()->mapWithKeys(fn (ProductVariant $v) => [$v->id => "{$v->name} (স্টক {$v->stock_qty})"]))
                    ->visible($r->variants()->exists()),
                Select::make('type')->label('ধরন')->required()->default('purchase')
                    ->options(collect(StockMovement::TYPES)->except(['order', 'cancel', 'order_edit'])->all()),
                TextInput::make('quantity')->label('পরিমাণ (কমাতে মাইনাস দিন, যেমন -5)')->numeric()->integer()->required()->notIn([0]),
                TextInput::make('note')->label('নোট'),
            ])
            ->action(function (Product $r, array $data) {
                $variant = filled($data['variant_id'] ?? null) ? $r->variants()->findOrFail($data['variant_id']) : null;
                app(InventoryService::class)->move($r, (int) $data['quantity'], $data['type'], null, $data['note'] ?? null, $variant);
            })
            ->successNotificationTitle('স্টক আপডেট হয়েছে');
    }

    public static function approvalColor(string $state): string
    {
        return match ($state) {
            'approved' => 'success', 'pending' => 'warning', default => 'danger',
        };
    }
}
