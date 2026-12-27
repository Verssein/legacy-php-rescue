<?php

declare(strict_types=1);

namespace Tests;

use Tests\Support\AppTestCase;

/** Behaviour that already worked and that the fixes must not change. */
final class CurrentBehaviourTest extends AppTestCase
{
    public function testPagesSendAnonymousVisitorsToSignIn(): void
    {
        foreach (['/index.php', '/orders.php', '/order_new.php', '/order_view.php', '/stock_adjust.php'] as $page) {
            $response = $this->anonymous()->get($page);

            self::assertSame(303, $response->status, $page);
            self::assertStringEndsWith('/login.php', $response->location, $page);
        }
    }

    public function testWrongPasswordIsRejected(): void
    {
        $browser = $this->anonymous();

        self::assertSame(401, $browser->login('demo-clerk', 'wrong')->status);
        self::assertSame(303, $browser->get('/index.php')->status);
    }

    public function testClerkPlacesAnOrderAndStockGoesDown(): void
    {
        $stool = $this->addProduct('T-1', 10);
        $lamp = $this->addProduct('T-2', 5);
        $clerk = $this->signIn('demo-clerk');

        $response = $clerk->post('/order_new.php', [
            'customer_ref' => 'PO-77',
            'quantity' => [$stool => '3', $lamp => '1'],
        ] + $clerk->hiddenFields('/order_new.php'));

        self::assertSame(303, $response->status);
        self::assertSame(7, $this->stockOf($stool));
        self::assertSame(4, $this->stockOf($lamp));
        $page = $clerk->get((string) strstr($response->location, '/order_view.php'));
        self::assertStringContainsString('PO-77', $page->body);
        self::assertStringContainsString('T-2', $page->body);
    }

    public function testManagerAdjustsStockAndLeavesAnAuditRow(): void
    {
        $product = $this->addProduct('T-1', 10);
        $manager = $this->signIn('demo-manager');
        $form = "/stock_adjust.php?id=$product";

        $response = $manager->post('/stock_adjust.php', ['delta' => '-4', 'reason' => 'Damaged in transit']
            + $manager->hiddenFields($form));

        self::assertSame(303, $response->status);
        self::assertSame(6, $this->stockOf($product));
        self::assertSame(1, $this->number(
            'SELECT COUNT(*) FROM stock_adjustments WHERE product_id = ? AND delta = -4 AND reason = ?',
            [$product, 'Damaged in transit']
        ));
    }

    public function testPostWithoutCsrfTokenIsRejected(): void
    {
        $product = $this->addProduct('T-1', 10);
        $manager = $this->signIn('demo-manager');

        $response = $manager->post('/stock_adjust.php', ['id' => $product, 'delta' => '5', 'reason' => 'x']);

        self::assertSame(403, $response->status);
        self::assertSame(10, $this->stockOf($product));
    }
}
