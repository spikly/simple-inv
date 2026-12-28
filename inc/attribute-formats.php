<?php

/**
 * Formats: how a numeric attribute's values are shown and typed, eg Weight
 * stored in grams showing 1500 as 1.5kg and accepting "1.5kg" as 1500.
 *
 * Each is a file in inc/formats/, its name (eg metric-weight.php) the key
 * stored on the attribute. It returns:
 *   'label'  => shown on the attributes screen
 *   'units'  => the attribute units it works with, or null for any
 *   'format' => fn (float $number, string $unit): string, the stored number in
 *               the attribute's unit as text
 *   'parse'  => optional fn (string $text, string $unit): ?float, typed text as
 *               a number in the attribute's unit, null if not understood
 * Most can be built with unitScaleFormat().
 */

const ATTRIBUTE_FORMATS_DIR = __DIR__ . '/formats';

/** A number with a unit after it, eg "1.5 kg", "1,500g" or "5 fl oz". */
const ATTRIBUTE_QUANTITY_PATTERN = '/^(-?(?:\d{1,3}(?:,\d{3})+|\d+)(?:\.\d*)?|-?\.\d+)\s*(.*)$/u';

/** Key => definition, ordered by label. */
function attributeFormats(): array
{
    static $formats = null;

    if ($formats === null) {
        $formats = [];

        foreach (glob(ATTRIBUTE_FORMATS_DIR . '/*.php') ?: [] as $file) {
            $format = require $file;

            if (!is_array($format) || !is_string($format['label'] ?? null) || !is_callable($format['format'] ?? null)) {
                throw new RuntimeException(basename($file) . ' must return a label and a format function.');
            }

            $formats[basename($file, '.php')] = $format + ['units' => null, 'parse' => null];
        }

        uasort($formats, static fn ($a, $b) => strnatcasecmp($a['label'], $b['label']));
    }

    return $formats;
}

/** Key => label. */
function attributeFormatOptions(): array
{
    return array_map(static fn (array $format) => $format['label'], attributeFormats());
}

/** The attribute's format, or null if it has none it can use: numbers only, in a unit the format knows. */
function attributeFormat(array $attribute): ?array
{
    $format = attributeFormats()[(string)($attribute['attr_format'] ?? '')] ?? null;

    if ($format === null || !isNumericAttribute($attribute) || !attributeFormatTakesUnit($format, $attribute)) {
        return null;
    }

    return $format;
}

function attributeFormatTakesUnit(array $format, array $attribute): bool
{
    return $format['units'] === null || in_array((string)($attribute['attr_unit'] ?? ''), $format['units'], true);
}

function attributeFormatCell(array $row): string
{
    return escapeHtml(attributeFormats()[(string)$row['attr_format']]['label'] ?? '');
}

/** Display precision: enough for parts, without float noise. */
function formatScaledNumber(float $number): string
{
    return rtrim(rtrim(number_format($number, 3, '.', ','), '0'), '.');
}

/** [number, unit text] from eg "1.5kg", or null if it does not start with a number. */
function splitQuantity(string $text): ?array
{
    if (!preg_match(ATTRIBUTE_QUANTITY_PATTERN, trim($text), $match)) {
        return null;
    }

    return [(float)str_replace(',', '', $match[1]), $match[2]];
}

/** Factor for $symbol among $units, matched exactly, else ignoring case if that settles on one. */
function unitFactor(array $units, string $symbol): ?float
{
    if (isset($units[$symbol])) {
        return (float)$units[$symbol];
    }

    $matches = array_filter(
        $units,
        static fn ($unit) => mb_strtolower((string)$unit) === mb_strtolower($symbol),
        ARRAY_FILTER_USE_KEY
    );

    return (count($matches) === 1) ? (float)reset($matches) : null;
}

/**
 * $number in a unit of $factor, shown in the largest of $units (symbol =>
 * factor, smallest first) it is at least one of.
 */
function scaleQuantity(float $number, float $factor, array $units): string
{
    $amount = $number * $factor;
    $chosen = array_key_first($units);

    foreach ($units as $symbol => $unitFactor) {
        // Slightly under, so float error cannot keep 1000nF from showing as 1µF.
        if (abs($amount) >= $unitFactor * (1 - 1e-9)) {
            $chosen = $symbol;
        }
    }

    return quantityText(formatScaledNumber($amount / $units[$chosen]), $chosen);
}

/** Eg "5g", but "5 fl oz": a unit of more than one word reads better spaced. */
function quantityText(string $number, string $unit): string
{
    return $number . (str_contains($unit, ' ') ? ' ' : '') . $unit;
}

/** $text in any of $units as a number in a unit of $factor; a bare number is already in it. */
function parseQuantity(string $text, float $factor, array $units): ?float
{
    $quantity = splitQuantity($text);

    if ($quantity === null) {
        return null;
    }

    [$number, $symbol] = $quantity;

    if ($symbol === '') {
        return $number;
    }

    $unitFactor = unitFactor($units, $symbol);

    return ($unitFactor === null) ? null : $number * $unitFactor / $factor;
}

/**
 * A ladder of units, eg ['g' => 1, 'kg' => 1000]. The attribute's unit must
 * be one of them; $alsoAccepted are understood when typed but never shown.
 */
function unitScaleFormat(string $label, array $units, array $alsoAccepted = []): array
{
    asort($units);

    return [
        'label'  => $label,
        'units'  => array_map('strval', array_keys($units)),
        'format' => static fn (float $number, string $unit): string => ($number == 0)
            ? quantityText('0', $unit)
            : scaleQuantity($number, $units[$unit], $units),
        'parse'  => static fn (string $text, string $unit): ?float => parseQuantity($text, $units[$unit], $units + $alsoAccepted),
    ];
}

/** SI prefix => factor, smallest first. */
const SI_PREFIXES = ['p' => 1e-12, 'n' => 1e-9, 'µ' => 1e-6, 'm' => 1e-3, '' => 1, 'k' => 1e3, 'M' => 1e6, 'G' => 1e9];

/**
 * Prefixed forms of the attribute's unit, eg 4700Ω as 4.7kΩ. A unit already
 * prefixed (eg nF, the usual for capacitors) counts from its prefix.
 */
function siPrefixFormat(string $label): array
{
    return [
        'label'  => $label,
        'units'  => null,
        'format' => static function (float $number, string $unit): string {
            [$factor, $units] = siUnits($unit);

            return ($number == 0) ? quantityText('0', $unit) : scaleQuantity($number, $factor, $units);
        },
        'parse'  => static function (string $text, string $unit): ?float {
            [$factor, $units, $base] = siUnits($unit);

            // µ is awkward to type, and the prefix alone is usual, as in 4.7k.
            $typed = ['u' . $base => SI_PREFIXES['µ'], 'u' => SI_PREFIXES['µ']] + array_diff_key(SI_PREFIXES, ['' => 0]);

            return parseQuantity($text, $factor, $units + $typed);
        },
    ];
}

/** [factor of $unit, prefixed symbol => factor, base symbol] */
function siUnits(string $unit): array
{
    $first = mb_substr($unit, 0, 1);
    $prefix = ($first === 'u') ? 'µ' : $first;
    $prefixed = mb_strlen($unit) > 1 && $prefix !== '' && isset(SI_PREFIXES[$prefix]);
    $base = $prefixed ? mb_substr($unit, 1) : $unit;
    $units = [];

    foreach (SI_PREFIXES as $symbol => $factor) {
        $units[$symbol . $base] = $factor;
    }

    return [$prefixed ? SI_PREFIXES[$prefix] : 1.0, $units, $base];
}
