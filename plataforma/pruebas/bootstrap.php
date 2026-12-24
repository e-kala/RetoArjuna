<?php
// Arranque de las pruebas locales. Cada prueba hace ROLLBACK de lo que escribe.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/backend/conexion.php';

if (!function_exists('prueba')) {
function prueba(string $nombre, bool $ok, string $detalle = ''): int
{
    echo ($ok ? 'ok  ' : 'FALLO  ') . $nombre . ($detalle !== '' ? " — $detalle" : '') . "\n";
    return $ok ? 0 : 1;
}
}
