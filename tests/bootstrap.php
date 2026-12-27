<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../bin/setup-db.php';

foreach (glob(__DIR__ . '/Support/*.php') ?: [] as $file) {
    require $file;
}
