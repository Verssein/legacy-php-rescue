<?php

require __DIR__ . '/../includes/bootstrap.php';

/** @var mysqli $db */

$user = require_login();

page_header('Inventory');
?>
<table>
    <thead><tr><th>SKU</th><th>Product</th><th class="num">Price</th><th class="num">In stock</th>
        <?php if ($user['role'] === 'manager') : ?>
        <th></th>
        <?php endif; ?></tr></thead>
    <tbody>
    <?php foreach (list_products($db) as $product) : ?>
        <tr>
            <td><?= h($product['sku']) ?></td>
            <td><?= h($product['name']) ?></td>
            <td class="num"><?= money($product['price_cents']) ?></td>
            <td class="num <?= $product['stock'] < 0 ? 'negative' : '' ?>"><?= h($product['stock']) ?></td>
            <?php if ($user['role'] === 'manager') : ?>
            <td><a href="/stock_adjust.php?id=<?= h($product['id']) ?>">Adjust</a></td>
            <?php endif; ?>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php
page_footer();
