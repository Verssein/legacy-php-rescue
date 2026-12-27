<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AppTestCase;
use Tests\Support\Response;

/** The JSON API follows the same stock and retry rules as the pages, with its own access rules. */
final class ApiTest extends AppTestCase
{
    private const READ = 'demo-only-read-token';
    private const ORDER = 'demo-only-order-token';
    private const KEY = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    /** @return array<string, array{string}> */
    public static function readPaths(): array
    {
        return [
            'session' => ['/api/session.php'],
            'products' => ['/api/products.php'],
            'order' => ['/api/order.php?id=1'],
        ];
    }

    #[DataProvider('readPaths')]
    public function testUnknownTokenIsRejected(string $path): void
    {
        self::assertSame([401, 'unauthenticated'], $this->failure($this->api('wrong', $path)));
    }

    public function testBrowserSessionDoesNotOpenTheApi(): void
    {
        self::assertSame(401, $this->signIn('demo-manager')->get('/api/products.php')->status);
    }

    public function testReadTokenCannotPlaceOrders(): void
    {
        $product = $this->addProduct('T-1', 10);

        $response = $this->api(self::READ, '/api/orders.php', $this->order($product, 2, 1000), self::KEY);

        self::assertSame([403, 'forbidden'], $this->failure($response));
        self::assertSame(10, $this->stockOf($product));
    }

    public function testRepeatedOrderReturnsTheFirstOne(): void
    {
        $product = $this->addProduct('T-1', 10);

        $first = $this->api(self::ORDER, '/api/orders.php', $this->order($product, 2, 1000), self::KEY);
        $again = $this->api(self::ORDER, '/api/orders.php', $this->order($product, 2, 1000), self::KEY);

        self::assertSame([201, 201], [$first->status, $again->status]);
        self::assertSame($first->body, $again->body);
        self::assertSame(8, $this->stockOf($product));
    }

    public function testOrderIsRejectedWhenThePriceIsNotTheExpectedOne(): void
    {
        $product = $this->addProduct('T-1', 10);

        $response = $this->api(self::ORDER, '/api/orders.php', $this->order($product, 2, 999), self::KEY);

        self::assertSame([409, 'order_rejected'], $this->failure($response));
        self::assertSame(10, $this->stockOf($product));
        self::assertSame(0, $this->number('SELECT COUNT(*) FROM orders'));
    }

    public function testPricesThatChangeInOppositeDirectionsAreNoticed(): void
    {
        $up = $this->addProduct('T-1', 10);
        $down = $this->addProduct('T-2', 10);
        $order = [
            'customer_ref' => 'PO-1',
            'quantity' => [$up => 1, $down => 1],
            'expected_unit_price_cents' => [$up => 1000, $down => 1000],
        ];
        db_run($this->db, 'UPDATE products SET price_cents = 1200 WHERE id = ?', [$up]);
        db_run($this->db, 'UPDATE products SET price_cents = 800 WHERE id = ?', [$down]);

        $response = $this->api(self::ORDER, '/api/orders.php', $order, self::KEY);

        self::assertSame(0, $this->number('SELECT COUNT(*) FROM orders'));
        self::assertSame([409, 'order_rejected'], $this->failure($response));
    }

    public function testInvalidOrdersAreRejected(): void
    {
        $product = $this->addProduct('T-1', 10);
        $good = $this->order($product, 2, 1000);

        $answers = [
            $this->failure($this->api(self::ORDER, '/api/orders.php', $good, 'short')),
            $this->failure($this->api(self::ORDER, '/api/orders.php', ['customer_ref' => ' '] + $good, self::KEY)),
            $this->failure($this->api(self::ORDER, '/api/orders.php', $this->order($product, -2, 1000), self::KEY)),
            $this->failure($this->api(self::ORDER, '/api/orders.php', [], self::KEY)),
        ];

        self::assertSame(
            [[422, 'invalid_key'], [422, 'invalid_order'], [422, 'invalid_order'], [422, 'invalid_order']],
            $answers
        );
        self::assertSame(10, $this->stockOf($product));
    }

    public function testPlacedOrderCanBeRead(): void
    {
        $product = $this->addProduct('T-1', 10);
        $placed = $this->api(self::ORDER, '/api/orders.php', $this->order($product, 2, 1000), self::KEY);
        $orderId = json_decode($placed->body, true)['order_id'];

        $order = json_decode($this->api(self::READ, "/api/order.php?id=$orderId")->body, true)['order'];

        self::assertSame(['PO-1', 'demo-clerk'], [$order['customer_ref'], $order['placed_by']]);
        self::assertSame(
            [['sku' => 'T-1', 'name' => 'Test product T-1', 'quantity' => 2, 'unit_price_cents' => 1000]],
            $order['items']
        );
        self::assertArrayNotHasKey('attempt_key', $order);
    }

    public function testMissingOrderIsNotFound(): void
    {
        self::assertSame([404, 'not_found'], $this->failure($this->api(self::READ, '/api/order.php?id=999')));
    }

    public function testUnexpectedFailureIsPlainJson(): void
    {
        $product = $this->addProduct('T-1', 10);
        $this->db->query("CREATE TRIGGER always_fail BEFORE INSERT ON order_items FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'internal detail'");

        $response = $this->api(self::ORDER, '/api/orders.php', $this->order($product, 1, 1000), self::KEY);

        self::assertSame([500, 'internal_error'], $this->failure($response));
        self::assertStringNotContainsString('internal detail', $response->body);
    }

    /** @return array<string, mixed> */
    private function order(int $productId, int $quantity, int $unitPriceCents): array
    {
        return [
            'customer_ref' => 'PO-1',
            'quantity' => [$productId => $quantity],
            'expected_unit_price_cents' => [$productId => $unitPriceCents],
        ];
    }

    /** @return array{int, string|null} */
    private function failure(Response $response): array
    {
        return [$response->status, json_decode($response->body, true)['error']['code'] ?? null];
    }
}
