<?php

/** Columns match the import format, so an export can be edited and imported back. */

[$where, $params] = itemFilters();

$items = fetchItemsForExport($where, $params);
$attributeValues = fetchAttributeValuesFor(array_column($items, 'item_id'));

// Free the session, or other tabs wait while the file downloads.
session_write_close();

$tempFile = tempnam(sys_get_temp_dir(), 'csv');
$fileHandle = fopen($tempFile, 'w');

// So Excel reads it as UTF-8 rather than garbling anything accented.
fwrite($fileHandle, "\xEF\xBB\xBF");

// The query aliases each column to its heading. Every attribute gets a
// column, so an export doubles as a template.
$headings = $items
    ? array_slice(array_keys($items[0]), 1)
    : ['Name', 'Part No', 'Product URL', 'Manufacturer', 'Supplier', 'Categories',
       'Location', 'Status', 'Condition', 'Quantity', 'Min Quantity', 'Unit', 'Type', 'Allocated', 'Notes'];

foreach (attributes() as $attribute) {
    $headings[] = ATTRIBUTE_CSV_PREFIX . $attribute['attr_name'];
}

fputcsv($fileHandle, $headings, ',', '"', '\\');

foreach ($items as $item) {
    $held = $attributeValues[$item['item_id']] ?? [];
    unset($item['item_id']);
    $item['Status'] = itemStatusLabel($item['Status']);

    foreach (array_keys(attributes()) as $id) {
        $item[] = $held[$id] ?? '';
    }

    fputcsv($fileHandle, array_map('csvSafeCell', $item), ',', '"', '\\');
}

fclose($fileHandle);

header('Content-Description: File Transfer');
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="inventory-export_' . date('Y-m-d_H-i-s') . '.csv"');
header('Expires: 0');
header('Cache-Control: must-revalidate');
header('Pragma: public');
header('Content-Length: ' . filesize($tempFile));

readfile($tempFile);
unlink($tempFile);
