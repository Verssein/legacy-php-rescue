<?php

declare(strict_types=1);

namespace Tests;

use Tests\Support\AppTestCase;

/** Sending the same order again must not create it again. See docs/DIAGNOSIS.md, case 2. */
final class OrderRetryTest extends AppTestCase
{
    public function testResendingTheSameFormCreatesOneOrderAndDeductsOnce(): void
    {
        $product = $this->addProduct('T-1', 10);
        $clerk = $this->signIn('demo-clerk');
        $form = ['customer_ref' => 'PO-1', 'quantity' => [$product => '3']]
            + $clerk->hiddenFields('/order_new.php');

        $first = $clerk->post('/order_new.php', $form);
        $retry = $clerk->post('/order_new.php', $form);

        self::assertSame(
            ['stock' => 7, 'orders' => 1],
            ['stock' => $this->stockOf($product), 'orders' => $this->number('SELECT COUNT(*) FROM orders')]
        );
        self::assertSame([303, 303], [$first->status, $retry->status]);
        self::assertSame($first->location, $retry->location);
    }
}
