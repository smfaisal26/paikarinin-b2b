<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One customer's copy of a campaign. */
class SmsMessage extends Model
{
    public const STATUSES = ['pending' => 'অপেক্ষায়', 'sending' => 'যাচ্ছে', 'sent' => 'গেছে', 'failed' => 'যায়নি', 'unknown' => 'নিশ্চিত নয়'];

    public $timestamps = false;

    protected $fillable = ['sms_campaign_id', 'user_id', 'phone', 'status', 'error', 'processed_at'];

    protected function casts(): array
    {
        return ['sms_campaign_id' => 'integer', 'user_id' => 'integer', 'processed_at' => 'datetime'];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(SmsCampaign::class, 'sms_campaign_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
