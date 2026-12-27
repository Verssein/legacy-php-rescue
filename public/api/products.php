<?php

require __DIR__ . '/../../includes/api.php';

/** @var mysqli $db */

require_method('GET');
require_token($db, 'read');

api_respond(200, ['products' => list_products($db)]);
