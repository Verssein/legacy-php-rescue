<?php

require __DIR__ . '/../includes/bootstrap.php';

/** @var mysqli $db */

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    if (attempt_login($db, (string) ($_POST['username'] ?? ''), (string) ($_POST['password'] ?? ''))) {
        header('Location: /index.php', true, 303);
        exit;
    }
    http_response_code(401);
    $error = 'Wrong username or password.';
}

page_header('Sign in');
if ($error !== null) {
    echo '<p class="error" role="alert">' . h($error) . '</p>';
}
?>
<form method="post" class="stack">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <label>Username <input name="username" autocomplete="username" required></label>
    <label>Password <input name="password" type="password" autocomplete="current-password" required></label>
    <button>Sign in</button>
</form>
<?php
page_footer();
