<?php

/** @return array{id: int, username: string, role: string}|null */
function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

/** @return array{id: int, username: string, role: string} */
function require_login(): array
{
    $user = current_user();
    if ($user === null) {
        header('Location: /login.php', true, 303);
        exit;
    }

    return $user;
}

/** @return array{id: int, username: string, role: string} */
function require_role(string $role): array
{
    $user = require_login();
    if ($user['role'] !== $role) {
        render_error(403, 'Your account is not allowed to do this.');
    }

    return $user;
}

function attempt_login(mysqli $db, string $username, string $password): bool
{
    $row = db_one($db, 'SELECT id, username, password_hash, role FROM users WHERE username = ?', [$username]);
    if ($row === null || !password_verify($password, $row['password_hash'])) {
        return false;
    }
    session_regenerate_id(true);
    $_SESSION['user'] = ['id' => (int) $row['id'], 'username' => $row['username'], 'role' => $row['role']];

    return true;
}

function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
}

function require_csrf(): void
{
    $sent = $_POST['csrf'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        render_error(403, 'Your session has expired. Reload the page and try again.');
    }
}
