<?php

namespace App\Services;

use App\Models\User;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Facebook Pixel (browser) + Conversions API (server) helper.
 * Browser events are queued in the session and printed by the layout; server events
 * use the same event_id so Facebook de-duplicates them.
 */
class FacebookConversions
{
    public function pixelId(): ?string
    {
        $id = trim((string) Settings::get('fb_pixel_id'));

        return preg_match('/^\d{6,20}$/', $id) ? $id : null;
    }

    /** Queue a browser event: for the next page view (after a redirect), or for this one when $now. */
    public function queueBrowser(string $event, array $data = [], ?string $eventId = null, bool $now = false): void
    {
        if (! $this->pixelId()) {
            return;
        }
        $events = session('fb_events', []);
        $events[] = ['event' => $event, 'data' => $data, 'id' => $eventId];
        $now ? session()->now('fb_events', $events) : session()->flash('fb_events', $events);
    }

    /** Browser + server event with a shared id. Server call runs after the response is sent. */
    public function track(string $event, array $data, string $eventId, ?User $user, Request $request): void
    {
        $this->queueBrowser($event, $data, $eventId);

        $pixel = $this->pixelId();
        $token = (string) Settings::get('fb_capi_token');
        if (! $pixel || $token === '') {
            return;
        }

        $payload = [
            'event_name' => $event,
            'event_time' => time(),
            'event_id' => $eventId,
            'action_source' => 'website',
            'event_source_url' => $request->headers->get('referer') ?: $request->fullUrl(),
            'user_data' => array_filter([
                'em' => $user?->email ? [hash('sha256', strtolower(trim($user->email)))] : null,
                'ph' => $user?->phone ? [hash('sha256', $this->normalizePhone($user->phone))] : null,
                'external_id' => $user ? [hash('sha256', (string) $user->id)] : null,
                'client_ip_address' => $request->ip(),
                'client_user_agent' => $request->userAgent(),
                'fbp' => $request->cookie('_fbp'),
                'fbc' => $request->cookie('_fbc'),
            ]),
            'custom_data' => $data ?: null,
        ];
        $testCode = trim((string) Settings::get('fb_test_event_code'));
        $version = Settings::get('fb_graph_version', 'v26.0');

        defer(function () use ($pixel, $token, $payload, $testCode, $version) {
            try {
                $res = Http::timeout(8)->asJson()->post("https://graph.facebook.com/{$version}/{$pixel}/events", array_filter([
                    'data' => [array_filter($payload, fn ($v) => $v !== null)],
                    'access_token' => $token,
                    'test_event_code' => $testCode ?: null,
                ]));
                if ($res->failed()) {
                    Log::warning('Facebook CAPI error', ['status' => $res->status(), 'body' => mb_substr($res->body(), 0, 500)]);
                }
            } catch (\Throwable $e) {
                Log::warning('Facebook CAPI failed: '.$e->getMessage());
            }
        });
    }

    /** Bangladeshi numbers to 8801XXXXXXXXX. */
    private function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone);
        if (str_starts_with($digits, '01')) {
            $digits = '88'.$digits;
        }

        return $digits;
    }
}
