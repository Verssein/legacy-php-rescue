<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AppTestCase;

/** The server rejects what the browser form would never send. See docs/DIAGNOSIS.md, case 4. */
final class InputValidationTest extends AppTestCase
{
    /** @return array<string, array{string}> */
    public static function badQuantities(): array
    {
        return [
            'negative, which would add stock' => ['-5'],
            'fraction' => ['1.5'],
            'text after a number' => ['2 boxes'],
            'above the limit' => ['10001'],
        ];
    }

    #[DataProvider('badQuantities')]
    public function testOrderWithABadQuantityIsRejected(string $quantity): void
    {
        $product = $this->addProduct('T-1', 20000);
        $clerk = $this->signIn('demo-clerk');

        $response = $clerk->post('/order_new.php', [
            'customer_ref' => 'PO-1',
            'quantity' => [$product => $quantity],
        ] + $clerk->hiddenFields('/order_new.php'));

        self::assertSame(20000, $this->stockOf($product));
        self::assertSame(0, $this->number('SELECT COUNT(*) FROM orders'));
        self::assertSame(422, $response->status);
    }

    public function testOrderWithoutLinesIsRejected(): void
    {
        $clerk = $this->signIn('demo-clerk');

        $response = $clerk->post('/order_new.php', ['customer_ref' => 'PO-1']
            + $clerk->hiddenFields('/order_new.php'));

        self::assertSame(0, $this->number('SELECT COUNT(*) FROM orders'));
        self::assertSame(422, $response->status);
    }

    /** @return array<string, array{string}> */
    public static function badReferences(): array
    {
        return ['blank' => ['   '], 'too long' => [str_repeat('x', 61)]];
    }

    #[DataProvider('badReferences')]
    public function testOrderWithABadReferenceIsRejected(string $reference): void
    {
        $product = $this->addProduct('T-1', 10);
        $clerk = $this->signIn('demo-clerk');

        $response = $clerk->post('/order_new.php', [
            'customer_ref' => $reference,
            'quantity' => [$product => '1'],
        ] + $clerk->hiddenFields('/order_new.php'));

        self::assertSame(10, $this->stockOf($product));
        self::assertSame(422, $response->status);
    }

    /** @return array<string, array{string, string}> */
    public static function badAdjustments(): array
    {
        return [
            'text instead of a number' => ['ten', 'Recount'],
            'zero' => ['0', 'Recount'],
            'blank reason' => ['5', '  '],
        ];
    }

    #[DataProvider('badAdjustments')]
    public function testBadStockAdjustmentIsRejected(string $delta, string $reason): void
    {
        $product = $this->addProduct('T-1', 10);
        $manager = $this->signIn('demo-manager');

        $response = $manager->post('/stock_adjust.php', ['delta' => $delta, 'reason' => $reason]
            + $manager->hiddenFields("/stock_adjust.php?id=$product"));

        self::assertSame(10, $this->stockOf($product));
        self::assertSame(0, $this->number('SELECT COUNT(*) FROM stock_adjustments'));
        self::assertSame(422, $response->status);
    }

    public function testAdjustmentCannotTakeStockBelowZero(): void
    {
        $product = $this->addProduct('T-1', 3);
        $manager = $this->signIn('demo-manager');

        $response = $manager->post('/stock_adjust.php', ['delta' => '-4', 'reason' => 'Recount']
            + $manager->hiddenFields("/stock_adjust.php?id=$product"));

        self::assertSame(3, $this->stockOf($product));
        self::assertSame(0, $this->number('SELECT COUNT(*) FROM stock_adjustments'));
        self::assertSame(409, $response->status);
    }
}
