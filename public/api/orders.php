<?php

require __DIR__ . '/../../includes/api.php';

/** @var mysqli $db */

require_method('POST');
$caller = require_token($db, 'order');

$attemptKey = request_header('Idempotency-Key');
if (preg_match('/\A[0-9a-f]{32}\z/', $attemptKey) !== 1) {
    api_error(422, 'invalid_key', 'Send an Idempotency-Key of 32 hexadecimal characters.');
}
$body = json_decode((string) file_get_contents('php://input'), true);
$customerRef = parse_text($body['customer_ref'] ?? null, 60);
$lines = parse_order_lines($body['quantity'] ?? null);
$expectedPrices = $body['expected_unit_price_cents'] ?? null;
if ($customerRef === null || $lines === null || !is_array($expectedPrices)) {
    api_error(422, 'invalid_order', 'Send customer_ref, quantity and expected_unit_price_cents by product id.');
}

$result = create_order($db, $caller['user_id'], $customerRef, $lines, $attemptKey, $expectedPrices);
if ($result['error'] !== null) {
    api_error(409, 'order_rejected', $result['error']);
}

api_respond(201, ['order_id' => $result['order_id']]);
