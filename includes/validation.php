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
