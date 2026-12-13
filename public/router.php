<?php
declare(strict_types=1);

$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$publicDir = __DIR__;
$candidate = realpath($publicDir . $uri);

// Layani berkas statis secara langsung hanya jika berada di dalam public/assets/.
if (
    $uri !== '/' &&
    str_starts_with($uri, '/assets/') &&
    $candidate !== false &&
    str_starts_with($candidate, realpath($publicDir . '/assets')) &&
    is_file($candidate)
) {
    return false;
}

require $publicDir . '/index.php';
