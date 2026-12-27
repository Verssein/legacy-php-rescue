<?php

declare(strict_types=1);

namespace Tests;

use Tests\Support\AppTestCase;

/** Unexpected failures are reported honestly and without internals. See docs/DIAGNOSIS.md, case 5. */
final class ErrorHandlingTest extends AppTestCase
{
    public function testUnexpectedFailureShowsAPlainMessageWithoutInternals(): void
    {
        $product = $this->addProduct('T-1', 10);
        $clerk = $this->signIn('demo-clerk');
        $form = $clerk->hiddenFields('/order_new.php');
        $this->db->query("CREATE TRIGGER always_fail BEFORE INSERT ON order_items FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'internal detail'");

        $response = $clerk->post('/order_new.php', ['customer_ref' => 'PO-1', 'quantity' => [$product => '1']] + $form);

        self::assertSame(500, $response->status);
        self::assertStringNotContainsString('internal detail', $response->body);
        self::assertStringNotContainsString('includes/', $response->body);
    }
}
