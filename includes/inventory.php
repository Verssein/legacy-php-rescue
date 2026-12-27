<?php

/** @return list<array<string, mixed>> */
function list_products(mysqli $db): array
{
    return db_all($db, 'SELECT id, sku, name, price_cents, stock FROM products ORDER BY sku');
}

/** Changes the stock and records who did it. Returns false when the stock would become negative. */
function adjust_stock(mysqli $db, int $userId, int $productId, int $delta, string $reason): bool
{
    $db->begin_transaction();
    try {
        $changed = db_run($db, 'UPDATE products SET stock = stock + ? WHERE id = ? AND stock + ? >= 0', [
            $delta,
            $productId,
            $delta,
        ]);
        if ($changed === 1) {
            db_run(
                $db,
                'INSERT INTO stock_adjustments (product_id, user_id, delta, reason) VALUES (?, ?, ?, ?)',
                [$productId, $userId, $delta, $reason]
            );
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }

    return $changed === 1;
}
