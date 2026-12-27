<?php

require __DIR__ . '/../includes/bootstrap.php';

/** @var mysqli $db */

require_login();

page_header('Orders');
?>
<table>
    <thead><tr><th>Order</th><th>Customer reference</th><th>Placed by</th><th>Placed at</th>
        <th class="num">Total</th></tr></thead>
    <tbody>
    <?php foreach (list_orders($db) as $order) : ?>
        <tr>
            <td><a href="/order_view.php?id=<?= h($order['id']) ?>">#<?= h($order['id']) ?></a></td>
            <td><?= h($order['customer_ref']) ?></td>
            <td><?= h($order['username']) ?></td>
            <td><?= h($order['created_at']) ?></td>
            <td class="num"><?= money((int) $order['total_cents']) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php
page_footer();
