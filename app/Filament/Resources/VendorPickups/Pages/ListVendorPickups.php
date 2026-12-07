<?php

namespace App\Filament\Resources\VendorPickups\Pages;

use App\Filament\Resources\VendorPickups\VendorPickupResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ListVendorPickups extends ListRecords
{
    protected static string $resource = VendorPickupResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('printAll')->label('পিকআপ লিস্ট প্রিন্ট (সব ভেন্ডর)')->icon(Heroicon::OutlinedPrinter)
                ->url(route('admin.pickup-list'))->openUrlInNewTab(),
        ];
    }

    public function getTabs(): array
    {
        $base = fn () => VendorPickupResource::getEloquentQuery();

        return [
            'waiting' => Tab::make('পিকআপের জন্য প্রস্তুত')->badge(VendorPickupResource::waitingCount() ?: null)->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'ready')->where('pickup_status', 'pending')),
            'packing' => Tab::make('ভেন্ডর প্যাকিং করছে')->badge($base()->where('status', '!=', 'ready')->where('pickup_status', 'pending')->count() ?: null)
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', '!=', 'ready')->where('pickup_status', 'pending')),
            'received' => Tab::make('ওয়্যারহাউজে পৌঁছেছে')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('pickup_status', 'received')),
            'issue' => Tab::make('কম/নষ্ট মাল')->badge($base()->whereNotNull('pickup_issue')->count() ?: null)->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereNotNull('pickup_issue')),
            'all' => Tab::make('সব'),
        ];
    }
}
