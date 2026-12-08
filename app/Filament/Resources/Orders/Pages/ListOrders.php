<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Enums\OrderStatus;
use App\Filament\Resources\Orders\OrderResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('কাস্টমারের পক্ষে অর্ডার')];
    }

    /** Status tabs in workflow order, with counts. */
    public function getTabs(): array
    {
        $counts = OrderResource::statusCounts();
        $tabs = ['all' => Tab::make('সব')->badge(array_sum($counts) ?: null)];
        foreach (OrderStatus::cases() as $status) {
            $tabs[$status->value] = Tab::make($status->label())
                ->badge(($counts[$status->value] ?? 0) ?: null)
                ->badgeColor($status->color())
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', $status->value));
        }
        $ready = OrderResource::warehouseReadyCount();
        $tabs['warehouse_ready'] = Tab::make('কুরিয়ারে পাঠানোর জন্য প্রস্তুত')
            ->badge($ready ?: null)->badgeColor('success')
            ->modifyQueryUsing(fn (Builder $query) => $query->warehouseReady());

        return $tabs;
    }
}
