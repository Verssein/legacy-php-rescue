<?php

declare(strict_types=1);

namespace Tests;

use Tests\Support\AppTestCase;
use Tests\Support\Response;

/** Booking shipments with a carrier that is slow, busy, down or unwilling. */
final class FreightTest extends AppTestCase
{
    public function testShipmentIsBookedAndItsTrackingCodeShown(): void
    {
        [$orderId, $response, $page] = $this->bookOrder('PO-1');

        self::assertSame(303, $response->status);
        self::assertSame(1, $this->carrierRecord($orderId)['bookings'] ?? null);
        self::assertStringContainsString($this->trackingCodeOf($orderId), $page);
        self::assertStringNotContainsString('Book shipment', $page);
    }

    public function testBusyCarrierIsRetriedUntilItAnswers(): void
    {
        [$orderId, $response] = $this->bookOrder('SANDBOX-BUSY');

        self::assertSame(303, $response->status);
        self::assertSame(3, $this->carrierRecord($orderId)['requests'] ?? null);
    }

    public function testLostAnswerDoesNotBookASecondShipment(): void
    {
        [$orderId, $response] = $this->bookOrder('SANDBOX-SLOW');

        $record = $this->carrierRecord($orderId);
        self::assertSame(303, $response->status);
        self::assertSame([2, 1], [$record['requests'] ?? null, $record['bookings'] ?? null]);
        self::assertSame($record['tracking_code'] ?? null, $this->trackingCodeOf($orderId));
    }

    public function testCarrierThatStaysDownIsReportedAndTheOrderIsKept(): void
    {
        [$orderId, $response, $page] = $this->bookOrder('SANDBOX-DOWN');

        self::assertSame(502, $response->status);
        self::assertStringContainsString('safe to try again', $response->body);
        self::assertSame(3, $this->carrierRecord($orderId)['requests'] ?? null);
        self::assertStringContainsString('Book shipment', $page);
    }

    public function testOrderNumberReusedAfterADatabaseResetGetsItsOwnShipment(): void
    {
        [$oldId] = $this->bookOrder('PO-OLD');
        $oldCode = $this->trackingCodeOf($oldId);
        setup_database($this->db);

        [$newId] = $this->bookOrder('PO-NEW');

        self::assertSame($oldId, $newId, 'The reset should have restarted the numbering.');
        self::assertNotSame($oldCode, $this->trackingCodeOf($newId));
    }

    public function testRejectedShipmentIsNotRetried(): void
    {
        [$orderId, $response] = $this->bookOrder('SANDBOX-REJECT');

        $record = $this->carrierRecord($orderId);
        self::assertSame(502, $response->status);
        self::assertStringContainsString('rejected', $response->body);
        self::assertSame([1, 0], [$record['requests'] ?? null, $record['bookings'] ?? null]);
    }

    /** @return array{int, Response, string} order id, answer to the booking and the order page afterwards */
    private function bookOrder(string $reference): array
    {
        $product = $this->addProduct("T-$reference", 10);
        $clerk = $this->signIn('demo-clerk');
        $clerk->post('/order_new.php', ['customer_ref' => $reference, 'quantity' => [$product => '3']]
            + $clerk->hiddenFields('/order_new.php'));
        $orderId = $this->number('SELECT MAX(id) FROM orders');
        $view = "/order_view.php?id=$orderId";

        $response = $clerk->post('/order_ship.php', $clerk->hiddenFields($view));

        return [$orderId, $response, $clerk->get($view)->body];
    }

    private function trackingCodeOf(int $orderId): string
    {
        return (string) (db_one($this->db, 'SELECT tracking_code FROM orders WHERE id = ?', [$orderId])['tracking_code']
            ?? '');
    }
}
