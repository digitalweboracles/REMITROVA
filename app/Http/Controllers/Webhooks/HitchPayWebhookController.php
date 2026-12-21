<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessPersistentAccountDeposit;
use App\Models\WebhookEvent;
use App\Services\Payments\HitchPay\HitchPayWebhook;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class HitchPayWebhookController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $secret = (string) config('hitchpay.webhook_secret');
        if ($secret === '') {
            // Never process an event we cannot authenticate.
            Log::error('HitchPay webhook received but HITCHPAY_WEBHOOK_SECRET is not set.');
            return response()->json(['status' => 'error', 'message' => 'webhook secret not configured'], 503);
        }

        $rawBody = $request->getContent();
        $signature = (string) $request->header('x-hitchpay-signature', '');

        if (!HitchPayWebhook::verify($rawBody, $signature, $secret)) {
            Log::warning('HitchPay webhook failed signature verification', ['ip' => $request->ip()]);
            return response()->json(['status' => 'error', 'message' => 'invalid signature'], 401);
        }

        $payload = json_decode($rawBody, true);
        if (!is_array($payload)) {
            return response()->json(['status' => 'error', 'message' => 'invalid json'], 400);
        }

        $eventName = (string) ($payload['event'] ?? 'unknown');
        $isDeposit = HitchPayWebhook::extractDeposit($payload) !== null;
        $dedupeKey = HitchPayWebhook::dedupeKey($payload, $rawBody);

        try {
            $event = WebhookEvent::create([
                'provider' => 'hitchpay',
                'event_type' => $isDeposit ? 'persistent_account_deposit' : $eventName,
                'provider_reference' => $dedupeKey,
                'headers' => [
                    'content-type' => $request->header('content-type'),
                    'user-agent' => $request->header('user-agent'),
                    'x-hitchpay-signature' => $signature,
                ],
                'payload' => $payload,
                'hash_verified' => true,
            ]);
        } catch (QueryException $e) {
            // Same event delivered again (HitchPay retries up to 5 times).
            Log::info('Duplicate HitchPay webhook, already recorded', ['key' => $dedupeKey]);
            return response()->json(['status' => 'ok']);
        }

        Log::info('HitchPay webhook accepted', ['event' => $eventName, 'webhook_event_id' => $event->id]);

        if ($isDeposit) {
            ProcessPersistentAccountDeposit::dispatch($event->id);
        } else {
            // KYC, payment.success (dynamic accounts), transfer updates, etc.
            // are recorded for audit; nothing to credit.
            $event->update(['processed_at' => now(), 'processing_error' => $this->noteFor($eventName, $payload)]);
        }

        return response()->json(['status' => 'ok']);
    }

    private function noteFor(string $eventName, array $payload): ?string
    {
        if (str_contains($eventName, 'kyc')) {
            $status = $payload['data']['kyc_status'] ?? '?';
            $reason = $payload['data']['reason'] ?? null;
            return 'info: KYC update recorded (' . $status . ($reason ? ': ' . $reason : '') . ')';
        }
        return 'info: event recorded, no wallet action for ' . $eventName;
    }
}
