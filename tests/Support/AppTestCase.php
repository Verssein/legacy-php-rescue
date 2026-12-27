<?php

declare(strict_types=1);

namespace Tests\Support;

use mysqli;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** Every test drives the real pages over HTTP and checks the result in the real database. */
abstract class AppTestCase extends TestCase
{
    private static ?PhpServer $app = null;

    protected mysqli $db;

    protected function setUp(): void
    {
        $this->db = db_connect();
        setup_database($this->db);
        self::$app ??= new PhpServer(__DIR__ . '/../../public');
    }

    protected function signIn(string $username): Browser
    {
        $browser = new Browser((string) self::$app?->url);
        self::assertSame(303, $browser->login($username)->status, 'Sign-in failed.');

        return $browser;
    }

    protected function anonymous(): Browser
    {
        return new Browser((string) self::$app?->url);
    }

    protected function addProduct(string $sku, int $stock): int
    {
        db_run($this->db, 'INSERT INTO products (sku, name, price_cents, stock) VALUES (?, ?, 1000, ?)', [
            $sku,
            "Test product $sku",
            $stock,
        ]);

        return (int) $this->db->insert_id;
    }

    protected function stockOf(int $productId): int
    {
        return $this->number('SELECT stock FROM products WHERE id = ?', [$productId]);
    }

    /** @param list<int|string> $params */
    protected function number(string $sql, array $params = []): int
    {
        $row = db_one($this->db, $sql, $params) ?? throw new RuntimeException("No row for: $sql");

        return (int) array_values($row)[0];
    }

    /**
     * Sends the requests while this connection holds the product's row lock, and lets go only when
     * all of them are waiting inside the database. That makes the overlap certain instead of likely.
     *
     * @param list<\CurlHandle> $requests
     * @return list<Response>
     */
    protected function sendWhileProductIsLocked(int $productId, array $requests): array
    {
        $observer = db_connect();
        $this->db->begin_transaction();
        db_one($this->db, 'SELECT id FROM products WHERE id = ? FOR UPDATE', [$productId]);

        return Browser::overlap(
            $requests,
            static fn (int $started): bool => $started === count(db_all(
                $observer,
                "SELECT ID FROM information_schema.PROCESSLIST
                WHERE COMMAND IN ('Query', 'Execute') AND TIME_MS > 100
                AND DB = DATABASE() AND ID <> CONNECTION_ID()"
            )),
            function (): void {
                $this->db->commit();
            }
        );
    }
}
