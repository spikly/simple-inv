<?php

/** Item attributes, eg Thread Size: each item holds at most one value per attribute. */

const ATTRIBUTE_VALUE_MAX_LENGTH = 191;

/** Starts each attribute's CSV heading, so one called eg Notes cannot clash. */
const ATTRIBUTE_CSV_PREFIX = 'Attribute: ';

/** The query string key, as in ?attr[5]=M6. */
const ATTRIBUTE_FILTER_PARAM = 'attr';

/** attr_project values. Only a numeric attribute can be totalled. */
const ATTRIBUTE_PROJECT_SHOW = 1;

const ATTRIBUTE_PROJECT_TOTAL = 2;

const ATTRIBUTE_PROJECT_OPTIONS = [
    '0'                     => 'No',
    ATTRIBUTE_PROJECT_SHOW  => 'Show',
    ATTRIBUTE_PROJECT_TOTAL => 'Show and Total',
];

/** A plain decimal: no thousands separators or exponents, which CAST would misread. */
const ATTRIBUTE_NUMBER_PATTERN = '/^-?(\d+(\.\d*)?|\.\d+)$/';

/** What stored numbers are compared and totalled as; fine enough for eg 100nF held in farads. */
const ATTRIBUTE_NUMBER_SQL = 'DECIMAL(40,12)';

/** Id => row, ordered by name. Cached, as the filters and form ask more than once. */
function attributes(): array
{
    static $attributes = null;

    if ($attributes === null) {
        $attributes = array_column(
            dbAll('SELECT attr_id, attr_name, attr_filterable, attr_numeric, attr_project, attr_unit, attr_format
                   FROM inv_attributes ORDER BY attr_name asc'),
            null,
            'attr_id'
        );
    }

    return $attributes;
}

function attributeFilterableCell(array $row): string
{
    return $row['attr_filterable'] ? 'Yes' : 'No';
}

function attributeProjectCell(array $row): string
{
    return ATTRIBUTE_PROJECT_OPTIONS[(int)$row['attr_project']] ?? 'No';
}

function attributeUnitCell(array $row): string
{
    return escapeHtml((string)$row['attr_unit']);
}

function attributeNumericCell(array $row): string
{
    return $row['attr_numeric'] ? 'Numbers' : 'Text';
}

/** Matched ignoring case, as an import heading is. */
function attributeNamed(string $name): ?array
{
    foreach (attributes() as $attribute) {
        if (mb_strtolower($attribute['attr_name']) === mb_strtolower($name)) {
            return $attribute;
        }
    }

    return null;
}

function isNumericAttribute(array $attribute): bool
{
    return !empty($attribute['attr_numeric']);
}

function isTotalledAttribute(array $attribute): bool
{
    return (int)($attribute['attr_project'] ?? 0) === ATTRIBUTE_PROJECT_TOTAL;
}

/** Eg "Weight (g)". Raw text. */
function attributeLabel(array $attribute): string
{
    return $attribute['attr_name'] . (($attribute['attr_unit'] ?? '') !== '' ? ' (' . $attribute['attr_unit'] . ')' : '');
}

/** For the item form's picker, so a row added there is labelled with its unit. */
function attributeOptions(): array
{
    return array_map('attributeLabel', attributes());
}

/** Eg "5g", or "1.5kg" through its format. $value is as stored, or a float such as a total. Raw text. */
function formatAttributeValue(array $attribute, string|float $value): string
{
    $format = attributeFormat($attribute);
    $unit = (string)($attribute['attr_unit'] ?? '');

    if ($format !== null && (is_float($value) || preg_match(ATTRIBUTE_NUMBER_PATTERN, $value))) {
        return $format['format']((float)$value, $unit);
    }

    return (is_float($value) ? formatAttributeNumber($value) : $value) . $unit;
}

/** Totals keep the detail of small values but drop trailing zeros. */
function formatAttributeNumber(float $number): string
{
    return rtrim(rtrim(number_format($number, 6, '.', ','), '0'), '.');
}

/**
 * The number in $value with any trailing unit taken off, so "5g" and "5 g"
 * read as 5 when the unit is g; through its format, "1.5kg" reads as 1500.
 * Null when it is not a number.
 */
function attributeNumber(array $attribute, string $value): ?string
{
    $typed = trim($value);
    $value = $typed;
    $unit = (string)($attribute['attr_unit'] ?? '');

    if ($unit !== '' && mb_strtolower(mb_substr($value, -mb_strlen($unit))) === mb_strtolower($unit)) {
        $value = rtrim(mb_substr($value, 0, -mb_strlen($unit)));
    }

    if (preg_match(ATTRIBUTE_NUMBER_PATTERN, $value)) {
        return $value;
    }

    $parse = attributeFormat($attribute)['parse'] ?? null;
    $number = $parse ? $parse($typed, $unit) : null;

    return ($number === null || !is_finite($number)) ? null : plainAttributeNumber($number);
}

/** A float as ATTRIBUTE_NUMBER_PATTERN text, to the precision ATTRIBUTE_NUMBER_SQL keeps. */
function plainAttributeNumber(float $number): string
{
    $text = rtrim(rtrim(sprintf('%.12F', $number), '0'), '.');

    return ($text === '-0') ? '0' : $text;
}

/** The value as stored: a numeric attribute's number, or the text as given. Null when invalid. */
function normaliseAttributeValue(array $attribute, string $value): ?string
{
    return ($value !== '' && isNumericAttribute($attribute)) ? attributeNumber($attribute, $value) : $value;
}

function attributeSettingsErrors(array $values): array
{
    $errors = [];
    $format = attributeFormats()[(string)$values['attr_format']] ?? null;

    if ((int)$values['attr_project'] === ATTRIBUTE_PROJECT_TOTAL && !isNumericAttribute($values)) {
        $errors['attr_project'] = 'Only an attribute whose values are numbers can be totalled.';
    }

    if ($format !== null && !isNumericAttribute($values)) {
        $errors['attr_format'] = 'Only an attribute whose values are numbers can have a format.';
    } elseif ($format !== null && !attributeFormatTakesUnit($format, $values)) {
        $errors['attr_unit'] = escapeHtml($format['label']) . ' needs the unit to be one of: '
            . escapeHtml(implode(', ', $format['units'])) . '.';
    }

    return $errors;
}

/** A form, an import or an edit to the attribute itself all reject the same values. */
function attributeNumberError(array $attribute): string
{
    return $attribute['attr_name'] . ' must be a number, eg 5'
        . (($attribute['attr_unit'] ?? '') !== '' ? ' or 5' . $attribute['attr_unit'] : '');
}

/** Switching to numbers needs every value held to be one. */
function attributeNumberGuard($id, array $values): ?string
{
    if (!isNumericAttribute($values)) {
        return null;
    }

    $problems = [];

    foreach (attributeValuesHeld($id) as $row) {
        if (attributeNumber($values, $row['attr_value']) === null) {
            $problems[] = '&ldquo;' . escapeHtml($row['item_name']) . '&rdquo; holds &ldquo;'
                . escapeHtml($row['attr_value']) . '&rdquo;';
        }
    }

    if (!$problems) {
        return null;
    }

    $shown = array_slice($problems, 0, 5);
    $rest = count($problems) - count($shown);

    return 'To hold numbers, every value must be a number' . (($values['attr_unit'] ?? '') !== ''
            ? ', with or without ' . escapeHtml($values['attr_unit']) . ' after it' : '')
        . '. ' . implode('; ', $shown) . ($rest > 0 ? '; and ' . $rest . ' more' : '')
        . '. Change ' . (count($problems) === 1 ? 'it' : 'them') . ' first.';
}

/** Takes the unit off a numeric attribute's values, eg "5g" becomes "5". Runs after the guard. */
function attributeNumberApply($id, array $values): void
{
    if (!isNumericAttribute($values)) {
        return;
    }

    foreach (attributeValuesHeld($id) as $row) {
        $number = attributeNumber($values, $row['attr_value']);

        if ($number !== null && $number !== $row['attr_value']) {
            dbRun(
                'UPDATE inv_item_attributes SET attr_value = :value WHERE item_id = :item_id AND attr_id = :attr_id',
                ['value' => $number, 'item_id' => $row['item_id'], 'attr_id' => $id]
            );
        }
    }
}

function attributeValuesHeld($id): array
{
    return dbAll(
        'SELECT ia.item_id, ia.attr_value, i.item_name
         FROM inv_item_attributes ia
         INNER JOIN inv_items i ON i.item_id = ia.item_id
         WHERE ia.attr_id = :id
         ORDER BY i.item_name asc',
        ['id' => $id]
    );
}

function attributeNameCell(array $row): string
{
    return '<a href="index.php?page=edit-attribute&attribute_id=' . (int)$row['attr_id'] . '">'
        . escapeHtml($row['attr_name']) . '</a>';
}

/** Id => value as submitted, for known attributes only, so a stale form cannot save one since deleted. */
function itemAttributeInput(array $post): array
{
    $input = $post['attributes'] ?? [];
    $values = [];

    if (!is_array($input)) {
        return [];
    }

    foreach ($input as $id => $value) {
        if (isset(attributes()[$id]) && is_string($value)) {
            $values[(int)$id] = trim($value);
        }
    }

    return $values;
}

/** Field => message, keyed so the offending row is marked. */
function validateItemAttributes(array $post): array
{
    $errors = [];

    foreach (itemAttributeInput($post) as $id => $value) {
        $attribute = attributes()[$id];

        if (mb_strlen($value) > ATTRIBUTE_VALUE_MAX_LENGTH) {
            $errors['attribute_' . $id] = escapeHtml($attribute['attr_name'])
                . ' cannot be longer than ' . ATTRIBUTE_VALUE_MAX_LENGTH . ' characters';
        } elseif (normaliseAttributeValue($attribute, $value) === null) {
            $errors['attribute_' . $id] = escapeHtml(attributeNumberError($attribute));
        }
    }

    return $errors;
}

/** Replaces the item's values with the form's; a blank value removes it. */
function saveItemAttributes($itemId, array $post): void
{
    $values = [];

    // Validated already, so every value normalises.
    foreach (itemAttributeInput($post) as $id => $value) {
        $values[$id] = normaliseAttributeValue(attributes()[$id], $value);
    }

    writeItemAttributes($itemId, $values);
}

/** $values is attribute id => value, ids already checked. Blank values are left out. */
function writeItemAttributes($itemId, array $values): void
{
    dbRun('DELETE FROM inv_item_attributes WHERE item_id = ?', [$itemId]);

    $values = array_filter($values, static fn ($value) => $value !== '');

    if (!$values) {
        return;
    }

    $params = [];

    foreach ($values as $id => $value) {
        array_push($params, $itemId, $id, $value);
    }

    dbRun(
        'INSERT INTO inv_item_attributes (item_id, attr_id, attr_value) VALUES '
        . implode(', ', array_fill(0, count($values), '(?, ?, ?)')),
        $params
    );
}

/** Each attribute's row plus attr_value, ordered by name. */
function fetchItemAttributes($itemId): array
{
    return dbAll(
        'SELECT a.attr_id, a.attr_name, a.attr_filterable, a.attr_numeric, a.attr_project, a.attr_unit, a.attr_format,
                ia.attr_value
         FROM inv_item_attributes ia
         INNER JOIN inv_attributes a ON a.attr_id = ia.attr_id
         WHERE ia.item_id = :item_id
         ORDER BY a.attr_name asc',
        ['item_id' => $itemId]
    );
}

/** Item id => attribute id => value, for the export. */
function fetchAttributeValuesFor(array $itemIds): array
{
    $itemIds = array_filter(array_map('intval', $itemIds));

    if (!$itemIds) {
        return [];
    }

    $values = [];

    // Cast to integers, so safe to inline.
    foreach (dbAll(
        'SELECT item_id, attr_id, attr_value FROM inv_item_attributes
         WHERE item_id IN (' . implode(',', $itemIds) . ')'
    ) as $row) {
        $values[$row['item_id']][$row['attr_id']] = $row['attr_value'];
    }

    return $values;
}

/** Id => value, the shape the item form posts. */
function itemAttributeFormValues($itemId): array
{
    return array_column(fetchItemAttributes($itemId), 'attr_value', 'attr_id');
}

/**
 * Attribute id => its distinct values in natural order (M3 before M10).
 * $filterableOnly and $kind narrow it for the filter bar.
 */
function attributeValuesInUse(bool $filterableOnly = false, ?string $kind = null): array
{
    $where = [];
    $params = [];

    if ($filterableOnly) {
        $where[] = 'a.attr_filterable = 1';
    }

    if ($kind !== null) {
        $where[] = ITEM_KIND_FILTER;
        $params['item_kind'] = $kind;
    }

    $rows = dbAll(
        'SELECT DISTINCT ia.attr_id, ia.attr_value
         FROM inv_item_attributes ia
         INNER JOIN inv_attributes a ON a.attr_id = ia.attr_id
         INNER JOIN inv_items i ON i.item_id = ia.item_id'
        . ($where ? ' WHERE ' . implode(' AND ', $where) : ''),
        $params
    );

    $values = [];

    foreach ($rows as $row) {
        $values[$row['attr_id']][] = $row['attr_value'];
    }

    foreach ($values as &$list) {
        usort($list, 'strnatcasecmp');
    }

    return $values;
}

/**
 * Filterable attribute id => what to match, from the query string: a value for
 * text (?attr[5]=M6), or ['min' => ?string, 'max' => ?string] for numbers
 * (?attr[7][min]=20&attr[7][max]=50). Anything unusable is ignored.
 */
function attributeFilters(): array
{
    $requested = $_GET[ATTRIBUTE_FILTER_PARAM] ?? [];
    $filters = [];

    if (!is_array($requested)) {
        return [];
    }

    foreach ($requested as $id => $value) {
        $attribute = attributes()[$id] ?? null;

        if (empty($attribute['attr_filterable'])) {
            continue;
        }

        if (isNumericAttribute($attribute)) {
            $range = [];

            foreach (['min', 'max'] as $end) {
                $range[$end] = is_array($value) && is_string($value[$end] ?? null)
                    ? attributeNumber($attribute, $value[$end])
                    : null;
            }

            if ($range['min'] !== null || $range['max'] !== null) {
                $filters[(int)$id] = $range;
            }
        } elseif (is_string($value) && trim($value) !== '') {
            $filters[(int)$id] = trim($value);
        }
    }

    return $filters;
}

/** Returns [clauses, params] for itemFilters(). */
function attributeFilterClauses(): array
{
    $clauses = [];
    $params = [];

    // The id is a known attribute's, cast to an integer, so safe to inline.
    foreach (attributeFilters() as $id => $filter) {
        $match = 'fia.attr_value = :attr_value_' . $id;

        if (is_array($filter)) {
            $match = [];

            foreach (['min' => '>=', 'max' => '<='] as $end => $operator) {
                if ($filter[$end] !== null) {
                    $match[] = 'CAST(fia.attr_value AS ' . ATTRIBUTE_NUMBER_SQL . ') ' . $operator . ' :attr_' . $end . '_' . $id;
                    $params['attr_' . $end . '_' . $id] = $filter[$end];
                }
            }

            $match = implode(' AND ', $match);
        } else {
            $params['attr_value_' . $id] = $filter;
        }

        $clauses[] = 'EXISTS (SELECT 1 FROM inv_item_attributes fia WHERE fia.item_id = i.item_id'
            . ' AND fia.attr_id = ' . $id . ' AND ' . $match . ')';
    }

    return [$clauses, $params];
}

/** Eg "M6", "20mm to 50mm", "20mm or more". Raw text. */
function attributeFilterText(array $attribute, $filter): string
{
    if (!is_array($filter)) {
        return formatAttributeValue($attribute, $filter);
    }

    $min = ($filter['min'] === null) ? null : formatAttributeValue($attribute, $filter['min']);
    $max = ($filter['max'] === null) ? null : formatAttributeValue($attribute, $filter['max']);

    if ($min !== null && $max !== null) {
        return ($min === $max) ? $min : $min . ' to ' . $max;
    }

    return ($min !== null) ? $min . ' or more' : $max . ' or less';
}

/** Returns [chips, query string]; see itemFilterSummary(). */
function attributeFilterSummary(): array
{
    $chips = [];
    $filters = attributeFilters();

    foreach ($filters as $id => $filter) {
        $chips[] = [
            'label' => escapeHtml(attributes()[$id]['attr_name']) . ': '
                . escapeHtml(attributeFilterText(attributes()[$id], $filter)),
            'param' => [ATTRIBUTE_FILTER_PARAM, $id],
        ];
    }

    return [
        $chips,
        $filters ? '&amp;' . escapeHtml(http_build_query([ATTRIBUTE_FILTER_PARAM => $filters])) : '',
    ];
}

/** Listing of $kind's items holding this value; null for the mixed listing. */
function attributeFilterUrl(array $attribute, string $value, ?string $kind): string
{
    return 'index.php?' . http_build_query([
        'page'                 => itemTypePage($kind),
        ATTRIBUTE_FILTER_PARAM => [
            (int)$attribute['attr_id'] => isNumericAttribute($attribute) ? ['min' => $value, 'max' => $value] : $value,
        ],
    ]);
}

/** One labelled control per filterable attribute in use on this listing: a dropdown, or a range for numbers. */
function renderAttributeFilters(?string $kind): void
{
    $selected = attributeFilters();
    $values = attributeValuesInUse(true, $kind);

    foreach ($selected as $id => $value) {
        // A value no item holds any more still shows as chosen. Matching is
        // case-insensitive, as it is in the database.
        if (!is_array($value)
            && !in_array(mb_strtolower($value), array_map('mb_strtolower', $values[$id] ?? []), true)) {
            $values[$id][] = $value;
        }
    }

    // A range chosen on another listing keeps its boxes here.
    $values += array_fill_keys(array_keys($selected), []);

    foreach (array_intersect_key(attributes(), $values) as $id => $attribute) {
        $fieldId = 'filter_attr_' . $id;
        $name = escapeHtml(attributeLabel($attribute));

        if (isNumericAttribute($attribute)) {
            filterField($fieldId, $name, attributeRangeInputs($attribute, $values[$id], $selected[$id] ?? null), '', true);
            continue;
        }

        filterField(
            $fieldId,
            $name,
            '<select name="' . ATTRIBUTE_FILTER_PARAM . '[' . $id . ']" id="' . $fieldId . '">'
                . '<option value="">Any</option>'
                . selectOptions(
                    array_combine($values[$id], array_map(
                        static fn ($value) => formatAttributeValue($attribute, $value),
                        $values[$id]
                    )),
                    $selected[$id] ?? ''
                )
                . '</select>',
            '',
            true
        );
    }
}

/**
 * From and to boxes, their placeholders giving the range held, eg "From 2".
 * The label carries the unit. With a format they take text, eg "1.5kg", and
 * keep it as typed.
 */
function attributeRangeInputs(array $attribute, array $values, ?array $selected): string
{
    $id = (int)$attribute['attr_id'];
    $formatted = attributeFormat($attribute) !== null;
    $numbers = array_map('floatval', $values);
    $held = ['min' => $numbers ? min($numbers) : null, 'max' => $numbers ? max($numbers) : null];
    $html = '';

    foreach (['min' => 'from', 'max' => 'to'] as $end => $word) {
        $placeholder = ucfirst($word) . ($held[$end] === null ? '' : ' '
            . ($formatted ? formatAttributeValue($attribute, $held[$end]) : formatAttributeNumber($held[$end])));
        $value = (($selected[$end] ?? null) !== null && $formatted)
            ? trim((string)$_GET[ATTRIBUTE_FILTER_PARAM][$id][$end])
            : ($selected[$end] ?? '');

        $html .= '<input type="' . ($formatted ? 'text' : 'number" step="any') . '"'
            . ' name="' . ATTRIBUTE_FILTER_PARAM . '[' . $id . '][' . $end . ']"'
            . ($end === 'min' ? ' id="filter_attr_' . $id . '"' : '')
            . ' value="' . escapeHtml($value) . '"'
            . ' placeholder="' . escapeHtml($placeholder) . '" aria-label="' . escapeHtml($attribute['attr_name'] . ' ' . $word) . '">';
    }

    return '<span class="filter-range">' . $html . '</span>';
}

/** $values is id => value, from the stored item or a rejected save. */
function renderItemAttributeFields(array $values, string $type): void
{
    $rows = [];

    foreach ($values as $id => $value) {
        if (isset(attributes()[$id])) {
            $rows[$id] = ['name' => attributeLabel(attributes()[$id]), 'value' => (string)$value];
        }
    }

    template('item/attribute-fields', [
        'rows'        => $rows,
        'type'        => $type,
        'options'     => attributeOptions(),
        'suggestions' => attributeValuesInUse(),
    ]);
}

function renderItemAttributes(array $attributes, string $type): void
{
    template('item/attributes', compact('attributes', 'type'));
}

/**
 * Each distinct value held with how many items hold it: numbers in order, text
 * naturally (M3 before M10). Told apart exactly, so "m6" and "M6" both show and
 * either can be fixed.
 */
function attributeValueCounts($id, bool $numeric): array
{
    $rows = dbAll(
        'SELECT MIN(attr_value) AS attr_value, COUNT(*) AS item_count
         FROM inv_item_attributes
         WHERE attr_id = :id
         GROUP BY BINARY attr_value',
        ['id' => $id]
    );

    usort($rows, $numeric
        ? static fn ($a, $b) => (float)$a['attr_value'] <=> (float)$b['attr_value']
        : static fn ($a, $b) => strnatcasecmp($a['attr_value'], $b['attr_value']));

    return $rows;
}

/**
 * Changes one value to another on every item holding it.
 * Changing it to a value already held merges the two. Returns a form message.
 */
function renameAttributeValue(array $attribute, string $from, string $to): array
{
    $name = escapeHtml($attribute['attr_name']);
    $to = trim($to);
    $stored = ($to === '') ? null : normaliseAttributeValue($attribute, $to);

    if ($to === '') {
        return errorMessage('Enter the new value. To take ' . $name
            . ' off items, tick them in a listing and use Remove attribute.');
    }

    if (mb_strlen($to) > ATTRIBUTE_VALUE_MAX_LENGTH) {
        return errorMessage($name . ' cannot be longer than ' . ATTRIBUTE_VALUE_MAX_LENGTH . ' characters.');
    }

    if ($stored === null) {
        return errorMessage(escapeHtml(attributeNumberError($attribute)) . '.');
    }

    $params = ['attr_id' => $attribute['attr_id'], 'from' => $from];
    $where = 'attr_id = :attr_id AND attr_value = BINARY :from';
    $holding = (int)dbValue('SELECT COUNT(*) FROM inv_item_attributes WHERE ' . $where, $params, 0);
    $fromShown = escapeHtml(formatAttributeValue($attribute, $from));
    $toShown = escapeHtml(formatAttributeValue($attribute, $stored));

    if ($holding === 0) {
        return errorMessage('No item holds ' . $fromShown . ' any more. It may have been changed already.');
    }

    if ($stored === $from) {
        return successMessage('Nothing to change: the value was already ' . $toShown . '.');
    }

    $merged = (int)dbValue(
        'SELECT COUNT(*) FROM inv_item_attributes WHERE attr_id = :attr_id AND attr_value = BINARY :to',
        ['attr_id' => $attribute['attr_id'], 'to' => $stored],
        0
    );

    dbRun('UPDATE inv_item_attributes SET attr_value = :to WHERE ' . $where, $params + ['to' => $stored]);

    return successMessage('Changed ' . $name . ' from ' . $fromShown . ' to ' . $toShown . ' on '
        . $holding . ' ' . ($holding === 1 ? 'item' : 'items') . '.'
        . ($merged > 0 ? ' It is now merged with the ' . $merged . ' already holding ' . $toShown . '.' : ''));
}

/**
 * The edit page's Values section. Each value can be changed in place, on every
 * item holding it; a filterable attribute's counts link to those items.
 */
function renderAttributeValueCounts(array $attribute): void
{
    $rows = attributeValueCounts($attribute['attr_id'], isNumericAttribute($attribute));
    $formatted = isNumericAttribute($attribute)
        && (attributeFormat($attribute) !== null || (string)$attribute['attr_unit'] !== '');

    sectionHeader('Values' . countBadge(count($rows)));

    if (!$rows) {
        echo '<p class="empty">No items hold this attribute yet.</p>';
        return;
    }

    echo '<p>Change a value to update it on every item holding it.'
        . ' Changing it to another value listed merges the two.</p>';

    $headings = array_merge(['Value'], $formatted ? ['Shown As'] : [], ['Items']);

    renderTable($headings, $rows, static function (array $row) use ($attribute, $formatted) {
        $count = (int)$row['item_count'];
        $value = escapeHtml($row['attr_value']);
        $shown = escapeHtml(formatAttributeValue($attribute, $row['attr_value']));

        $form = '<form method="post" class="attribute-value-rename">'
            . '<input type="hidden" name="attr_value_from" value="' . $value . '">'
            . '<input type="text" name="attr_value_to" value="' . $value . '" required'
            . ' maxlength="' . ATTRIBUTE_VALUE_MAX_LENGTH . '" aria-label="New value for ' . $shown . '">'
            . '<input type="submit" name="rename_attr_value_submit" value="Change">'
            . '</form>';

        return array_merge(
            [$form],
            $formatted ? [$shown] : [],
            [$attribute['attr_filterable']
                ? '<a href="' . escapeHtml(attributeFilterUrl($attribute, $row['attr_value'], null)) . '">' . $count . '</a>'
                : (string)$count]
        );
    }, $formatted ? [2 => 'table-action'] : [1 => 'table-action']);
}
