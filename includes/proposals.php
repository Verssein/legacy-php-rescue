<?php

/**
 * Orders suggested by a program. The program can create and read them. Only the person whose token it uses can
 * approve one, signed in on the website, and only then does it become an order.
 */

const PROPOSAL_MINUTES = 30;

/**
 * Stores a proposal with the current prices, or returns the one that already exists.
 *
 * The same contents within the lifetime of a proposal are the same proposal, whatever was decided about it. So a
 * program that lost an answer, or forgot everything, can ask again without causing a second order.
 *
 * @param array<string, int> $lines SKU => quantity
 * @return array{proposal: array<string, mixed>|null, error: string|null}
 */
function propose_order(mysqli $db, int $userId, string $customerRef, array $lines): array
{
    ksort($lines);
    $items = [];
    $available = [];
    foreach ($lines as $sku => $quantity) {
        $product = db_one($db, 'SELECT id, price_cents, stock FROM products WHERE sku = ?', [$sku]);
        if ($product === null) {
            return ['proposal' => null, 'error' => "There is no product with SKU $sku."];
        }
        $items[] = [$product['id'], $quantity, $product['price_cents']];
        $available[$sku] = $product['stock'];
    }
    $hash = hash('sha256', json_encode([$customerRef, $items], JSON_THROW_ON_ERROR));

    $db->begin_transaction();
    try {
        // One proposal at a time per person. Otherwise two equal requests could both find nothing and insert.
        db_one($db, 'SELECT id FROM users WHERE id = ? FOR UPDATE', [$userId]);
        $existing = db_one($db, 'SELECT id FROM order_proposals
            WHERE user_id = ? AND content_hash = ? AND expires_at > NOW()', [$userId, $hash]);
        if ($existing !== null) {
            $db->rollback();

            return ['proposal' => find_proposal($db, $userId, $existing['id']), 'error' => null];
        }
        foreach ($lines as $sku => $quantity) {
            if ($available[$sku] < $quantity) {
                $db->rollback();

                return ['proposal' => null, 'error' => "Only {$available[$sku]} of $sku in stock."];
            }
        }
        $id = bin2hex(random_bytes(16));
        db_run($db, 'INSERT INTO order_proposals (id, user_id, customer_ref, content_hash, expires_at)
            VALUES (?, ?, ?, ?, NOW() + INTERVAL ? MINUTE)', [$id, $userId, $customerRef, $hash, PROPOSAL_MINUTES]);
        foreach ($items as [$productId, $quantity, $price]) {
            db_run($db, 'INSERT INTO order_proposal_items (proposal_id, product_id, quantity, unit_price_cents)
                VALUES (?, ?, ?, ?)', [$id, $productId, $quantity, $price]);
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }

    return ['proposal' => find_proposal($db, $userId, $id), 'error' => null];
}

/** @return array<string, mixed>|null */
function find_proposal(mysqli $db, int $userId, string $id): ?array
{
    $proposal = db_one($db, "SELECT id, customer_ref, order_id, expires_at,
            IF(status = 'pending' AND expires_at <= NOW(), 'expired', status) AS status
        FROM order_proposals WHERE id = ? AND user_id = ?", [$id, $userId]);
    if ($proposal === null) {
        return null;
    }
    $proposal['items'] = db_all($db, 'SELECT p.sku, p.name, i.product_id, i.quantity, i.unit_price_cents
        FROM order_proposal_items i JOIN products p ON p.id = i.product_id
        WHERE i.proposal_id = ? ORDER BY p.sku', [$id]);
    $proposal['total_cents'] = 0;
    foreach ($proposal['items'] as $item) {
        $proposal['total_cents'] += $item['quantity'] * $item['unit_price_cents'];
    }

    return $proposal;
}

/** @return list<array<string, mixed>> */
function open_proposals(mysqli $db, int $userId): array
{
    $rows = db_all($db, "SELECT id FROM order_proposals
        WHERE user_id = ? AND status = 'pending' AND expires_at > NOW() ORDER BY created_at", [$userId]);

    return array_values(array_filter(array_map(
        fn (array $row): ?array => find_proposal($db, $userId, $row['id']),
        $rows
    )));
}

/**
 * Turns a proposal into an order at exactly the proposed prices, or records that it was declined.
 * Deciding again changes nothing and reports the first decision.
 *
 * @return array{order_id: int|null, error: string|null} neither when the proposal is declined
 */
function decide_proposal(mysqli $db, int $userId, string $id, bool $approve): array
{
    $db->begin_transaction();
    try {
        db_one($db, 'SELECT id FROM order_proposals WHERE id = ? AND user_id = ? FOR UPDATE', [$id, $userId]);
        $proposal = find_proposal($db, $userId, $id);
        $result = ['order_id' => $proposal['order_id'] ?? null, 'error' => null];

        if ($proposal === null || $proposal['status'] === 'expired') {
            $result['error'] = 'This proposal does not exist or has expired.';
        } elseif ($proposal['status'] === 'declined' && $approve) {
            $result['error'] = 'This proposal was already declined.';
        } elseif ($proposal['status'] === 'approved' && !$approve) {
            $result['error'] = "This proposal was already approved as order #{$proposal['order_id']}.";
        } elseif ($proposal['status'] === 'pending') {
            if ($approve) {
                $result = write_order(
                    $db,
                    $userId,
                    $proposal['customer_ref'],
                    // In the order of the product ids, like every other order.
                    order_lines($proposal['items'], 'quantity'),
                    $id,
                    hash('sha256', $id),
                    order_lines($proposal['items'], 'unit_price_cents')
                );
            }
            if ($result['error'] === null) {
                db_run($db, 'UPDATE order_proposals SET status = ?, decided_at = NOW(), order_id = ? WHERE id = ?', [
                    $approve ? 'approved' : 'declined',
                    $result['order_id'],
                    $id,
                ]);
            }
        }
        $result['error'] === null ? $db->commit() : $db->rollback();
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }

    return $result;
}

/**
 * @param list<array<string, mixed>> $items
 * @return array<int, int> product id => the chosen column
 */
function order_lines(array $items, string $column): array
{
    $lines = array_column($items, $column, 'product_id');
    ksort($lines);

    return $lines;
}
