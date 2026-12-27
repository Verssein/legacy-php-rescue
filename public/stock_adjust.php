<?php

require __DIR__ . '/../includes/bootstrap.php';

/** @var mysqli $db */

$user = require_role('manager');

$product = db_one($db, 'SELECT id, sku, name, stock FROM products WHERE id = ?', [(int) ($_REQUEST['id'] ?? 0)]);
if ($product === null) {
    render_error(404, 'Product not found.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $delta = parse_int($_POST['delta'] ?? null, -10000, 10000);
    $reason = parse_text($_POST['reason'] ?? null, 120);
    if ($delta === null || $delta === 0 || $reason === null) {
        render_error(422, 'Enter a whole number other than zero and a reason of up to 120 characters.');
    }
    if (!adjust_stock($db, $user['id'], $product['id'], $delta, $reason)) {
        render_error(409, 'That would take the stock below zero.');
    }
    header('Location: /index.php', true, 303);
    exit;
}

page_header('Adjust stock');
?>
<p><?= h($product['sku']) ?>, <?= h($product['name']) ?>. In stock: <strong><?= h($product['stock']) ?></strong>.</p>
<form method="post" class="stack">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <input type="hidden" name="id" value="<?= h($product['id']) ?>">
    <label>Change (use a minus sign to remove units) <input type="number" name="delta" required></label>
    <label>Reason <input name="reason" maxlength="120" required></label>
    <button>Save adjustment</button>
</form>
<?php
page_footer();
