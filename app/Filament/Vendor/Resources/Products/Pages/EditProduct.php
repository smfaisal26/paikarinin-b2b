<?php

namespace App\Filament\Vendor\Resources\Products\Pages;

use App\Filament\Vendor\Resources\Products\ProductResource;
use App\Models\Product;
use App\Support\Activity;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    private ?string $before = null;

    /** Content that needs re-approval when changed (stock and on/off don't). */
    private function snapshot(): string
    {
        $p = Product::with('variants')->find($this->record->getKey());

        return json_encode([
            collect($p->only(Product::REVIEW_FIELDS))->map(fn ($v) => is_numeric($v) ? (float) $v : $v)->all(),
            $p->variants->map(fn ($v) => [$v->name, $v->price === null ? null : (float) $v->price])->sortBy(fn ($v) => $v[0])->values()->all(),
        ]);
    }

    protected function beforeSave(): void
    {
        $this->before = $this->snapshot();
    }

    protected function afterSave(): void
    {
        if ($this->before !== null && $this->before !== $this->snapshot() && $this->record->approval_status !== 'pending') {
            $this->record->forceFill(['approval_status' => 'pending', 'rejection_reason' => null])->saveQuietly();
            Activity::log('product.resubmitted', "ভেন্ডর পণ্য \"{$this->record->name}\" বদলেছে, আবার অনুমোদনের অপেক্ষায়", $this->record);
            Notification::make()->title('পরিবর্তন সেভ হয়েছে। অনুমোদনের পর আবার ওয়েবসাইটে দেখাবে।')->warning()->send();
        }
    }
}
