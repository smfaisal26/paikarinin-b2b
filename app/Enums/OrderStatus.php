<?php

namespace App\Enums;

enum OrderStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Processing = 'processing';
    case Shipped = 'shipped';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';
    case Returned = 'returned';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'অপেক্ষমাণ',
            self::Confirmed => 'কনফার্মড',
            self::Processing => 'প্রস্তুত হচ্ছে',
            self::Shipped => 'কুরিয়ারে পাঠানো',
            self::Delivered => 'ডেলিভারি সম্পন্ন',
            self::Cancelled => 'বাতিল',
            self::Returned => 'রিটার্ন',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Confirmed, self::Processing => 'info',
            self::Shipped => 'primary',
            self::Delivered => 'success',
            self::Cancelled, self::Returned => 'danger',
        };
    }

    /** Allowed next statuses. */
    public function next(): array
    {
        return match ($this) {
            self::Pending => [self::Confirmed, self::Cancelled],
            self::Confirmed => [self::Processing, self::Shipped, self::Cancelled],
            self::Processing => [self::Shipped, self::Cancelled],
            self::Shipped => [self::Delivered, self::Returned, self::Cancelled],
            self::Delivered, self::Cancelled, self::Returned => [],
        };
    }

    /** Orders that ended without a sale: no due, stock comes back. */
    public function isClosedWithoutSale(): bool
    {
        return $this === self::Cancelled || $this === self::Returned;
    }

    /** Admin can still change items, prices and charges. */
    public function isEditable(): bool
    {
        return in_array($this, [self::Pending, self::Confirmed, self::Processing, self::Shipped], true);
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->next(), true);
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
