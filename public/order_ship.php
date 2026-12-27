<?php

require __DIR__ . '/../includes/bootstrap.php';

/** @var mysqli $db */

require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    render_error(405, 'Use the button on the order page.');
}
require_csrf();

$order = find_order($db, (int) ($_POST['id'] ?? 0));
if ($order === null) {
    render_error(404, 'Order not found.');
}

if ($order['tracking_code'] === null) {
    // No transaction is open here: a slow carrier must not hold database locks.
    $units = (int) array_sum(array_column($order['items'], 'quantity'));
    $result = book_shipment(
        env_or('FREIGHT_URL', 'http://freight:8090'),
        shipment_key($db, $order['id']),
        $order['customer_ref'],
        $units
    );
    if ($result['error'] !== null) {
        render_error(502, $result['error']);
    }
    db_run($db, 'UPDATE orders SET tracking_code = ? WHERE id = ?', [$result['tracking_code'], $order['id']]);
}
header('Location: /order_view.php?id=' . $order['id'], true, 303);
