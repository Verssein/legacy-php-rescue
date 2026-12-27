<?php

require __DIR__ . '/../includes/bootstrap.php';

/** @var mysqli $db */

$user = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $decision = $_POST['decision'] ?? null;
    if (!in_array($decision, ['approve', 'decline'], true) || !is_string($_POST['id'] ?? null)) {
        render_error(422, 'Choose approve or decline.');
    }
    $result = decide_proposal($db, $user['id'], $_POST['id'], $decision === 'approve');
    if ($result['error'] !== null) {
        render_error(409, $result['error']);
    }
    $target = $result['order_id'] === null ? '/proposals.php' : '/order_view.php?id=' . $result['order_id'];
    header("Location: $target", true, 303);
    exit;
}

$proposals = open_proposals($db, $user['id']);
page_header('Proposed orders');
if ($proposals === []) {
    echo '<p>There is nothing to decide.</p>';
}
foreach ($proposals as $proposal) :
    ?>
<section class="proposal">
    <h2>Your agent wants to order for <?= money($proposal['total_cents']) ?></h2>
    <table>
        <thead><tr><th>SKU</th><th>Product</th><th class="num">Quantity</th><th class="num">Unit price</th></tr></thead>
        <tbody>
        <?php foreach ($proposal['items'] as $item) : ?>
            <tr>
                <td><?= h($item['sku']) ?></td>
                <td><?= h($item['name']) ?></td>
                <td class="num"><?= h($item['quantity']) ?></td>
                <td class="num"><?= money($item['unit_price_cents']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <p>Customer reference, as written by the agent: <q><?= h($proposal['customer_ref']) ?></q></p>
    <form method="post">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="id" value="<?= h($proposal['id']) ?>">
        <button name="decision" value="approve">Approve and place the order</button>
        <button name="decision" value="decline" class="secondary">Decline</button>
    </form>
</section>
    <?php
endforeach;
page_footer();
