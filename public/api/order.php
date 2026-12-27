<?php

require __DIR__ . '/../../includes/api.php';

/** @var mysqli $db */

require_method('GET');
require_token($db, 'read');

$orderId = parse_int($_GET['id'] ?? null, 1, PHP_INT_MAX);
$order = $orderId === null ? null : find_order($db, $orderId);
if ($order === null) {
    api_error(404, 'not_found', 'Order not found.');
}

api_respond(200, ['order' => [
    'id' => $order['id'],
    'customer_ref' => $order['customer_ref'],
    'placed_by' => $order['username'],
    'created_at' => $order['created_at'],
    'tracking_code' => $order['tracking_code'],
    'items' => $order['items'],
]]);
