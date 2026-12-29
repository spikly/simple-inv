<?php

declare(strict_types=1);

require __DIR__ . '/inc/bootstrap.php';

$pages = require __DIR__ . '/inc/pages.php';

flagOversizedPost();

$currentPage = 'dashboard';

if (queryParam('page') !== false) {
    $currentPage = $pages[strtolower(queryParam('page'))] ?? '404';
}

// Sends its own headers, so it must run before any markup.
if (in_array($currentPage, ['export-items', 'download-file'], true)) {
    include __DIR__ . '/pages/' . $currentPage . '.php';
    exit();
}

$navigation = [
    [
        'Dashboard' => 'dashboard',
        'Parts'     => 'parts',
        'Tools'     => 'tools',
        'Projects'  => 'projects',
    ],
    [
        'Categories'    => 'categories',
        'Manufacturers' => 'manufacturers',
        'Suppliers'     => 'suppliers',
        'Locations'     => 'locations',
        'Conditions'    => 'conditions',
        'Attributes'    => 'attributes',
    ],
];

$sections = [
    'dashboard'    => ['dashboard'],
    'parts'        => ['all-parts', 'adjust-stock'],
    'tools'        => ['all-tools', 'loan-tool', 'edit-loan'],
    'projects'     => [
        'all-projects', 'add-project', 'edit-project', 'view-project', 'shopping-list',
        'add-assembly', 'edit-assembly', 'view-assembly', 'add-assembly-item', 'edit-assembly-item',
    ],
    'categories'    => ['all-categories', 'add-category', 'edit-category'],
    'manufacturers' => ['all-manufacturers', 'add-manufacturer', 'edit-manufacturer'],
    'suppliers'     => ['all-suppliers', 'add-supplier', 'edit-supplier'],
    'locations'     => ['all-locations', 'add-location', 'edit-location'],
    'conditions'    => ['all-conditions', 'add-condition', 'edit-condition'],
    'attributes'    => ['all-attributes', 'add-attribute', 'edit-attribute'],
];

foreach ($sections as $route => $files) {
    if (in_array($currentPage, $files, true)) {
        navSection($route);
    }
}

$content = pageHtml($currentPage);
$section = navSection();

template('layout', compact('content', 'currentPage', 'section', 'navigation', 'pages'));
