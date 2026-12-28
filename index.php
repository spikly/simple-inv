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
    'Dashboard'     => 'dashboard',
    'Parts'         => 'parts',
    'Tools'         => 'tools',
    'Projects'      => 'projects',
    'Categories'    => 'categories',
    'Manufacturers' => 'manufacturers',
    'Suppliers'     => 'suppliers',
    'Locations'     => 'locations',
    'Statuses'      => 'statuses',
    'Attributes'    => 'attributes',
];

template('layout', compact('currentPage', 'navigation', 'pages'));
