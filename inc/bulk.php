<?php

/** Bulk actions on the ticked items, or on everything the filters match. */

/** Action => label. Delete stays last so it is not picked by accident. */
const BULK_ACTIONS = [
    'location'        => 'Move to location',
    'condition'       => 'Set condition',
    'brand'           => 'Set manufacturer',
    'supplier'        => 'Set supplier',
    'add_category'    => 'Add to category',
    'remove_category' => 'Remove from category',
    'set_attribute'    => 'Set attribute',
    'remove_attribute' => 'Remove attribute',
    'labels'          => 'Print labels',
    'export'          => 'Export CSV',
    'delete'          => 'Delete',
];

/** Action => [taxonomy key, column]. */
const BULK_COLUMNS = [
    'location'  => ['location', 'item_loc_id'],
    'condition' => ['condition', 'item_condition_id'],
    'brand'     => ['brand', 'item_brand_id'],
    'supplier'  => ['supplier', 'item_sup_id'],
];

/** Clears an optional column. */
const BULK_NONE = 'none';

/**
 * Action => [placeholder, options] for the actions that need a value, plus a
 * placeholder for a text box beside the dropdown when one is needed too.
 */
function bulkActionFields(?string $type): array
{
    $categories = ($type === null)
        ? ['Part categories' => categoryOptions('part'), 'Tool categories' => categoryOptions('tool')]
        : categoryOptions($type);

    return [
        'location'        => ['Choose a location', locationOptions()],
        'condition'       => ['Choose a condition', [BULK_NONE => 'No condition'] + taxonomyOptions('condition')],
        'brand'           => ['Choose a manufacturer', taxonomyOptions('brand')],
        'supplier'        => ['Choose a supplier', [BULK_NONE => 'No supplier'] + taxonomyOptions('supplier')],
        'add_category'    => ['Choose a category', $categories],
        'remove_category' => ['Choose a category', $categories],
        'set_attribute'    => ['Choose an attribute', attributeOptions(), 'Value'],
        'remove_attribute' => ['Choose an attribute', attributeOptions()],
    ];
}

/**
 * Returns the message to show. Labels and export redirect instead, using
 * $filterQuery (from itemFilterSummary()) when acting on everything matching.
 */
function runBulkAction(string $action, array $itemIds, array $post, string $noun, ?string $filterQuery): array
{
    $errors = [];

    if (!isset(BULK_ACTIONS[$action])) {
        $errors['bulk_action'] = 'Choose what to do with them.';
    }

    if (!$itemIds) {
        $errors['item_ids'] = 'Tick the ' . $noun . ' you want to change.';
    }

    if ($errors) {
        return errorMessage($errors);
    }

    if ($action === 'labels' || $action === 'export') {
        $scope = ($filterQuery !== null)
            ? html_entity_decode($filterQuery)
            : '&ids=' . implode(',', $itemIds);

        redirect('index.php?page=' . ($action === 'labels' ? 'labels&type=item' : 'export-items') . $scope);
    }

    if ($action === 'delete') {
        $deleted = deleteItems($itemIds);

        return successMessage('Deleted ' . countOf($deleted, 'item') . '.');
    }

    $field = 'bulk_' . $action;
    $value = trim((string)($post[$field] ?? ''));

    if (isset(BULK_COLUMNS[$action])) {
        return bulkSetColumn($action, $itemIds, $value, $field);
    }

    if ($action === 'set_attribute' || $action === 'remove_attribute') {
        return bulkAttribute($itemIds, (int)$value, $action === 'set_attribute' ? (string)($post[$field . '_value'] ?? '') : null, $field);
    }

    return bulkCategory($action === 'add_category', $itemIds, (int)$value, $field);
}

function countOf(int $count, string $noun): string
{
    return $count . ' ' . $noun . ($count === 1 ? '' : 's');
}

function bulkSetColumn(string $action, array $itemIds, string $value, string $field): array
{
    [$key, $column] = BULK_COLUMNS[$action];
    $tax = taxonomy($key);
    $label = strtolower($tax['label']);

    if (!empty($tax['optional']) && $value === BULK_NONE) {
        $id = null;
        $name = 'no ' . $label;
    } else {
        $id = (int)$value;
        $name = ($id > 0) ? taxonomyName($key, $id) : null;

        if ($name === null) {
            return errorMessage([$field => 'Choose the ' . $label . ' to set.']);
        }

        $name = escapeHtml($name);
    }

    $changed = updateItemsColumn($itemIds, $column, $id);
    $unchanged = count($itemIds) - $changed;

    if ($changed === 0) {
        return successMessage('Nothing to change: ' . ($unchanged === 1 ? 'it' : 'they')
            . ' already had ' . $name . '.');
    }

    $message = ($action === 'location')
        ? 'Moved ' . countOf($changed, 'item') . ' to ' . $name . '.'
        : 'Set ' . countOf($changed, 'item') . ' to ' . $name . '.';

    if ($unchanged > 0) {
        $message .= ' ' . $unchanged . ' ' . ($unchanged === 1 ? 'was' : 'were') . ' already set.';
    }

    return successMessage($message);
}

/**
 * Never changes an item's kind: a category is only added to items of its kind,
 * and only removed from items that keep another. Others are skipped, not refused.
 */
function bulkCategory(bool $add, array $itemIds, int $categoryId, string $field): array
{
    $category = ($categoryId > 0)
        ? dbRow('SELECT cat_name, cat_type FROM inv_categories WHERE cat_id = :id', ['id' => $categoryId])
        : false;

    if (!$category) {
        return errorMessage([$field => 'Choose the category.']);
    }

    $name = escapeHtml($category['cat_name']);

    if ($add) {
        $eligible = itemIdsOfKind($itemIds, $category['cat_type']);
        $changed = addItemsToCategory($eligible, $categoryId);
        $message = 'Added ' . countOf($changed, 'item') . ' to ' . $name . '.';
        $skipped = count($itemIds) - count($eligible);
        $why = ' left alone, since ' . $name . ' files '
            . strtolower(ITEM_TYPE_PLURALS[$category['cat_type']]) . '.';
    } else {
        [$changed, $skipped] = removeItemsFromCategory($itemIds, $categoryId);
        $message = 'Removed ' . countOf($changed, 'item') . ' from ' . $name . '.';
        $why = ' left in it, since it is ' . ($skipped === 1 ? 'its' : 'their') . ' only category.';
    }

    if ($changed === 0 && $skipped === 0) {
        return successMessage('Nothing to change: ' . (count($itemIds) === 1 ? 'it was' : 'they were')
            . ($add ? ' already in ' : ' not in ') . $name . '.');
    }

    if ($skipped > 0) {
        $message .= ' ' . countOf($skipped, 'item') . $why;
    }

    return successMessage($message);
}

/* Id lists are cast to integers and inlined; a bound parameter cannot hold one. */

function itemIdList(array $itemIds): string
{
    return implode(',', array_unique(array_filter(array_map('intval', $itemIds)))) ?: '0';
}

/** Returns how many changed. */
function updateItemsColumn(array $itemIds, string $column, ?int $value): int
{
    return dbRun(
        'UPDATE inv_items SET ' . $column . ' = :value WHERE item_id IN (' . itemIdList($itemIds) . ')',
        ['value' => $value]
    )->rowCount();
}

function itemIdsOfKind(array $itemIds, string $kind): array
{
    return array_map('intval', array_column(dbAll(
        'SELECT i.item_id FROM inv_items i
         WHERE i.item_id IN (' . itemIdList($itemIds) . ') AND '
        . ($kind === 'tool' ? ITEM_IS_TOOL : ITEM_IS_PART)
    ), 'item_id'));
}

/** Returns how many were added. */
function addItemsToCategory(array $itemIds, int $categoryId): int
{
    $added = 0;

    dbTransaction(function () use ($itemIds, $categoryId, &$added) {
        foreach ($itemIds as $itemId) {
            $added += dbRun(
                'INSERT IGNORE INTO categories_items (cat_id, item_id) VALUES (:cat_id, :item_id)',
                ['cat_id' => $categoryId, 'item_id' => $itemId]
            )->rowCount();
        }
    });

    return $added;
}

/** Returns [removed, skipped as their only category]. */
function removeItemsFromCategory(array $itemIds, int $categoryId): array
{
    $rows = dbAll(
        'SELECT item_id, COUNT(*) AS categories
         FROM categories_items
         WHERE item_id IN (' . itemIdList($itemIds) . ')
           AND item_id IN (SELECT item_id FROM categories_items WHERE cat_id = :cat_id)
         GROUP BY item_id',
        ['cat_id' => $categoryId]
    );

    $removable = [];
    $only = 0;

    foreach ($rows as $row) {
        if ((int)$row['categories'] > 1) {
            $removable[] = (int)$row['item_id'];
        } else {
            $only++;
        }
    }

    if (!$removable) {
        return [0, $only];
    }

    $removed = dbRun(
        'DELETE FROM categories_items WHERE cat_id = :cat_id AND item_id IN (' . itemIdList($removable) . ')',
        ['cat_id' => $categoryId]
    )->rowCount();

    return [$removed, $only];
}

/**
 * Related rows go by foreign key. Files are removed only after the rows, so a
 * failed delete leaves nothing pointing at a missing file. Returns how many went.
 */
function deleteItems(array $itemIds): int
{
    $list = itemIdList($itemIds);

    $images = array_column(dbAll('SELECT item_image FROM inv_items WHERE item_id IN (' . $list . ')'), 'item_image');
    $files = array_column(
        dbAll('SELECT file_stored_name FROM inv_item_files WHERE file_item_id IN (' . $list . ')'),
        'file_stored_name'
    );

    $deleted = dbRun('DELETE FROM inv_items WHERE item_id IN (' . $list . ')')->rowCount();

    foreach ($images as $image) {
        deleteItemImage($image);
    }

    foreach ($files as $file) {
        deleteItemFile($file);
    }

    return $deleted;
}

/** $value null removes the attribute; otherwise it is set, replacing any value held. */
function bulkAttribute(array $itemIds, int $attributeId, ?string $value, string $field): array
{
    $attribute = attributes()[$attributeId] ?? null;

    if ($attribute === null) {
        return errorMessage([$field => 'Choose the attribute.']);
    }

    $name = escapeHtml($attribute['attr_name']);
    $list = itemIdList($itemIds);

    if ($value === null) {
        $removed = dbRun(
            'DELETE FROM inv_item_attributes WHERE attr_id = :attr_id AND item_id IN (' . $list . ')',
            ['attr_id' => $attributeId]
        )->rowCount();

        return successMessage($removed === 0
            ? 'Nothing to change: none of them had ' . $name . '.'
            : 'Removed ' . $name . ' from ' . countOf($removed, 'item') . '.');
    }

    $value = trim($value);
    $stored = ($value === '') ? null : normaliseAttributeValue($attribute, $value);

    if ($value === '') {
        $error = 'Enter the value to set. To take ' . $name . ' off, use Remove attribute.';
    } elseif (mb_strlen($value) > ATTRIBUTE_VALUE_MAX_LENGTH) {
        $error = $name . ' cannot be longer than ' . ATTRIBUTE_VALUE_MAX_LENGTH . ' characters.';
    } elseif ($stored === null) {
        $error = escapeHtml(attributeNumberError($attribute)) . '.';
    }

    if (isset($error)) {
        return errorMessage([$field => $error]);
    }

    // Exact comparison, so a change of case still counts as a change.
    $unchanged = (int)dbValue(
        'SELECT COUNT(*) FROM inv_item_attributes
         WHERE attr_id = :attr_id AND attr_value = BINARY :value AND item_id IN (' . $list . ')',
        ['attr_id' => $attributeId, 'value' => $stored],
        0
    );

    dbRun(
        'INSERT INTO inv_item_attributes (item_id, attr_id, attr_value)
         SELECT item_id, :attr_id, :value FROM inv_items WHERE item_id IN (' . $list . ')
         ON DUPLICATE KEY UPDATE attr_value = VALUES(attr_value)',
        ['attr_id' => $attributeId, 'value' => $stored]
    );

    $changed = (int)dbValue('SELECT COUNT(*) FROM inv_items WHERE item_id IN (' . $list . ')', [], 0) - $unchanged;
    $shown = escapeHtml(formatAttributeValue($attribute, $stored));

    if ($changed <= 0) {
        return successMessage('Nothing to change: ' . $name . ' was already ' . $shown . '.');
    }

    return successMessage('Set ' . $name . ' to ' . $shown . ' on ' . countOf($changed, 'item') . '.'
        . ($unchanged > 0 ? ' ' . $unchanged . ' ' . ($unchanged === 1 ? 'was' : 'were') . ' already set.' : ''));
}
