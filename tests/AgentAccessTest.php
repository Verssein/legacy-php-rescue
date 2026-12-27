<?php

declare(strict_types=1);

namespace Tests;

use Tests\Support\AppTestCase;

/** Whoever holds an agent's token, with or without the MCP server, still needs a person. */
final class AgentAccessTest extends AppTestCase
{
    public function testAgentTokenAloneNeverPlacesAnOrder(): void
    {
        $product = $this->addProduct('T-1', 10);

        foreach (['demo-only-read-token', 'demo-only-propose-token', 'demo-only-order-token'] as $token) {
            $this->api($token, '/api/orders.php', [
                'customer_ref' => 'PO-1',
                'quantity' => [$product => 1],
                'expected_unit_price_cents' => [$product => 1000],
            ], str_repeat('a', 32));
            $this->api($token, '/api/proposals.php', [
                'customer_ref' => 'PO-1',
                'lines' => [['sku' => 'T-1', 'quantity' => 1]],
                'status' => 'approved',
            ]);
            $id = db_one($this->db, 'SELECT id FROM order_proposals')['id'] ?? '';
            $this->api($token, '/proposals.php', ['id' => $id, 'decision' => 'approve']);
        }

        self::assertSame(1, $this->number('SELECT COUNT(*) FROM order_proposals'));
        self::assertSame(0, $this->number('SELECT COUNT(*) FROM orders'));
        self::assertSame(10, $this->stockOf($product));
    }
}
