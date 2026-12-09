<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            OrderResource::editOrderAction()->after(fn () => $this->record->refresh()->load('items')),
            OrderResource::statusAction()->after(fn () => $this->refreshFormData(['status'])),
            OrderResource::steadfastSendAction(),
            OrderResource::steadfastRefreshAction(),
            OrderResource::paymentAction(),
            Action::make('invoice')->label('ইনভয়েস প্রিন্ট')->icon(Heroicon::OutlinedPrinter)->color('gray')
                ->url(fn () => route('orders.invoice', $this->record))->openUrlInNewTab(),
            OrderResource::deleteOrderAction()
                ->after(fn () => $this->redirect(OrderResource::getUrl('index'))),
        ];
    }
}
