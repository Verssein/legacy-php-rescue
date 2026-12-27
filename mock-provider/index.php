<?php

/**
 * Stand-in for "Larkspur Freight", a carrier that does not exist.
 *
 * POST /v1/shipments   books a shipment. Repeating an Idempotency-Key returns the first booking.
 * GET  /v1/shipments   lists what each key caused, for tests and demos.
 *
 * Like many sandbox APIs, it misbehaves on request, depending on the reference:
 *   SANDBOX-BUSY     answers 503 twice, then works
 *   SANDBOX-SLOW     books the shipment, but the first answer arrives too late
 *   SANDBOX-DOWN     always answers 503
 *   SANDBOX-REJECT   answers 422
 *
 * Run it with: php -S 127.0.0.1:8090 mock-provider/index.php
 */

/** @param array<mixed> $body */
function respond(int $status, array $body): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($body, JSON_THROW_ON_ERROR);
    exit;
}

if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) !== '/v1/shipments') {
    respond(404, ['error' => 'not_found']);
}

$file = fopen(getenv('MOCK_STATE_FILE') ?: sys_get_temp_dir() . '/larkspur-freight.json', 'c+');
if ($file === false) {
    respond(500, ['error' => 'no_storage']);
}
flock($file, LOCK_EX);
$state = json_decode(stream_get_contents($file) ?: '{}', true);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    respond(200, $state);
}

$key = $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? '';
$request = json_decode((string) file_get_contents('php://input'), true);
$reference = $request['reference'] ?? '';
$units = $request['units'] ?? 0;
if ($key === '' || !is_string($reference) || !is_int($units) || $units < 1) {
    respond(422, ['error' => 'invalid_shipment']);
}

$entry = $state[$key] ?? ['requests' => 0, 'bookings' => 0, 'tracking_code' => null];
$entry['requests']++;
$busy = $reference === 'SANDBOX-DOWN' || ($reference === 'SANDBOX-BUSY' && $entry['requests'] <= 2);
$rejected = $reference === 'SANDBOX-REJECT';
if (!$busy && !$rejected && $entry['tracking_code'] === null) {
    $entry['bookings']++;
    $entry['tracking_code'] = 'LF-' . strtoupper(bin2hex(random_bytes(5)));
}
$state[$key] = $entry;
ftruncate($file, 0);
rewind($file);
fwrite($file, json_encode($state, JSON_THROW_ON_ERROR));
fflush($file);
flock($file, LOCK_UN);

if ($rejected) {
    respond(422, ['error' => 'address_not_served']);
}
if ($busy) {
    respond(503, ['error' => 'busy']);
}
if ($reference === 'SANDBOX-SLOW' && $entry['requests'] === 1) {
    sleep(3);
}
respond(201, ['tracking_code' => $entry['tracking_code']]);
