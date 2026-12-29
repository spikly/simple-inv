<?php

/** $title and $extraHtml are raw HTML; escape any user data first. */
function headerRow(string $class, string $tag, string $title, array $links = [], string $extraHtml = ''): void
{
    template('header-row', compact('class', 'tag', 'title', 'links', 'extraHtml'));
}

/** The page's main action, for the $links of a header. */
function primaryLink(string $href): array
{
    return ['href' => $href, 'kind' => 'primary'];
}

/** Shown above the title rather than among the actions. */
function backLink(string $href): array
{
    return ['href' => $href, 'kind' => 'back'];
}

function pageHeader(string $title, array $links = [], string $extraHtml = ''): void
{
    documentTitle($title);
    headerRow('page-header', 'h1', $title, $links, $extraHtml);
}

/** Set by pageHeader(), read by the layout. $title is raw HTML; tags are dropped. */
function documentTitle(?string $title = null): string
{
    static $page = '';

    if ($title !== null) {
        $page = trim(strip_tags(preg_replace('~<span class="count-badge">.*?</span>~', '', $title)));
    }

    return ($page === '' ? '' : $page . ' - ') . escapeHtml(siteTitle());
}

/** The nav route a page belongs to. Pages for both kinds of item set it themselves. */
function navSection(?string $route = null): string
{
    static $section = '';

    if ($route !== null) {
        $section = $route;
    }

    return $section;
}

function sectionHeader(string $title, array $links = [], string $extraHtml = ''): void
{
    headerRow('section-header', 'h2', $title, $links, $extraHtml);
}

function countBadge(int $count): string
{
    return ' <span class="count-badge">' . $count . '</span>';
}

/** Per-field errors, filled by formMessage(). An array replaces what is held. */
function formFieldErrors(?array $errors = null): array
{
    static $fields = [];

    if ($errors !== null) {
        $fields = $errors;
    }

    return $fields;
}

function fieldError(string $name): string
{
    return formFieldErrors()[$name] ?? '';
}

/** So a field's error is announced, not only seen. */
function invalidAttributes(string $name): string
{
    return fieldError($name)
        ? ' aria-invalid="true" aria-describedby="' . $name . '_error"'
        : '';
}

/** Lists every error; those keyed by field name also mark that field. */
function formMessage($formMessage): void
{
    $messages = is_array($formMessage) ? ($formMessage['messages'] ?? []) : [];
    $status = (is_array($formMessage) ? ($formMessage['status'] ?? '') : '') ?: 'error';

    // Only an error belongs to a field; a success message is about the page.
    formFieldErrors($status === 'error'
        ? array_filter($messages, 'is_string', ARRAY_FILTER_USE_KEY)
        : []);

    if (!$messages) {
        return;
    }

    template('form/message', compact('messages', 'status'));
}

/** $showLabel puts the label on screen, as in the filters panel; otherwise it is for screen readers. */
function filterField(string $id, string $label, string $control, string $class = '', bool $showLabel = false): void
{
    template('filter/field', compact('id', 'label', 'control', 'class', 'showLabel'));
}

function filterActions(string $page, bool $hasFilters, string $label = 'Filter'): void
{
    template('filter/actions', compact('page', 'hasFilters', 'label'));
}

/** $value is what the taxonomy's own dropdown is set to, or ''. */
function renderTaxonomyFilters(array $tax, string $value = ''): void
{
    template('filter/taxonomy-filters', [
        'page'        => $tax['routes']['index'],
        'placeholder' => 'Search ' . strtolower($tax['plural']) . '...',
        'search'      => (string)queryParam('q'),
        'filter'      => $tax['filter'] ?? null,
        'value'       => $value,
    ]);
}

/** For a column of links; the table template gives it its own class. */
const TABLE_ACTIONS_HEADING = '<span class="visually-hidden">Actions</span>';

/**
 * $rows takes one item and returns its cells as HTML strings. $columnClasses
 * maps a column position to a class put on both its heading and its cells.
 */
function renderTable(array $headings, array $items, callable $rows, array $columnClasses = []): void
{
    template('table', compact('headings', 'items', 'rows', 'columnClasses'));
}

function deleteSection(
    string $heading,
    string $submitName,
    string $buttonLabel = 'Delete',
    string $confirmText = ''
): void {
    sectionHeader('Delete ' . $heading);

    confirmDeleteForm(
        $submitName,
        $buttonLabel,
        $confirmText ?: 'Delete this ' . strtolower($heading) . '? This cannot be undone.'
    );
}

/** As deleteSection(), without the heading. */
function confirmDeleteForm(
    string $submitName,
    string $buttonLabel,
    string $confirmText,
    string $note = 'This action cannot be undone.'
): void {
    template('form/delete-section', compact('submitName', 'buttonLabel', 'confirmText', 'note'));
}

function selectOptions(array $options, $selected): string
{
    $chosen = array_map('strval', is_array($selected) ? $selected : [$selected]);
    $html = '';

    foreach ($options as $value => $label) {
        // A nested array is a group of options rather than one option.
        if (is_array($label)) {
            $html .= '<optgroup label="' . escapeHtml($value) . '">'
                . selectOptions($label, $selected) . '</optgroup>';
            continue;
        }

        $isSelected = in_array((string)$value, $chosen, true) ? ' selected' : '';
        $html .= '<option value="' . escapeHtml((string)$value) . '"' . $isSelected . '>'
            . escapeHtml($label) . '</option>';
    }

    return $html;
}

/** Rows outlive what they point at, so a missing name is said, not left blank. */
function nameOrDeleted($name): string
{
    return isset($name) ? escapeHtml($name) : '<i>Deleted</i>';
}

/** Reads loc_name and loc_parent_name, so a drawer names its chest. */
function locationCell(array $row): string
{
    return nameOrDeleted($row['loc_name'] ?? null)
        . (isset($row['loc_parent_name'])
            ? '<small class="row-note">in ' . escapeHtml($row['loc_parent_name']) . '</small>'
            : '');
}

function notesBox($text): void
{
    template('notes-box', ['text' => nl2p(text2link($text))]);
}

/** $body is raw HTML. */
function itemProperty(string $heading, string $body, string $class = ''): void
{
    template('item-property', compact('heading', 'body', 'class'));
}

/**
 * $control is raw HTML. $hasControl says whether there is something focusable
 * for the label to point at; see templates/form/row.phtml.
 */
function formRow(string $name, string $label, string $control, bool $hasControl = true): void
{
    template('form/row', [
        'name'       => $name,
        'label'      => $label,
        'control'    => $control,
        'hasControl' => $hasControl,
        'error'      => fieldError($name),
    ]);
}

/** $attributes is raw HTML appended to the tag, eg ' required'. */
function textField(string $name, string $label, $value = '', string $type = 'text', string $attributes = ''): void
{
    formRow($name, $label, templateHtml('form/input', compact('name', 'type', 'value', 'attributes')));
}

function textareaField(string $name, string $label, $value = ''): void
{
    formRow($name, $label, templateHtml('form/textarea', compact('name', 'value')));
}

/** $firstOption is raw HTML for an optional leading placeholder. */
function selectField(
    string $name,
    string $label,
    array $options,
    $selected,
    string $firstOption = '',
    string $attributes = ''
): void {
    formRow($name, $label, templateHtml(
        'form/select',
        compact('name', 'options', 'selected', 'firstOption', 'attributes')
    ));
}

function submitButton(string $name, string $label = 'Save'): void
{
    template('form/submit', compact('name', 'label'));
}

/** Quantities are stored as DECIMAL(12,3); show them without trailing zeros. */
function formatQuantity($value): string
{
    $number = (float)$value;

    return rtrim(rtrim(number_format($number, 3, '.', ''), '0'), '.') ?: '0';
}

function progressCell(float $installed, float $required): string
{
    $percent = $required > 0 ? (int)min(100, round(($installed / $required) * 100)) : 0;

    return '<span class="progress"><progress value="' . $percent . '" max="100" aria-hidden="true"></progress>'
        . $percent . '%</span>';
}

function formatFileSize($bytes): string
{
    $bytes = max(0, (int)$bytes);

    if ($bytes < 1024) {
        return $bytes . 'B';
    }

    $units = ['KB', 'MB', 'GB'];
    $size = $bytes / 1024;
    $unit = 0;

    while ($size >= 1024 && $unit < count($units) - 1) {
        $size /= 1024;
        $unit++;
    }

    // One decimal below 10, so 1.4MB keeps its detail and 240KB is not padded.
    return round($size, $size < 10 ? 1 : 0) . $units[$unit];
}

function renderItemFiles(array $files, $itemId): void
{
    template('item/files', ['files' => $files, 'itemId' => $itemId]);
}

/** '' when there is no photo. */
function itemThumb(?string $image, string $alt = '', string $class = 'item-thumb'): string
{
    $url = itemImageUrl($image);

    return $url
        ? '<img src="' . $url . '" alt="' . escapeHtml($alt) . '" class="' . $class . '" loading="lazy">'
        : '';
}

/** Falls back to a placeholder for the item's type. */
function itemImage(array $item, string $class = 'item-thumb'): string
{
    if ($item['item_image']) {
        return itemThumb($item['item_image'], $item['item_name'], $class);
    }

    return '<img src="assets/images/placeholder-' . itemTypeOf($item) . '.svg" alt=""'
        . ' class="' . $class . ' item-placeholder">';
}

/** Hidden from tab order and screen readers: the name beside it is the same link. */
function itemThumbLink(array $item): string
{
    return '<a href="index.php?page=view-item&item_id=' . (int)$item['item_id'] . '"'
        . ' class="item-thumb-link" tabindex="-1" aria-hidden="true">' . itemImage($item) . '</a>';
}

function statusPill(array $item): string
{
    return '<span class="stock ' . ITEM_STATUS_CLASSES[$item['item_status']] . '">'
        . itemStatusLabel($item['item_status']) . '</span>';
}

function stockCell(array $item): string
{
    $free = (float)$item['item_free_count'];
    $class = ($free < 0) ? 'stock-over' : ITEM_STATUS_CLASSES[$item['item_status']];

    return '<span class="stock ' . $class . '">' . formatQuantity($free)
        . escapeHtml($item['unit_symbol'] ?? '') . '</span>';
}

/** $chips is from itemFilterSummary(). */
function renderItemFilters(array $applied, array $chips, ?string $kind = null, string $page = 'items'): void
{
    template('filter/item-filters', [
        'page'       => $page,
        'search'     => trim((string)queryParam('q')),
        'kind'       => $kind,
        'chips'      => $chips,
        // A chosen category already settles the kind.
        'inCategory' => in_array('category', $applied, true),
    ]);
}

/** This page without the filter at $param (see itemFilterSummary()), back on page 1. */
function filterRemovalUrl(array $param): string
{
    $params = $_GET;
    unset($params['p']);

    if (count($param) === 2) {
        unset($params[$param[0]][$param[1]]);
    } else {
        unset($params[$param[0]]);
    }

    return 'index.php?' . http_build_query($params);
}

/**
 * The header search. On a parts or tools listing it searches that listing,
 * keeping its filters; anywhere else it searches both.
 */
function renderHeaderSearch(string $currentPage): void
{
    $listings = ['all-parts' => 'part', 'all-tools' => 'tool', 'all-items' => null];
    $onListing = array_key_exists($currentPage, $listings);
    $kind = $onListing ? $listings[$currentPage] : null;
    $keep = [];

    if ($onListing) {
        $params = $_GET;
        unset($params['page'], $params['q'], $params['p']);

        // Flattened, so eg attr[5][min] becomes one hidden input.
        foreach (array_filter(explode('&', http_build_query($params))) as $pair) {
            [$name, $value] = array_map('urldecode', explode('=', $pair, 2) + [1 => '']);
            $keep[$name] = $value;
        }
    }

    template('filter/header-search', [
        'page'        => itemTypePage($kind),
        'search'      => $onListing ? (string)queryParam('q') : '',
        'keep'        => $keep,
        'placeholder' => 'Search ' . ($kind === null ? 'parts and tools' : strtolower(ITEM_TYPE_PLURALS[$kind])),
    ]);
}
