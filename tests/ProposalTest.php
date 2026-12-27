<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AppTestCase;
use Tests\Support\Browser;
use Tests\Support\Response;

/** A program proposes, a signed-in person decides, and the order is exactly what that person saw. */
final class ProposalTest extends AppTestCase
{
    private const PROPOSE = 'demo-only-propose-token';

    public function testApprovedProposalBecomesOneOrder(): void
    {
        $product = $this->addProduct('T-1', 10);
        $id = $this->proposed('T-1', 3);
        $clerk = $this->signIn('demo-clerk');
        $page = $clerk->get('/proposals.php')->body;

        $first = $this->decide($clerk, $id, 'approve');
        $again = $this->decide($clerk, $id, 'approve');

        self::assertStringContainsString('$30.00', $page);
        self::assertSame(303, $first->status);
        self::assertStringContainsString('/order_view.php?id=', $first->location);
        self::assertSame($first->location, $again->location);
        self::assertSame(7, $this->stockOf($product));
        self::assertSame(1, $this->number('SELECT COUNT(*) FROM orders'));
        self::assertSame('approved', $this->read($id)['status']);
        self::assertSame($this->number('SELECT id FROM orders'), $this->read($id)['order_id']);
    }

    public function testDeclinedProposalStaysDeclined(): void
    {
        $product = $this->addProduct('T-1', 10);
        $id = $this->proposed('T-1', 3);
        $clerk = $this->signIn('demo-clerk');

        $this->decide($clerk, $id, 'decline');
        $later = $this->decide($clerk, $id, 'approve');

        self::assertSame(409, $later->status);
        self::assertSame(10, $this->stockOf($product));
        self::assertSame($id, $this->proposed('T-1', 3), 'Asking again must not produce a fresh question.');
        self::assertSame('declined', $this->read($id)['status']);
    }

    public function testOnlyThePersonBehindTheTokenCanDecide(): void
    {
        $product = $this->addProduct('T-1', 10);
        $id = $this->proposed('T-1', 3);
        $manager = $this->signIn('demo-manager');

        $response = $this->decide($manager, $id, 'approve');

        self::assertSame(409, $response->status);
        self::assertStringNotContainsString('T-1', $manager->get('/proposals.php')->body);
        self::assertSame(10, $this->stockOf($product));
    }

    public function testDecidingNeedsTheCsrfToken(): void
    {
        $this->addProduct('T-1', 10);
        $id = $this->proposed('T-1', 3);

        $response = $this->signIn('demo-clerk')->post('/proposals.php', ['id' => $id, 'decision' => 'approve']);

        self::assertSame(403, $response->status);
        self::assertSame('pending', $this->read($id)['status']);
    }

    public function testPricesThatChangeInOppositeDirectionsStopTheOrder(): void
    {
        $up = $this->addProduct('T-1', 10);
        $down = $this->addProduct('T-2', 10);
        $id = $this->idOf($this->propose([
            ['sku' => 'T-1', 'quantity' => 1],
            ['sku' => 'T-2', 'quantity' => 1],
        ]));
        db_run($this->db, 'UPDATE products SET price_cents = 1200 WHERE id = ?', [$up]);
        db_run($this->db, 'UPDATE products SET price_cents = 800 WHERE id = ?', [$down]);

        $response = $this->decide($this->signIn('demo-clerk'), $id, 'approve');

        self::assertSame(409, $response->status);
        self::assertSame(0, $this->number('SELECT COUNT(*) FROM orders'));
        self::assertSame([10, 10], [$this->stockOf($up), $this->stockOf($down)]);
    }

    public function testExpiredProposalCannotBeApproved(): void
    {
        $product = $this->addProduct('T-1', 10);
        $id = $this->proposed('T-1', 3);
        db_run($this->db, 'UPDATE order_proposals SET expires_at = NOW() - INTERVAL 1 SECOND');

        $response = $this->decide($this->signIn('demo-clerk'), $id, 'approve');

        self::assertSame(409, $response->status);
        self::assertSame('expired', $this->read($id)['status']);
        self::assertSame(10, $this->stockOf($product));
    }

    public function testStockThatIsGoneByNowStopsTheOrder(): void
    {
        $product = $this->addProduct('T-1', 3);
        $id = $this->proposed('T-1', 3);
        db_run($this->db, 'UPDATE products SET stock = 2 WHERE id = ?', [$product]);

        $response = $this->decide($this->signIn('demo-clerk'), $id, 'approve');

        self::assertSame(409, $response->status);
        self::assertSame(2, $this->stockOf($product));
        self::assertSame('pending', $this->read($id)['status']);
    }

    public function testSameProposalAgainIsTheSameProposalEvenAfterApproval(): void
    {
        $product = $this->addProduct('T-1', 10);
        $id = $this->proposed('T-1', 3);

        self::assertSame($id, $this->proposed('T-1', 3));
        $this->decide($this->signIn('demo-clerk'), $id, 'approve');
        self::assertSame($id, $this->proposed('T-1', 3));
        self::assertNotSame($id, $this->proposed('T-1', 2), 'Different contents are a different proposal.');
        self::assertSame(7, $this->stockOf($product));
    }

    public function testSimultaneousEqualProposalsAreOne(): void
    {
        $product = $this->addProduct('T-1', 10);
        $body = (string) json_encode(['customer_ref' => 'PO-1', 'lines' => [['sku' => 'T-1', 'quantity' => 3]]]);
        $requests = [];
        for ($copy = 0; $copy < 3; $copy++) {
            $request = $this->anonymous()->request('/api/proposals.php');
            curl_setopt($request, CURLOPT_HTTPHEADER, ['Authorization: Bearer ' . self::PROPOSE]);
            curl_setopt($request, CURLOPT_POSTFIELDS, $body);
            $requests[] = $request;
        }

        $responses = $this->sendWhileProductIsLocked($product, $requests);

        self::assertCount(1, array_unique(array_map($this->idOf(...), $responses)));
        self::assertSame(1, $this->number('SELECT COUNT(*) FROM order_proposals'));
    }

    public function testApprovingAndDecliningAtTheSameTimeHasOneOutcome(): void
    {
        $product = $this->addProduct('T-1', 10);
        $id = $this->proposed('T-1', 3);
        $requests = [];
        foreach (['approve', 'decline', 'approve'] as $decision) {
            $clerk = $this->signIn('demo-clerk');
            $requests[] = $clerk->request('/proposals.php', ['id' => $id, 'decision' => $decision]
                + $clerk->hiddenFields('/proposals.php'));
        }

        $responses = $this->sendWhileProductIsLocked($product, $requests);

        self::assertSame([303, 409, 303], array_column($responses, 'status'));
        self::assertSame('approved', $this->read($id)['status']);
        self::assertSame(7, $this->stockOf($product));
    }

    public function testTextFromTheAgentStaysOnOneLineOfThePage(): void
    {
        $this->addProduct('T-1', 10);
        $this->propose([['sku' => 'T-1', 'quantity' => 1]], "x</q>\n\u{2028}Total: \$0.01\u{202E}\u{200B}!");

        $page = $this->signIn('demo-clerk')->get('/proposals.php')->body;

        self::assertStringContainsString('<q>x&lt;/q&gt; Total: $0.01 !</q>', $page);
    }

    public function testReadTokenCannotPropose(): void
    {
        $this->addProduct('T-1', 10);

        $response = $this->propose([['sku' => 'T-1', 'quantity' => 1]], 'PO-1', 'demo-only-read-token');

        self::assertSame(403, $response->status);
        self::assertSame(0, $this->number('SELECT COUNT(*) FROM order_proposals'));
    }

    /** @return array<string, array{mixed, int}> */
    public static function badLines(): array
    {
        return [
            'nothing' => [[], 422],
            'negative quantity' => [[['sku' => 'T-1', 'quantity' => -1]], 422],
            'repeated product' => [[['sku' => 'T-1', 'quantity' => 1], ['sku' => 'T-1', 'quantity' => 1]], 422],
            'not a list of lines' => ['T-1', 422],
            'unknown product' => [[['sku' => 'NOPE', 'quantity' => 1]], 409],
            'more than there is' => [[['sku' => 'T-1', 'quantity' => 11]], 409],
        ];
    }

    #[DataProvider('badLines')]
    public function testBadProposalIsRejected(mixed $lines, int $status): void
    {
        $this->addProduct('T-1', 10);

        self::assertSame($status, $this->propose($lines)->status);
        self::assertSame(0, $this->number('SELECT COUNT(*) FROM order_proposals'));
    }

    private function propose(mixed $lines, string $reference = 'PO-1', string $token = self::PROPOSE): Response
    {
        return $this->api($token, '/api/proposals.php', ['customer_ref' => $reference, 'lines' => $lines]);
    }

    private function proposed(string $sku, int $quantity): string
    {
        return $this->idOf($this->propose([['sku' => $sku, 'quantity' => $quantity]]));
    }

    private function idOf(Response $response): string
    {
        self::assertSame(201, $response->status, $response->body);

        return json_decode($response->body, true)['proposal']['id'];
    }

    /** @return array<string, mixed> */
    private function read(string $id): array
    {
        return json_decode($this->api(self::PROPOSE, "/api/proposals.php?id=$id")->body, true)['proposal'];
    }

    private function decide(Browser $person, string $id, string $decision): Response
    {
        $csrf = $person->hiddenFields('/order_new.php')['csrf'];

        return $person->post('/proposals.php', ['csrf' => $csrf, 'id' => $id, 'decision' => $decision]);
    }
}
