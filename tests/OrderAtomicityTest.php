<?php

declare(strict_types=1);

namespace Tests;

use Tests\Support\AppTestCase;

/** An order and its stock movement happen completely or not at all. See docs/DIAGNOSIS.md, case 1. */
final class OrderAtomicityTest extends AppTestCase
{
    public function testRejectedOrderLeavesNothingBehindSoTheCorrectedRetryDeductsOnce(): void
    {
        $plenty = $this->addProduct('T-1', 10);
        $scarce = $this->addProduct('T-2', 1);
        $clerk = $this->signIn('demo-clerk');

        $rejected = $clerk->post('/order_new.php', [
            'customer_ref' => 'PO-1',
            'quantity' => [$plenty => '4', $scarce => '2'],
        ] + $clerk->hiddenFields('/order_new.php'));
        $corrected = $clerk->post('/order_new.php', [
            'customer_ref' => 'PO-1',
            'quantity' => [$plenty => '4', $scarce => '1'],
        ] + $clerk->hiddenFields('/order_new.php'));

        self::assertSame([409, 303], [$rejected->status, $corrected->status]);
        self::assertSame(
            ['T-1 stock' => 6, 'T-2 stock' => 0, 'orders' => 1],
            [
                'T-1 stock' => $this->stockOf($plenty),
                'T-2 stock' => $this->stockOf($scarce),
                'orders' => $this->number('SELECT COUNT(*) FROM orders'),
            ]
        );
    }

    public function testTwoSimultaneousOrdersCannotBothTakeTheLastUnit(): void
    {
        $product = $this->addProduct('T-1', 1);
        $requests = [];
        foreach (['PO-A', 'PO-B'] as $reference) {
            $clerk = $this->signIn('demo-clerk');
            $requests[] = $clerk->request('/order_new.php', [
                'customer_ref' => $reference,
                'quantity' => [$product => '1'],
            ] + $clerk->hiddenFields('/order_new.php'));
        }

        $responses = $this->sendWhileProductIsLocked($product, $requests);

        $statuses = array_map(static fn ($response): int => $response->status, $responses);
        sort($statuses);
        self::assertSame(0, $this->stockOf($product), 'Stock was oversold.');
        self::assertSame([303, 409], $statuses);
        self::assertSame(1, $this->number('SELECT COUNT(*) FROM orders'));
    }

    public function testOrderThatHadToWaitDoesNotTrustStockItReadEarlier(): void
    {
        $first = $this->addProduct('T-1', 10);
        $lastUnit = $this->addProduct('T-2', 1);
        $slow = $this->signIn('demo-clerk');
        $quick = $this->signIn('demo-clerk');
        $waiting = $slow->request('/order_new.php', [
            'customer_ref' => 'PO-SLOW',
            'quantity' => [$first => '1', $lastUnit => '1'],
        ] + $slow->hiddenFields('/order_new.php'));

        // The slow order is stuck on its first line while somebody else buys the unit its second line needs.
        [$response] = $this->sendWhileProductIsLocked($first, [$waiting], function () use ($quick, $lastUnit): void {
            $bought = $quick->post('/order_new.php', ['customer_ref' => 'PO-QUICK', 'quantity' => [$lastUnit => '1']]
                + $quick->hiddenFields('/order_new.php'));
            self::assertSame(303, $bought->status);
        });

        self::assertSame(0, $this->stockOf($lastUnit), 'Stock was oversold.');
        self::assertSame(409, $response->status);
        self::assertSame(10, $this->stockOf($first));
    }

    public function testDatabaseFailureHalfwayThroughUndoesTheWholeOrder(): void
    {
        $first = $this->addProduct('T-1', 10);
        $second = $this->addProduct('T-2', 10);
        $this->db->query("CREATE TRIGGER fail_second_line BEFORE INSERT ON order_items FOR EACH ROW
            IF NEW.product_id = $second THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'simulated failure'; END IF");
        $clerk = $this->signIn('demo-clerk');

        $clerk->post('/order_new.php', [
            'customer_ref' => 'PO-1',
            'quantity' => [$first => '4', $second => '1'],
        ] + $clerk->hiddenFields('/order_new.php'));

        self::assertSame(10, $this->stockOf($first));
        self::assertSame(0, $this->number('SELECT COUNT(*) FROM orders'));
    }
}
