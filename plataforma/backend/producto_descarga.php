<?php
// Descarga de un producto digital alojado por la plataforma. Los archivos de
// uploads/productos_digital no son publicos: se exige una compra confirmada
// del producto (o rol admin) en cada solicitud.
require_once __DIR__ . '/auth.php';

$productoId = (int) ($_GET['producto_id'] ?? 0);
$usuario = current_user();
if (!$usuario) {
    http_response_code(401);
    exit('Inicia sesion para descargar este producto.');
}

$stmt = $conn->prepare("SELECT archivo_digital FROM productos WHERE id = ? AND tipo = 'digital' LIMIT 1");
$stmt->bind_param('i', $productoId);
$stmt->execute();
$producto = $stmt->get_result()->fetch_assoc();
$stmt->close();

$rutaGuardada = (string) ($producto['archivo_digital'] ?? '');
if (!$producto || !preg_match('~^uploads/productos_digital/([a-f0-9]{32}\.(?:pdf|zip|epub|mp3|mp4))$~i', $rutaGuardada, $m)) {
    http_response_code(404);
    exit('Archivo no encontrado.');
}

$esAdmin = ($usuario['rol'] ?? '') === 'admin';
if (!$esAdmin && !usuario_compro_producto((int) $usuario['id'], $productoId)) {
    http_response_code(403);
    exit('No tienes acceso a este producto.');
}

$archivo = $m[1];
$ruta = __DIR__ . '/../uploads/productos_digital/' . $archivo;
if (!is_file($ruta) || !is_readable($ruta)) {
    http_response_code(404);
    exit('Archivo no encontrado.');
}

$mimes = ['pdf' => 'application/pdf', 'zip' => 'application/zip', 'epub' => 'application/epub+zip', 'mp3' => 'audio/mpeg', 'mp4' => 'video/mp4'];
$extension = strtolower(pathinfo($archivo, PATHINFO_EXTENSION));
$tamano = filesize($ruta);
$inicio = 0;
$fin = $tamano - 1;

header('Content-Type: ' . ($mimes[$extension] ?? 'application/octet-stream'));
header('Content-Disposition: attachment; filename="' . $archivo . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');
header('Accept-Ranges: bytes');

if (isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $range)) {
    if ($range[1] !== '') $inicio = (int) $range[1];
    if ($range[2] !== '') $fin = min((int) $range[2], $tamano - 1);
    if ($inicio > $fin || $inicio >= $tamano) {
        http_response_code(416);
        header('Content-Range: bytes */' . $tamano);
        exit;
    }
    http_response_code(206);
    header('Content-Range: bytes ' . $inicio . '-' . $fin . '/' . $tamano);
}
header('Content-Length: ' . ($fin - $inicio + 1));

$flujo = fopen($ruta, 'rb');
fseek($flujo, $inicio);
$restante = $fin - $inicio + 1;
while ($restante > 0 && !feof($flujo)) {
    $datos = fread($flujo, min(8192, $restante));
    if ($datos === false || $datos === '') break;
    echo $datos;
    $restante -= strlen($datos);
    flush();
}
fclose($flujo);
exit;
