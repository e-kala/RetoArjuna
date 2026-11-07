<?php
// Descarga de un solo uso de la copia rellenada preparada por PDF.js.
require_once __DIR__ . '/auth.php';

$token = (string) ($_GET['token'] ?? '');
$registro = preg_match('/^[a-f0-9]{48}$/', $token)
    ? ($_SESSION['pdf_rellenados'][$token] ?? null)
    : null;

if (!$registro || (int) ($registro['expira'] ?? 0) < time()) {
    http_response_code(404);
    exit('La descarga ya no esta disponible.');
}

$rutaEsperada = realpath(__DIR__ . '/../uploads/pdf_temporales');
$ruta = realpath((string) ($registro['ruta'] ?? ''));
if (!$rutaEsperada || !$ruta || dirname($ruta) !== $rutaEsperada || !is_file($ruta)) {
    unset($_SESSION['pdf_rellenados'][$token]);
    http_response_code(404);
    exit('La descarga ya no esta disponible.');
}

$nombre = (string) ($registro['nombre'] ?? 'documento_rellenado.pdf');
header('Content-Type: application/pdf');
header('Content-Length: ' . filesize($ruta));
header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($nombre));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');
readfile($ruta);

@unlink($ruta);
unset($_SESSION['pdf_rellenados'][$token]);
exit;
