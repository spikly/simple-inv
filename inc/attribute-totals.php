<?php

/**
 * Attributes on project assemblies. A totalled attribute's value is per unit of
 * the part, so each line counts it times the quantity required.
 */

/** Shown on assemblies, totalled or not; id => row. */
function projectAttributes(): array
{
    return array_filter(attributes(), static fn (array $attribute) => (int)$attribute['attr_project'] > 0);
}

function totalledAttributes(): array
{
    return array_filter(attributes(), 'isTotalledAttribute');
}

/**
 * Attribute id => ['total', 'lines', 'valued'], or assembly id => that when
 * $perAssembly. lines counts parts on the assembly; valued those holding a
 * value. $where filters on ai (assembly items) and pa (assemblies).
 */
function fetchAttributeTotals(string $where, array $params, bool $perAssembly = false): array
{
    if (!totalledAttributes()) {
        return [];
    }

    $rows = dbAll(
        'SELECT ai.assembly_id, a.attr_id,
                SUM(CAST(ia.attr_value AS DECIMAL(30,6)) * ai.quantity_required) AS total,
                COUNT(*) AS line_count,
                COUNT(ia.item_id) AS valued_count
         FROM inv_assembly_items ai
         INNER JOIN inv_project_assemblies pa ON pa.assembly_id = ai.assembly_id
         CROSS JOIN inv_attributes a
         LEFT JOIN inv_item_attributes ia ON ia.item_id = ai.item_id AND ia.attr_id = a.attr_id
         WHERE a.attr_project = ' . ATTRIBUTE_PROJECT_TOTAL . ' AND ' . $where . '
         GROUP BY a.attr_id' . ($perAssembly ? ', ai.assembly_id' : ''),
        $params
    );

    $totals = [];

    foreach ($rows as $row) {
        $total = [
            'total'  => (float)$row['total'],
            'lines'  => (int)$row['line_count'],
            'valued' => (int)$row['valued_count'],
        ];

        if ($perAssembly) {
            $totals[$row['assembly_id']][$row['attr_id']] = $total;
        } else {
            $totals[$row['attr_id']] = $total;
        }
    }

    return $totals;
}

function fetchProjectAttributeTotals($projectId, bool $perAssembly = false): array
{
    return fetchAttributeTotals('pa.assembly_project_id = :project_id', ['project_id' => $projectId], $perAssembly);
}

function fetchAssemblyAttributeTotals($assemblyId): array
{
    return fetchAttributeTotals('ai.assembly_id = :assembly_id', ['assembly_id' => $assemblyId]);
}

/** A total with a note of any parts left out of it. $total is one entry from fetchAttributeTotals(). */
function attributeTotalHtml(array $attribute, ?array $total): string
{
    if ($total === null || $total['valued'] === 0) {
        return '-';
    }

    $missing = $total['lines'] - $total['valued'];

    return escapeHtml(formatAttributeValue($attribute, formatAttributeNumber($total['total'])))
        . ($missing > 0
            ? '<small class="row-note">' . $missing . ' ' . ($missing === 1 ? 'part has' : 'parts have')
                . ' no ' . escapeHtml(mb_strtolower($attribute['attr_name'])) . '</small>'
            : '');
}

/** One tile per totalled attribute, inside an .item-property-container. */
function renderAttributeTotalTiles(array $totals): void
{
    foreach (array_intersect_key(totalledAttributes(), $totals) as $id => $attribute) {
        itemProperty('Total ' . escapeHtml($attribute['attr_name']), '<p>' . attributeTotalHtml($attribute, $totals[$id]) . '</p>');
    }
}

/** One assembly part's cell: a totalled attribute shows the line's total, with the value each. */
function assemblyItemAttributeCell(array $attribute, ?string $value, $quantity): string
{
    if ($value === null) {
        return '-';
    }

    if (!isTotalledAttribute($attribute) || !is_numeric($value)) {
        return escapeHtml(formatAttributeValue($attribute, $value));
    }

    return escapeHtml(formatAttributeValue($attribute, formatAttributeNumber((float)$value * (float)$quantity)))
        . '<small class="row-note">' . escapeHtml(formatAttributeValue($attribute, $value)) . ' each</small>';
}
