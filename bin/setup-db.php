<?php

/**
 * Rebuilds the configured database from db/schema.sql, db/migrations and synthetic seed data.
 * Destroys whatever the database holds, so it only accepts the names this project uses.
 */

require __DIR__ . '/../includes/db.php';

const DEMO_PRODUCTS = [
    ['QM-1001', 'Folding step stool', 3450, 40],
    ['QM-1002', 'Canvas tool roll', 1890, 25],
    ['QM-1003', 'Brass hook, pack of 10', 1275, 120],
    ['QM-1004', 'Workshop lamp', 5600, 8],
    ['QM-1005', 'Beeswax polish, 250 ml', 940, 60],
];

function setup_database(mysqli $db): void
{
    $name = (string) (db_one($db, 'SELECT DATABASE() AS name')['name'] ?? '');
    if (!in_array($name, ['rescue', 'rescue_test'], true)) {
        throw new RuntimeException("Refusing to rebuild database '$name'.");
    }

    $db->query('SET FOREIGN_KEY_CHECKS = 0');
    foreach (db_all($db, 'SHOW TABLES') as $row) {
        $db->query('DROP TABLE `' . array_values($row)[0] . '`');
    }
    $db->query('SET FOREIGN_KEY_CHECKS = 1');

    $files = [__DIR__ . '/../db/schema.sql', ...(glob(__DIR__ . '/../db/migrations/*.sql') ?: [])];
    foreach ($files as $file) {
        $db->multi_query((string) file_get_contents($file));
        while ($db->more_results()) {
            $db->next_result();
        }
    }

    // Demo accounts for a local, disposable database. They exist nowhere else.
    foreach (['demo-clerk' => 'clerk', 'demo-manager' => 'manager'] as $username => $role) {
        db_run($db, 'INSERT INTO users (username, password_hash, role) VALUES (?, ?, ?)', [
            $username,
            password_hash('demo-only', PASSWORD_BCRYPT, ['cost' => 4]),
            $role,
        ]);
    }
    foreach (['demo-only-read-token' => 'read', 'demo-only-propose-token' => 'propose'] as $token => $scope) {
        db_run($db, 'INSERT INTO api_tokens (user_id, token_hash, scope)
            SELECT id, ?, ? FROM users WHERE username = ?', [hash('sha256', $token), $scope, 'demo-clerk']);
    }
    foreach (DEMO_PRODUCTS as $product) {
        db_run($db, 'INSERT INTO products (sku, name, price_cents, stock) VALUES (?, ?, ?, ?)', $product);
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    setup_database(db_connect());
    echo "Database ready.\n";
}
