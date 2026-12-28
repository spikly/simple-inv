<?php

/** Item attributes, eg Thread Size: each item holds at most one value per attribute. */

const ATTRIBUTE_VALUE_MAX_LENGTH = 191;

/** Starts each attribute's CSV heading, so one called eg Notes cannot clash. */
const ATTRIBUTE_CSV_PREFIX = 'Attribute: ';

/** The query string key, as in ?attr[5]=M6. */
const ATTRIBUTE_FILTER_PARAM = 'attr';

/** attr_project values. A totalled attribute holds only numbers. */
const ATTRIBUTE_PROJECT_SHOW = 1;

const ATTRIBUTE_PROJECT_TOTAL = 2;

const ATTRIBUTE_PROJECT_OPTIONS = [
    '0'                     => 'No',
    ATTRIBUTE_PROJECT_SHOW  => 'Show',
    ATTRIBUTE_PROJECT_TOTAL => 'Show and Total',
];

/** A plain decimal: no thousands separators or exponents, which CAST would misread. */
const ATTRIBUTE_NUMBER_PATTERN = '/^-?(\d+(\.\d*)?|\.\d+)$/';

/** Id => row, ordered by name. Cached, as the filters and form ask more than once. */
function attributes(): array
{
    static $attributes = null;

    if ($attributes === null) {
        $attributes = array_column(
            dbAll('SELECT attr_id, attr_name, attr_filterable, attr_project, attr_unit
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

/** Eg "5g". Raw text. */
function formatAttributeValue(array $attribute, string $value): string
{
    return $value . (string)($attribute['attr_unit'] ?? '');
}

/** Totals keep the detail of small values but drop trailing zeros. */
function formatAttributeNumber(float $number): string
{
    return rtrim(rtrim(number_format($number, 6, '.', ','), '0'), '.');
}

/**
 * The number in $value with any trailing unit taken off, so "5g" and "5 g"
 * read as 5 when the unit is g. Null when it is not a number.
 */
function attributeNumber(array $attribute, string $value): ?string
{
    $value = trim($value);
    $unit = (string)($attribute['attr_unit'] ?? '');

    if ($unit !== '' && mb_strtolower(mb_substr($value, -mb_strlen($unit))) === mb_strtolower($unit)) {
        $value = rtrim(mb_substr($value, 0, -mb_strlen($unit)));
    }

    return preg_match(ATTRIBUTE_NUMBER_PATTERN, $value) ? $value : null;
}

/** The value as stored: a totalled attribute's number, or the text as given. Null when invalid. */
function normaliseAttributeValue(array $attribute, string $value): ?string
{
    return ($value !== '' && isTotalledAttribute($attribute)) ? attributeNumber($attribute, $value) : $value;
}

/** A form, an import or an edit to the attribute itself all reject the same values. */
function attributeNumberError(array $attribute): string
{
    return $attribute['attr_name'] . ' must be a number, eg 5'
        . (($attribute['attr_unit'] ?? '') !== '' ? ' or 5' . $attribute['attr_unit'] : '');
}

/** Switching to totals needs every value held to be a number. */
function attributeTotalGuard($id, array $values): ?string
{
    if ((int)$values['attr_project'] !== ATTRIBUTE_PROJECT_TOTAL) {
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

    return 'To be totalled, every value must be a number' . (($values['attr_unit'] ?? '') !== ''
            ? ', with or without ' . escapeHtml($values['attr_unit']) . ' after it' : '')
        . '. ' . implode('; ', $shown) . ($rest > 0 ? '; and ' . $rest . ' more' : '')
        . '. Change ' . (count($problems) === 1 ? 'it' : 'them') . ' first.';
}

/** Takes the unit off values about to be totalled, eg "5g" becomes "5". Runs after the guard. */
function attributeTotalApply($id, array $values): void
{
    if ((int)$values['attr_project'] !== ATTRIBUTE_PROJECT_TOTAL) {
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
        'SELECT a.attr_id, a.attr_name, a.attr_filterable, a.attr_project, a.attr_unit, ia.attr_value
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

/** Filterable attribute id => value from ?attr[id]=value; anything else is ignored. */
function attributeFilters(): array
{
    $requested = $_GET[ATTRIBUTE_FILTER_PARAM] ?? [];
    $filters = [];

    if (!is_array($requested)) {
        return [];
    }

    foreach ($requested as $id => $value) {
        if (is_string($value) && trim($value) !== '' && !empty(attributes()[$id]['attr_filterable'])) {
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
    foreach (attributeFilters() as $id => $value) {
        $clauses[] = 'EXISTS (SELECT 1 FROM inv_item_attributes fia WHERE fia.item_id = i.item_id'
            . ' AND fia.attr_id = ' . $id . ' AND fia.attr_value = :attr_value_' . $id . ')';
        $params['attr_value_' . $id] = $value;
    }

    return [$clauses, $params];
}

/** Returns [badges, query string]. */
function attributeFilterSummary(): array
{
    $badges = [];
    $filters = attributeFilters();

    foreach ($filters as $id => $value) {
        $badges[] = '<span>' . escapeHtml(attributes()[$id]['attr_name']) . ': '
            . escapeHtml(formatAttributeValue(attributes()[$id], $value)) . '</span>';
    }

    return [
        $badges,
        $filters ? '&amp;' . escapeHtml(http_build_query([ATTRIBUTE_FILTER_PARAM => $filters])) : '',
    ];
}

/** Listing of $kind's items holding this value; null for the mixed listing. */
function attributeFilterUrl(int $id, string $value, ?string $kind): string
{
    return 'index.php?' . http_build_query([
        'page'                 => itemTypePage($kind),
        ATTRIBUTE_FILTER_PARAM => [$id => $value],
    ]);
}

/** One dropdown per filterable attribute in use on this listing. */
function renderAttributeFilters(?string $kind): void
{
    $selected = attributeFilters();
    $values = attributeValuesInUse(true, $kind);

    foreach ($selected as $id => $value) {
        // A value no item holds any more still shows as chosen. Matching is
        // case-insensitive, as it is in the database.
        if (!in_array(mb_strtolower($value), array_map('mb_strtolower', $values[$id] ?? []), true)) {
            $values[$id][] = $value;
        }
    }

    foreach (array_intersect_key(attributes(), $values) as $id => $attribute) {
        $fieldId = 'filter_attr_' . $id;
        $name = escapeHtml($attribute['attr_name']);

        filterField(
            $fieldId,
            $name,
            '<select name="' . ATTRIBUTE_FILTER_PARAM . '[' . $id . ']" id="' . $fieldId . '">'
                . '<option value="">Any ' . $name . '</option>'
                . selectOptions(
                    array_combine($values[$id], array_map(
                        static fn ($value) => formatAttributeValue($attribute, $value),
                        $values[$id]
                    )),
                    $selected[$id] ?? ''
                )
                . '</select>',
            'filter-option'
        );
    }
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
