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

        $this->api('demo-only-order-token', '/api/orders.php', [
            'customer_ref' => 'PO-1',
            'quantity' => [$product => 1],
            'expected_unit_price_cents' => [$product => 1000],
        ], str_repeat('a', 32));

        self::assertSame(0, $this->number('SELECT COUNT(*) FROM orders'));
        self::assertSame(10, $this->stockOf($product));
    }
}
