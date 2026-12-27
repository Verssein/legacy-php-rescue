<?php

require __DIR__ . '/../includes/bootstrap.php';

/** @var mysqli $db */

$user = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $attemptKey = (string) ($_POST['attempt_key'] ?? '');
    if (preg_match('/\A[0-9a-f]{32}\z/', $attemptKey) !== 1) {
        render_error(422, 'This form is out of date. Open a new order form and try again.');
    }
    $lines = [];
    foreach ((array) ($_POST['quantity'] ?? []) as $productId => $quantity) {
        if ((int) $quantity !== 0) {
            $lines[(int) $productId] = (int) $quantity;
        }
    }
    $result = create_order($db, $user['id'], (string) ($_POST['customer_ref'] ?? ''), $lines, $attemptKey);
    if ($result['error'] !== null) {
        render_error(409, $result['error']);
    }
    header('Location: /order_view.php?id=' . $result['order_id'], true, 303);
    exit;
}

page_header('New order');
?>
<form method="post">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <input type="hidden" name="attempt_key" value="<?= h(bin2hex(random_bytes(16))) ?>">
    <label>Customer reference <input name="customer_ref" maxlength="60" required></label>
    <table>
        <thead><tr><th>SKU</th><th>Product</th><th class="num">In stock</th><th class="num">Quantity</th></tr></thead>
        <tbody>
        <?php foreach (list_products($db) as $product) : ?>
            <tr>
                <td><?= h($product['sku']) ?></td>
                <td><?= h($product['name']) ?></td>
                <td class="num"><?= h($product['stock']) ?></td>
                <td class="num"><input class="qty" type="number" min="0" name="quantity[<?= h($product['id']) ?>]"
                    aria-label="Quantity of <?= h($product['name']) ?>"></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <button>Place order</button>
</form>
<?php
page_footer();
