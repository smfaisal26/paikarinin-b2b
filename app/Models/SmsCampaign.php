<?php

namespace App\Models;

use App\Enums\Role;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/** One SMS to many customers, now or at a set time. Sent by App\Services\Sms\SmsCampaignSender. */
class SmsCampaign extends Model
{
    public const AUDIENCES = [
        'all' => 'সব কাস্টমার',
        'group' => 'নির্দিষ্ট গ্রুপ',
        'due' => 'যাদের বাকি আছে',
        'selected' => 'বাছাই করা কাস্টমার',
    ];

    public const STATUSES = [
        'scheduled' => 'শিডিউলড',
        'sending' => 'যাচ্ছে',
        'paused' => 'থেমে আছে',
        'done' => 'শেষ',
        'cancelled' => 'বাতিল',
    ];

    private const NEXT_RUN_KEY = 'sms.next_run_at';

    protected $fillable = ['message', 'audience', 'customer_group_id', 'customer_ids', 'scheduled_at', 'status', 'error', 'created_by'];

    protected $attributes = ['status' => 'scheduled'];

    protected function casts(): array
    {
        return [
            'customer_ids' => 'array',
            'customer_group_id' => 'integer',
            'created_by' => 'integer',
            'scheduled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::NEXT_RUN_KEY));
        static::deleted(fn () => Cache::forget(self::NEXT_RUN_KEY));
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SmsMessage::class);
    }

    public function customerGroup(): BelongsTo
    {
        return $this->belongsTo(CustomerGroup::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeDue(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('status', 'sending')
            ->orWhere(fn (Builder $q) => $q->where('status', 'scheduled')->where('scheduled_at', '<=', now())));
    }

    /** Asked on every page view, so the answer is cached until a campaign changes. */
    public static function anyDue(): bool
    {
        $next = Cache::get(self::NEXT_RUN_KEY);
        if ($next === null) {
            if (! Schema::hasTable('sms_campaigns')) {
                return false; // files uploaded, database update not run yet
            }
            $first = static::where('status', 'scheduled')->orderBy('scheduled_at')->first();
            $next = static::where('status', 'sending')->exists() ? 1 : ($first ? $first->scheduled_at->timestamp : 0);
            Cache::forever(self::NEXT_RUN_KEY, $next);
        }

        return (int) $next > 0 && (int) $next <= now()->timestamp;
    }

    /** Active customers this campaign goes to. */
    public function customers(): Builder
    {
        $query = User::query()->where('role', Role::Customer)->where('is_active', true)->whereNotNull('phone');

        return match ($this->audience) {
            'all' => $query,
            'group' => $query->where('customer_group_id', $this->customer_group_id ?? 0),
            'due' => $query->whereHas('orders', fn (Builder $q) => $q->open()->where('due_amount', '>', 0)),
            'selected' => $query->whereKey($this->customer_ids ?: [0]),
            default => $query->whereKey(0),
        };
    }

    /** How many SMS will go out: valid mobile numbers, each once. */
    public function recipientCount(): int
    {
        return $this->customers()->toBase()->pluck('phone')->map(fn ($p) => Phone::local($p))->filter()->unique()->count();
    }

    public function textFor(?User $user): string
    {
        return strtr($this->message, [
            '{name}' => (string) $user?->name,
            '{due}' => $user && str_contains($this->message, '{due}') ? number_format($user->outstandingDue()) : '0',
        ]);
    }

    /** SMS parts the operator bills for one message. Bangla fits 70 characters, plain English 160. */
    public static function parts(string $text): int
    {
        $english = ! preg_match('/[^\x00-\x7F]/', $text);
        $length = strlen(mb_convert_encoding($text, 'UTF-16BE', 'UTF-8')) / 2;
        [$single, $multi] = $english ? [160, 153] : [70, 67];

        return $length <= $single ? 1 : (int) ceil($length / $multi);
    }
}
