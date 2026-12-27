<?php

const FREIGHT_TRIES = 3;

/**
 * Books a shipment with the carrier's REST API.
 *
 * A timeout does not say whether the carrier booked the shipment, so every try for an order must send the
 * same key. See shipment_key(). Only failures that may pass are retried: no answer, 429 and 5xx.
 *
 * @return array{tracking_code: string|null, error: string|null}
 */
function book_shipment(string $baseUrl, string $idempotencyKey, string $reference, int $units): array
{
    for ($try = 1; $try <= FREIGHT_TRIES; $try++) {
        if ($try > 1) {
            usleep(100_000 * 2 ** ($try - 2));
        }
        [$status, $body] = freight_post(
            $baseUrl . '/v1/shipments',
            ['reference' => $reference, 'units' => $units],
            $idempotencyKey
        );
        if ($status === 201) {
            $code = json_decode($body, true)['tracking_code'] ?? null;
            if (is_string($code) && preg_match('/\A[A-Z0-9-]{1,40}\z/', $code) === 1) {
                return ['tracking_code' => $code, 'error' => null];
            }
            error_log("Freight: unreadable answer for shipment $idempotencyKey.");

            return ['tracking_code' => null, 'error' => 'The carrier sent an answer we could not read.'];
        }
        error_log("Freight: try $try for shipment $idempotencyKey ended with status $status.");
        if ($status !== 0 && $status !== 429 && $status < 500) {
            return ['tracking_code' => null, 'error' => 'The carrier rejected this shipment.'];
        }
    }

    return ['tracking_code' => null, 'error' => 'The carrier is not answering. It is safe to try again later.'];
}

/**
 * @param non-empty-string $url
 * @param non-empty-array<string, int|string> $payload
 * @return array{int, string} status (0 when there was no complete answer) and body
 */
function freight_post(string $url, array $payload, string $idempotencyKey): array
{
    $curl = curl_init();
    curl_setopt_array($curl, [
        CURLOPT_URL => $url,
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', "Idempotency-Key: $idempotencyKey"],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 1,
        CURLOPT_TIMEOUT => 2,
    ]);
    $body = curl_exec($curl);

    return is_string($body) ? [curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $body] : [0, ''];
}
