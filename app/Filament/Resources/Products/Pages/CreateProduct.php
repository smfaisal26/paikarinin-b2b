<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Services\InventoryService;
use Filament\Resources\Pages\CreateRecord;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;

    private int $openingStock = 0;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Opening stock goes through the stock ledger so it has a history row.
        $this->openingStock = (int) ($data['stock_qty'] ?? 0);
        $data['stock_qty'] = 0;

        return $data;
    }

    protected function afterCreate(): void
    {
        if ($this->record->variants()->exists()) {
            $this->record->syncVariantStock(); // stock lives on the variants

            return;
        }
        if ($this->openingStock !== 0 && $this->record->track_stock) {
            app(InventoryService::class)->move($this->record, $this->openingStock, 'purchase', null, 'প্রারম্ভিক স্টক');
        }
    }
}
