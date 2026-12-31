<?php

namespace App\Services\Sms;

use App\Models\SmsCampaign;
use App\Models\SmsMessage;
use App\Support\Phone;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Sends due campaigns in short runs. Runs come from the scheduler (cron) or from ordinary page
 * views, and each one continues where the last stopped. A message is claimed before it is
 * sent and never sent again on its own, so a crash can't text (or charge) twice.
 */
class SmsCampaignSender
{
    /** This many failures in a row pauses the campaign (empty balance, wrong API key...). */
    public const PAUSE_AFTER = 5;

    public function __construct(private SmsService $sms) {}

    /** @return int messages handled */
    public function run(int $seconds = 50): int
    {
        // One SMS may take 20 seconds past the deadline; the lock outlives that.
        $lock = Cache::lock('sms-campaigns', $seconds + 60);
        if (! $lock->get()) {
            return 0;
        }

        try {
            $deadline = microtime(true) + $seconds;
            // Nothing else is running, so these were cut off half way: sent or not, we can't tell.
            SmsMessage::where('status', 'sending')->update(['status' => 'unknown', 'error' => 'পাঠানোর মাঝে সার্ভার থেমে গেছে, গেছে কিনা নিশ্চিত নয়']);

            $handled = 0;
            while (microtime(true) < $deadline && $campaign = SmsCampaign::due()->orderBy('scheduled_at')->orderBy('id')->first()) {
                $handled += $this->process($campaign, $deadline);
            }

            return $handled;
        } finally {
            $lock->release();
        }
    }

    private function process(SmsCampaign $campaign, float $deadline): int
    {
        if (! $this->sms->isConfigured()) {
            $campaign->update(['status' => 'paused', 'error' => 'SMS API সেট করা নেই (সাইট সেটিংস › SMS দেখুন)।']);

            return 0;
        }
        if ($campaign->status === 'scheduled' && ! $this->start($campaign)) {
            return 0;
        }

        $handled = 0;
        while (microtime(true) < $deadline) {
            // Re-read each time, so pressing stop takes effect at once.
            if (SmsCampaign::whereKey($campaign->id)->value('status') !== 'sending') {
                return $handled;
            }
            $message = $campaign->messages()->where('status', 'pending')->orderBy('id')->first();
            if (! $message) {
                $campaign->update(['status' => 'done']);

                return $handled;
            }
            if (! SmsMessage::whereKey($message->id)->where('status', 'pending')->update(['status' => 'sending', 'processed_at' => now()])) {
                continue;
            }
            $handled++;
            try {
                $this->sms->send($message->phone, $campaign->textFor($message->user));
                $message->update(['status' => 'sent', 'error' => null, 'processed_at' => now()]);
            } catch (RuntimeException $e) {
                $message->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 500), 'processed_at' => now()]);
                if ($this->keepsFailing($campaign)) {
                    $campaign->update(['status' => 'paused', 'error' => $message->error]);

                    return $handled;
                }
            }
        }

        return $handled;
    }

    /** Writes the recipient list at send time, so customers who joined after scheduling are included. */
    private function start(SmsCampaign $campaign): bool
    {
        return DB::transaction(function () use ($campaign) {
            $claimed = SmsCampaign::whereKey($campaign->id)->where('status', 'scheduled')->update(['status' => 'sending']);
            if (! $claimed) {
                return false; // cancelled a moment ago
            }
            $campaign->refresh();
            $campaign->customers()->select(['id', 'phone'])->chunkById(500, function ($users) use ($campaign) {
                $rows = $users->map(fn ($u) => ['sms_campaign_id' => $campaign->id, 'user_id' => $u->id, 'phone' => Phone::local($u->phone), 'status' => 'pending'])
                    ->filter(fn (array $row) => $row['phone'] !== null)->unique('phone');
                SmsMessage::insertOrIgnore($rows->values()->all());
            });
            $campaign->touch(); // fires "saved": page views now see a running campaign

            return true;
        });
    }

    private function keepsFailing(SmsCampaign $campaign): bool
    {
        $last = $campaign->messages()->whereIn('status', ['sent', 'failed'])
            ->orderByDesc('processed_at')->orderByDesc('id')->limit(self::PAUSE_AFTER)->pluck('status');

        return $last->count() === self::PAUSE_AFTER && $last->every(fn ($s) => $s === 'failed');
    }
}
