<?php

namespace App\Services\Payments\HitchPay;

/**
 * Pure helpers for HitchPay webhooks (no framework dependencies, so they are
 * easy to test).
 *
 * Signature (per HitchPay docs): header `x-hitchpay-signature` =
 * "sha256=" . hex(HMAC-SHA256(raw request body, webhook secret)).
 */
class HitchPayWebhook
{
    /** Events that mean "money arrived in a customer's NUBAN". */
    public const DEPOSIT_EVENTS = ['virtual_account.credit', 'wallet.funded'];

    public static function verify(string $rawBody, string $signatureHeader, string $secret): bool
    {
        $signatureHeader = trim($signatureHeader);
        if ($secret === '' || $signatureHeader === '') {
            return false;
        }

        $hex = hash_hmac('sha256', $rawBody, $secret);

        // Documented form is "sha256=<hex>"; tolerate a bare hex digest too.
        return hash_equals('sha256=' . $hex, $signatureHeader)
            || hash_equals($hex, $signatureHeader);
    }

    /**
     * Pull the fields we need out of a deposit event.
     *
     * @return array{account:string,amount:string,reference:string,currency:?string,derived_reference:bool}|null
     *         null when the event is not a usable deposit event.
     */
    public static function extractDeposit(array $payload): ?array
    {
        $event = $payload['event'] ?? null;
        $data = $payload['data'] ?? null;

        if (!in_array($event, self::DEPOSIT_EVENTS, true) || !is_array($data)) {
            return null;
        }

        $account = isset($data['account_number']) ? trim((string) $data['account_number']) : '';
        // Net amount actually credited to our HitchPay wallet when given
        // (virtual_account.credit), otherwise the gross amount.
        $rawAmount = $data['amount_credited'] ?? $data['amount'] ?? null;
        $amount = self::toDecimalString($rawAmount);

        if ($account === '' || $amount === null) {
            return null;
        }

        $derived = false;
        $reference = isset($data['reference']) ? trim((string) $data['reference']) : '';
        if ($reference === '') {
            // wallet.funded examples carry no transaction id. Derive a stable
            // key so a re-delivered webhook is not credited twice.
            $when = $data['paid_at'] ?? $payload['sent_at'] ?? '';
            $reference = 'derived:' . sha1(implode('|', [
                $data['customer_uuid'] ?? '', $account, $amount, $when,
            ]));
            $derived = true;
        }

        return [
            'account' => $account,
            'amount' => $amount,
            'reference' => $reference,
            'currency' => isset($data['currency']) ? strtoupper((string) $data['currency']) : null,
            'derived_reference' => $derived,
        ];
    }

    /** Stable de-duplication key for any event (used as provider_reference). */
    public static function dedupeKey(array $payload, string $rawBody): string
    {
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $deposit = self::extractDeposit($payload);
        if ($deposit) {
            return $deposit['reference'];
        }

        $event = (string) ($payload['event'] ?? 'unknown');
        if (!empty($data['reference'])) {
            return $event . ':' . $data['reference'];
        }

        return $event . ':' . sha1($rawBody);
    }

    public static function toDecimalString(mixed $value): ?string
    {
        if (is_int($value)) {
            return (string) $value;
        }
        if (is_float($value)) {
            return number_format($value, 4, '.', '');
        }
        if (is_string($value)) {
            $clean = str_replace(',', '', trim($value));
            return is_numeric($clean) ? $clean : null;
        }
        return null;
    }
}
