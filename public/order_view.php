<?php

require __DIR__ . '/../includes/bootstrap.php';

/** @var mysqli $db */

require_login();

$order = find_order($db, (int) ($_GET['id'] ?? 0));
if ($order === null) {
    render_error(404, 'Order not found.');
}

page_header('Order #' . $order['id']);
?>
<p>Customer reference: <strong><?= h($order['customer_ref']) ?></strong>.
    Placed by <?= h($order['username']) ?> at <?= h($order['created_at']) ?>.</p>
<table>
    <thead><tr><th>SKU</th><th>Product</th><th class="num">Quantity</th><th class="num">Unit price</th></tr></thead>
    <tbody>
    <?php foreach ($order['items'] as $item) : ?>
        <tr>
            <td><?= h($item['sku']) ?></td>
            <td><?= h($item['name']) ?></td>
            <td class="num"><?= h($item['quantity']) ?></td>
            <td class="num"><?= money($item['unit_price_cents']) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php
page_footer();
