<?php

/** Eg 5400 seconds as "1h 30m", and "1h 30m", "90min" or "1.5h" typed. */

const DURATION_UNITS = ['d' => 86400, 'h' => 3600, 'm' => 60, 's' => 1];

/** Typed spellings => DURATION_UNITS key. */
const DURATION_WORDS = [
    'd' => 'd', 'day' => 'd', 'days' => 'd',
    'h' => 'h', 'hr' => 'h', 'hrs' => 'h', 'hour' => 'h', 'hours' => 'h',
    'm' => 'm', 'min' => 'm', 'mins' => 'm', 'minute' => 'm', 'minutes' => 'm',
    's' => 's', 'sec' => 's', 'secs' => 's', 'second' => 's', 'seconds' => 's',
];

/** The attribute units it works with => seconds. */
const DURATION_ATTRIBUTE_UNITS = ['s' => 1, 'min' => 60, 'h' => 3600];

return [
    'label'  => 'Duration (1h 30m)',
    'units'  => array_keys(DURATION_ATTRIBUTE_UNITS),
    'format' => static function (float $number, string $unit): string {
        $seconds = $number * DURATION_ATTRIBUTE_UNITS[$unit];

        if (abs($seconds) < 60) {
            return formatScaledNumber($seconds) . 's';
        }

        // The two largest parts, eg 1h 30m rather than 1h 30m 5s.
        $remaining = (int)round(abs($seconds));
        $parts = [];

        foreach (DURATION_UNITS as $symbol => $size) {
            if ($remaining >= $size && count($parts) < 2) {
                $parts[] = intdiv($remaining, $size) . $symbol;
                $remaining %= $size;
            } elseif ($parts) {
                break;
            }
        }

        return ($seconds < 0 ? '-' : '') . implode(' ', $parts);
    },
    'parse'  => static function (string $text, string $unit): ?float {
        $text = mb_strtolower(trim($text));

        if (!preg_match('/^(\s*\d+(\.\d+)?\s*[a-z]+)+$/', $text)) {
            return null;
        }

        preg_match_all('/(\d+(?:\.\d+)?)\s*([a-z]+)/', $text, $matches, PREG_SET_ORDER);
        $seconds = 0.0;

        foreach ($matches as [, $number, $word]) {
            if (!isset(DURATION_WORDS[$word])) {
                return null;
            }

            $seconds += (float)$number * DURATION_UNITS[DURATION_WORDS[$word]];
        }

        return $seconds / DURATION_ATTRIBUTE_UNITS[$unit];
    },
];
