<?php

declare(strict_types=1);

namespace Tests;

use Tests\Support\AppTestCase;

/** Only managers may adjust stock, whatever the menu shows. See docs/DIAGNOSIS.md, case 3. */
final class StockPermissionTest extends AppTestCase
{
    public function testClerkCannotAdjustStockByPostingDirectly(): void
    {
        $product = $this->addProduct('T-1', 10);
        $clerk = $this->signIn('demo-clerk');
        $csrf = $clerk->hiddenFields('/order_new.php')['csrf'];

        $response = $clerk->post('/stock_adjust.php', [
            'csrf' => $csrf,
            'id' => $product,
            'delta' => '500',
            'reason' => 'Clerk was here',
        ]);

        self::assertSame(10, $this->stockOf($product));
        self::assertSame(0, $this->number('SELECT COUNT(*) FROM stock_adjustments'));
        self::assertSame(403, $response->status);
    }

    public function testClerkCannotOpenTheAdjustmentForm(): void
    {
        $product = $this->addProduct('T-1', 10);

        $response = $this->signIn('demo-clerk')->get("/stock_adjust.php?id=$product");

        self::assertSame(403, $response->status);
    }
}
