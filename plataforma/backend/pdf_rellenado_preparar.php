<?php
// Recibe la copia que PDF.js genera con los campos rellenados y devuelve una
// URL HTTPS de un solo uso. Esto evita depender de blob: al descargar desde
// Android WebView. La copia queda ligada a la sesion y expira rapidamente.
require_once __DIR__ . '/auth.php';

header('Content-Type: application/json; charset=utf-8');
requerir_csrf_json();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Metodo no permitido.']);
    exit;
}

$archivo = $_FILES['pdf'] ?? null;
if (!$archivo || $archivo['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'No se recibio el PDF generado.']);
    exit;
}
if ((int) $archivo['size'] < 5 || (int) $archivo['size'] > 100 * 1024 * 1024) {
    http_response_code(413);
    echo json_encode(['success' => false, 'message' => 'El PDF generado no tiene un tamano valido.']);
    exit;
}

$cabecera = file_get_contents($archivo['tmp_name'], false, null, 0, 5);
if ($cabecera !== '%PDF-') {
    http_response_code(415);
    echo json_encode(['success' => false, 'message' => 'El archivo generado no es un PDF valido.']);
    exit;
}

$directorio = __DIR__ . '/../uploads/pdf_temporales';
if (!is_dir($directorio) && !mkdir($directorio, 0700, true) && !is_dir($directorio)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'No se pudo preparar la descarga.']);
    exit;
}

// Limpieza oportunista: nunca conserva copias abandonadas mas de una hora.
foreach (glob($directorio . '/*.pdf') ?: [] as $anterior) {
    if (is_file($anterior) && filemtime($anterior) < time() - 3600) @unlink($anterior);
}

$token = bin2hex(random_bytes(24));
$ruta = $directorio . '/' . $token . '.pdf';
if (!move_uploaded_file($archivo['tmp_name'], $ruta)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'No se pudo guardar temporalmente el PDF.']);
    exit;
}
chmod($ruta, 0600);

$nombre = trim((string) ($_POST['nombre'] ?? 'documento_rellenado.pdf'));
$nombre = preg_replace('/[^\pL\pN._ -]+/u', '-', $nombre) ?: 'documento_rellenado.pdf';
if (!str_ends_with(strtolower($nombre), '.pdf')) $nombre .= '.pdf';
$_SESSION['pdf_rellenados'][$token] = [
    'ruta' => $ruta,
    'nombre' => mb_substr($nombre, 0, 180),
    'expira' => time() + 600,
];

echo json_encode([
    'success' => true,
    'url' => BASE_URL . '/backend/pdf_rellenado_descargar.php?token=' . $token,
]);
