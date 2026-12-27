<?php

require __DIR__ . '/../../includes/api.php';

/** @var mysqli $db */

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $caller = require_token($db, 'read');
    $id = $_GET['id'] ?? '';
    $proposal = is_string($id) ? find_proposal($db, $caller['user_id'], $id) : null;
    if ($proposal === null) {
        api_error(404, 'not_found', 'Proposal not found.');
    }
    api_respond(200, ['proposal' => proposal_for_api($proposal)]);
}

require_method('POST');
$caller = require_token($db, 'propose');

$body = json_decode((string) file_get_contents('php://input'), true);
$customerRef = parse_text(one_line($body['customer_ref'] ?? null), 60);
$lines = parse_sku_lines($body['lines'] ?? null);
if ($customerRef === null || $lines === null) {
    api_error(422, 'invalid_proposal', 'Send customer_ref and lines with sku and quantity, one line per product.');
}

$result = propose_order($db, $caller['user_id'], $customerRef, $lines);
if ($result['proposal'] === null) {
    api_error(409, 'proposal_rejected', (string) $result['error']);
}
api_respond(201, ['proposal' => proposal_for_api($result['proposal'])]);

/**
 * @param array<string, mixed> $proposal
 * @return array<string, mixed>
 */
function proposal_for_api(array $proposal): array
{
    return [
        'id' => $proposal['id'],
        'status' => $proposal['status'],
        'total_cents' => $proposal['total_cents'],
        'order_id' => $proposal['order_id'],
        'approval_url' => env_or('PUBLIC_URL', 'http://localhost:8080') . '/proposals.php',
    ];
}
