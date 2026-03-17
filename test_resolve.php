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

echo "Testing MediaHelper::resolveUrl:\n";
foreach ($paths as $p) {
    echo "Input: " . var_export($p, true) . "\n";
    $url = MediaHelper::resolveUrl($p);
    $thumb = MediaHelper::resolveUrl($p, true);
    echo "URL:   " . var_export($url, true) . "\n";
    echo "Thumb: " . var_export($thumb, true) . "\n";
    echo "-------------------\n";
}
