<?php

require __DIR__ . '/../../includes/api.php';

/** @var mysqli $db */

require_method('GET');
$caller = require_token($db, 'read');

api_respond(200, ['username' => $caller['username'], 'scope' => $caller['scope']]);
