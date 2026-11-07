<?php
// Sirve un audio protegido de leccion_audios. El archivo vive fuera de
// alcance directo (uploads/audios_protegidos/.htaccess deniega todo) —
// esta es la única puerta, y revalida acceso en cada request (mismo
// criterio que leccion.php: inscripción real, no solo sesión iniciada).
// La lección puede ser de curso O evento (nunca ambos) — se revalida según
// cuál sea. Soporta Range para que el reproductor pueda buscar/adelantar.
require_once __DIR__ . '/auth.php';

$audioId = (int) ($_GET['id'] ?? 0);

$stmt = $conn->prepare(
    'SELECT a.ruta_archivo, l.curso_id, l.evento_id, l.vista_previa, l.estado_publicacion
     FROM leccion_audios a
     JOIN lecciones l ON l.id = a.leccion_id
     WHERE a.id = ?'
);
$stmt->bind_param('i', $audioId);
$stmt->execute();
$audio = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$audio || ($audio['curso_id'] === null && $audio['evento_id'] === null)) {
    http_response_code(404);
    exit('Audio no encontrado.');
}

$usuario = current_user();
$esDemo = (int) $audio['vista_previa'] === 1 && $audio['estado_publicacion'] === 'publicado';
$tieneAcceso = $usuario && ($audio['curso_id'] !== null
    ? usuario_tiene_acceso_curso((int) $usuario['id'], (int) $audio['curso_id'])
    : usuario_esta_inscrito_evento((int) $usuario['id'], (int) $audio['evento_id']));

// Mismo bypass que content/leccion.php: un admin viendo su propio borrador
// en "Vista previa" no tiene por qué estar inscrito para escuchar lo que
// él mismo insertó — sin esto, el reproductor fallaba en cualquier
// borrador donde el admin de prueba no se hubiera inscrito a sí mismo.
$esPreview = $usuario && $usuario['rol'] === 'admin' && ($_GET['preview'] ?? '') === '1';
$tieneAcceso = ($tieneAcceso && $audio['estado_publicacion'] === 'publicado') || $esPreview;

if (!$tieneAcceso && !$esDemo) {
    http_response_code(403);
    exit('No tienes acceso a este audio.');
}

$rutaAbsoluta = __DIR__ . '/../' . $audio['ruta_archivo'];
if (!is_file($rutaAbsoluta)) {
    http_response_code(404);
    exit('El archivo ya no está disponible en el servidor.');
}

$extension = strtolower((string) pathinfo($rutaAbsoluta, PATHINFO_EXTENSION));
$tiposMime = ['mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4', 'wav' => 'audio/wav', 'ogg' => 'audio/ogg'];
$mime = $tiposMime[$extension] ?? 'application/octet-stream';

$tamano = filesize($rutaAbsoluta);
if ($tamano === false || $tamano <= 0) {
    http_response_code(404);
    exit('El audio está vacío o no se puede leer.');
}
$inicio = 0;
$fin = $tamano - 1;

// Libera la sesión antes de una transferencia potencialmente larga. Si no,
// PHP conserva el lock y bloquea progreso, navegación u otras peticiones del
// mismo usuario hasta terminar de enviar el audio.
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
set_time_limit(0);
ini_set('zlib.output_compression', '0');
while (ob_get_level() > 0) ob_end_clean();

header('Content-Type: ' . $mime);
header('Accept-Ranges: bytes');
header('Content-Disposition: inline; filename="' . rawurlencode(basename($rutaAbsoluta)) . '"');
header('Cache-Control: private, max-age=0, must-revalidate');
header('X-Accel-Buffering: no');
header('Content-Encoding: identity');

$encabezadoRange = trim((string) ($_SERVER['HTTP_RANGE'] ?? $_SERVER['REDIRECT_HTTP_RANGE'] ?? ''));
if ($encabezadoRange === '' && function_exists('getallheaders')) {
    foreach (getallheaders() as $nombreEncabezado => $valorEncabezado) {
        if (strcasecmp((string) $nombreEncabezado, 'Range') === 0) {
            $encabezadoRange = trim((string) $valorEncabezado);
            break;
        }
    }
}
header('X-Audio-Streaming: progressive');
header('X-Audio-Range-Request: ' . ($encabezadoRange !== '' ? 'yes' : 'no'));

if ($encabezadoRange !== '') {
    // Solo se admite un rango. Los reproductores HTML usan uno por request;
    // responder multipart aquí añadiría complejidad sin mejorar el buffering.
    if (!preg_match('/^bytes=(\d*)-(\d*)$/', $encabezadoRange, $m)
        || ($m[1] === '' && $m[2] === '')) {
        http_response_code(416);
        header('Content-Range: bytes */' . $tamano);
        exit;
    }
    if ($m[1] === '') {
        $longitudSufijo = max(1, (int) $m[2]);
        $inicio = max(0, $tamano - $longitudSufijo);
    } else {
        $inicio = (int) $m[1];
        if ($m[2] !== '') $fin = (int) $m[2];
    }
    $fin = min($fin, $tamano - 1);
    if ($inicio < 0 || $inicio >= $tamano || $inicio > $fin) {
        http_response_code(416);
        header('Content-Range: bytes */' . $tamano);
        exit;
    }
    http_response_code(206);
    header('Content-Range: bytes ' . $inicio . '-' . $fin . '/' . $tamano);
}

header('Content-Length: ' . ($fin - $inicio + 1));

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') exit;

$flujo = fopen($rutaAbsoluta, 'rb');
if ($flujo === false) {
    http_response_code(500);
    exit;
}
fseek($flujo, $inicio);
$restante = $fin - $inicio + 1;
$bloque = 65536;
while ($restante > 0 && !feof($flujo) && !connection_aborted()) {
    $leer = (int) min($bloque, $restante);
    $datos = fread($flujo, $leer);
    if ($datos === false || $datos === '') break;
    echo $datos;
    $restante -= strlen($datos);
    flush();
}
fclose($flujo);
