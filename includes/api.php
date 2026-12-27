<?php

/** Entry point for public/api/*.php: JSON in, JSON out, bearer tokens instead of sessions. */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/validation.php';
require_once __DIR__ . '/orders.php';
require_once __DIR__ . '/proposals.php';
require_once __DIR__ . '/inventory.php';

ini_set('display_errors', '0');
set_exception_handler(function (Throwable $e): void {
    error_log((string) $e);
    api_error(500, 'internal_error', 'Something went wrong on our side.');
});

/** @param array<string, mixed> $body */
function api_respond(int $status, array $body): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode($body, JSON_THROW_ON_ERROR);
    exit;
}

function api_error(int $status, string $code, string $message): never
{
    api_respond($status, ['error' => ['code' => $code, 'message' => $message]]);
}

function request_header(string $name): string
{
    // Apache leaves Authorization out of $_SERVER, so all headers are read the same way.
    return array_change_key_case(getallheaders())[strtolower($name)] ?? '';
}

/**
 * Identifies the caller and checks that the token may do this. A token with the "propose" scope can also read.
 *
 * @return array{user_id: int, username: string, scope: string}
 */
function require_token(mysqli $db, string $scope): array
{
    $caller = null;
    if (preg_match('/\ABearer (\S{1,200})\z/', request_header('Authorization'), $match) === 1) {
        $caller = db_one($db, 'SELECT t.user_id, t.scope, u.username
            FROM api_tokens t JOIN users u ON u.id = t.user_id
            WHERE t.token_hash = ?', [hash('sha256', $match[1])]);
    }
    if ($caller === null) {
        api_error(401, 'unauthenticated', 'Send a valid bearer token.');
    }
    if ($scope !== 'read' && $caller['scope'] !== $scope) {
        api_error(403, 'forbidden', "This token does not have the \"$scope\" scope.");
    }

    return ['user_id' => $caller['user_id'], 'username' => $caller['username'], 'scope' => $caller['scope']];
}

function require_method(string $method): void
{
    if ($_SERVER['REQUEST_METHOD'] !== $method) {
        header("Allow: $method");
        api_error(405, 'method_not_allowed', "Use $method.");
    }
}

$db = db_connect();
