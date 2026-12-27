<?php

/** Returns the whole number the person typed, or null when it is anything else or out of range. */
function parse_int(mixed $value, int $min, int $max): ?int
{
    $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);

    return $number === false ? null : $number;
}

/** Returns the trimmed text, or null when it is empty, too long or not valid text. */
function parse_text(mixed $value, int $maxLength): ?string
{
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
        return null;
    }
    $text = trim($value);

    return $text === '' || mb_strlen($text) > $maxLength ? null : $text;
}

/**
 * Reads the quantity fields of the order form. Blank and zero mean "not ordered".
 *
 * @return array<int, int>|null product id => quantity, or null when any field is invalid
 */
function parse_order_lines(mixed $quantities): ?array
{
    if (!is_array($quantities)) {
        return null;
    }
    $lines = [];
    foreach ($quantities as $productId => $value) {
        if ($value === '') {
            continue;
        }
        $quantity = parse_int($value, 0, 10000);
        if (!is_int($productId) || $quantity === null) {
            return null;
        }
        if ($quantity > 0) {
            $lines[$productId] = $quantity;
        }
    }

    return $lines === [] ? null : $lines;
}

/** Puts text on one line without invisible characters, so that it cannot pass for part of a page. */
function one_line(mixed $value): ?string
{
    return is_string($value) ? preg_replace('/[\p{C}\p{Z}\s]+/u', ' ', $value) : null;
}

/**
 * Reads order lines sent by a program.
 *
 * @return array<string, int>|null SKU => quantity, or null when any line is invalid or a product is repeated
 */
function parse_sku_lines(mixed $value): ?array
{
    if (!is_array($value) || $value === [] || count($value) > 20) {
        return null;
    }
    $lines = [];
    foreach ($value as $line) {
        $sku = parse_text($line['sku'] ?? null, 20);
        $quantity = parse_int($line['quantity'] ?? null, 1, 10000);
        if ($sku === null || $quantity === null || isset($lines[$sku])) {
            return null;
        }
        $lines[$sku] = $quantity;
    }

    return $lines;
}
