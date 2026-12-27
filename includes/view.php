<?php

function h(string|int|null $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES);
}

function money(int $cents): string
{
    return '$' . number_format($cents / 100, 2);
}

function page_header(string $title): void
{
    $user = current_user();
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($title) ?> | Quillmoor Supply</title>
    <link rel="stylesheet" href="/style.css">
</head>
<body>
<header>
    <a class="brand" href="/index.php">Quillmoor Supply</a>
    <?php if ($user !== null) : ?>
    <nav>
        <a href="/index.php">Inventory</a>
        <a href="/orders.php">Orders</a>
        <a href="/order_new.php">New order</a>
        <a href="/proposals.php">Proposed orders</a>
    </nav>
    <span class="who"><?= h($user['username']) ?> (<?= h($user['role']) ?>) <a href="/logout.php">Sign out</a></span>
    <?php endif; ?>
</header>
<main>
<h1><?= h($title) ?></h1>
    <?php
}

function page_footer(): void
{
    ?>
</main>
<footer>Fictional company. All data on this site is synthetic.</footer>
</body>
</html>
    <?php
}

function render_error(int $status, string $message): never
{
    http_response_code($status);
    page_header('Request not completed');
    echo '<p class="error" role="alert">' . h($message) . '</p>';
    page_footer();
    exit;
}
