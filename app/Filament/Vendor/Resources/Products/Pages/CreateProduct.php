<?php

namespace App\Filament\Vendor\Resources\Products\Pages;

use App\Filament\Vendor\Resources\Products\ProductResource;
use App\Services\InventoryService;
use Filament\Resources\Pages\CreateRecord;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;

    private int $openingStock = 0;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->openingStock = (int) ($data['stock_qty'] ?? 0);

        // Server side: always this vendor, always waits for approval.
        return array_merge($data, [
            'stock_qty' => 0,
            'vendor_id' => auth()->user()->vendor_id,
            'approval_status' => 'pending',
            'is_featured' => false,
        ]);
    }

    protected function afterCreate(): void
    {
        if ($this->record->variants()->exists()) {
            $this->record->syncVariantStock();

            return;
        }
        if ($this->openingStock !== 0 && $this->record->track_stock) {
            app(InventoryService::class)->move($this->record, $this->openingStock, 'purchase', null, 'প্রারম্ভিক স্টক');
        }
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'পণ্য জমা হয়েছে, অনুমোদনের পর ওয়েবসাইটে দেখাবে';
    }
}
