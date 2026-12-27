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

    public function testTwoFormsWithTheSameContentsAreTwoOrders(): void
    {
        $product = $this->addProduct('T-1', 10);
        $clerk = $this->signIn('demo-clerk');
        foreach ([1, 2] as $ignored) {
            $clerk->post('/order_new.php', ['customer_ref' => 'PO-1', 'quantity' => [$product => '3']]
                + $clerk->hiddenFields('/order_new.php'));
        }

        self::assertSame(4, $this->stockOf($product));
        self::assertSame(2, $this->number('SELECT COUNT(*) FROM orders'));
    }

    public function testAUsedFormCannotPlaceADifferentOrder(): void
    {
        $product = $this->addProduct('T-1', 10);
        $clerk = $this->signIn('demo-clerk');
        $hidden = $clerk->hiddenFields('/order_new.php');
        $clerk->post('/order_new.php', ['customer_ref' => 'PO-1', 'quantity' => [$product => '3']] + $hidden);

        $response = $clerk->post('/order_new.php', ['customer_ref' => 'PO-1', 'quantity' => [$product => '4']]
            + $hidden);

        self::assertSame(409, $response->status);
        self::assertSame(7, $this->stockOf($product));
    }

    public function testARejectedFormCanBeCorrectedAndSentAgain(): void
    {
        $product = $this->addProduct('T-1', 2);
        $clerk = $this->signIn('demo-clerk');
        $hidden = $clerk->hiddenFields('/order_new.php');

        $rejected = $clerk->post('/order_new.php', ['customer_ref' => 'PO-1', 'quantity' => [$product => '3']]
            + $hidden);
        $corrected = $clerk->post('/order_new.php', ['customer_ref' => 'PO-1', 'quantity' => [$product => '2']]
            + $hidden);

        self::assertSame([409, 303], [$rejected->status, $corrected->status]);
        self::assertSame(0, $this->stockOf($product));
    }

    public function testSimultaneousCopiesOfOneAttemptCreateOneOrder(): void
    {
        $product = $this->addProduct('T-1', 10);

        $responses = $this->sendWhileProductIsLocked($product, $this->copiesOfOneAttempt($product, '3', 4));

        self::assertSame([303, 303, 303, 303], array_column($responses, 'status'));
        self::assertCount(1, array_unique(array_column($responses, 'location')));
        self::assertSame(7, $this->stockOf($product));
        self::assertSame(1, $this->number('SELECT COUNT(*) FROM orders'));
    }

    public function testSimultaneousCopiesOfARejectedAttemptAreAllRejected(): void
    {
        $product = $this->addProduct('T-1', 1);

        $responses = $this->sendWhileProductIsLocked($product, $this->copiesOfOneAttempt($product, '3', 4));

        self::assertSame([409, 409, 409, 409], array_column($responses, 'status'));
        self::assertSame(1, $this->stockOf($product));
        self::assertSame(0, $this->number('SELECT COUNT(*) FROM orders'));
    }

    public function testAKeyBelongsToThePersonWhoUsedIt(): void
    {
        $product = $this->addProduct('T-1', 10);
        $clerk = $this->signIn('demo-clerk');
        $manager = $this->signIn('demo-manager');
        $order = ['customer_ref' => 'PO-1', 'quantity' => [$product => '3']];
        $hidden = $clerk->hiddenFields('/order_new.php');
        $clerk->post('/order_new.php', $order + $hidden);

        $manager->post('/order_new.php', $order + ['attempt_key' => $hidden['attempt_key']]
            + $manager->hiddenFields('/order_new.php'));

        self::assertSame(4, $this->stockOf($product));
        self::assertSame(2, $this->number('SELECT COUNT(*) FROM orders'));
    }

    public function testAFormWithoutAKeyIsRejected(): void
    {
        $product = $this->addProduct('T-1', 10);
        $clerk = $this->signIn('demo-clerk');
        $hidden = ['attempt_key' => ''] + $clerk->hiddenFields('/order_new.php');

        $response = $clerk->post('/order_new.php', ['customer_ref' => 'PO-1', 'quantity' => [$product => '3']]
            + $hidden);

        self::assertSame(422, $response->status);
        self::assertSame(10, $this->stockOf($product));
    }

    /**
     * The same person and the same form on several devices, so that PHP's session lock does not queue them.
     *
     * @return list<\CurlHandle>
     */
    private function copiesOfOneAttempt(int $productId, string $quantity, int $copies): array
    {
        $requests = [];
        $attemptKey = str_repeat('a1', 16);
        for ($copy = 0; $copy < $copies; $copy++) {
            $clerk = $this->signIn('demo-clerk');
            $requests[] = $clerk->request('/order_new.php', [
                'customer_ref' => 'PO-1',
                'quantity' => [$productId => $quantity],
                'attempt_key' => $attemptKey,
            ] + $clerk->hiddenFields('/order_new.php'));
        }

        return $requests;
    }
}
