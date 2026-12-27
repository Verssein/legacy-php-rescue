<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AppTestCase;
use Tests\Support\Response;

/** What programs can read, and what they get when they cannot. */
final class ApiTest extends AppTestCase
{
    private const READ = 'demo-only-read-token';

    /** @return array<string, array{string}> */
    public static function readPaths(): array
    {
        return [
            'session' => ['/api/session.php'],
            'products' => ['/api/products.php'],
            'order' => ['/api/order.php?id=1'],
            'proposal' => ['/api/proposals.php?id=1'],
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

    public function testOrderCanBeRead(): void
    {
        $product = $this->addProduct('T-1', 10);
        $clerk = $this->signIn('demo-clerk');
        $clerk->post('/order_new.php', ['customer_ref' => 'PO-1', 'quantity' => [$product => '2']]
            + $clerk->hiddenFields('/order_new.php'));
        $orderId = $this->number('SELECT MAX(id) FROM orders');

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
        $this->db->query('ALTER TABLE products RENAME TO products_gone');

        $response = $this->api(self::READ, '/api/products.php');

        self::assertSame([500, 'internal_error'], $this->failure($response));
        self::assertStringNotContainsString('products', $response->body);
    }

    /** @return array{int, string|null} */
    private function failure(Response $response): array
    {
        return [$response->status, json_decode($response->body, true)['error']['code'] ?? null];
    }
}
