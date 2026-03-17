<?php
require_once 'bootstrap.php';
use App\Helpers\MediaHelper;

$paths = [
    'assets/images/logo.png',
    'public/assets/images/logo.png',
    'D:/Media/Movies/folder.jpg',
    'C:\\Users\\Public\\Pictures\\sample.png',
    '/estraha/public/assets/images/logo.png',
    'http://example.com/image.jpg'
];

$results = [];
foreach ($paths as $p) {
    $results[] = [
        'input' => $p,
        'url'   => MediaHelper::resolveUrl($p),
        'thumb' => MediaHelper::resolveUrl($p, true)
    ];
}

file_put_contents('resolve_results.json', json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
echo "Results written to resolve_results.json\n";
