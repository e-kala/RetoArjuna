<?php
// Entrega controlada de PDFs/materiales insertados en una leccion. La URL
// estatica de uploads/lecciones_adjuntos esta bloqueada en .htaccess: este
// endpoint comprueba en cada solicitud que el archivo realmente pertenece a
// la leccion y que el visitante puede consumirla (o que es una vista previa
// gratuita publicada).
require_once __DIR__ . '/auth.php';

$leccionId = (int) ($_GET['leccion_id'] ?? 0);
$archivo = basename((string) ($_GET['archivo'] ?? ''));

if ($leccionId < 1 || !preg_match('/^[a-f0-9]{32}\.(pdf|zip|epub|mp3|mp4)$/i', $archivo)) {
    http_response_code(404);
    exit('Archivo no encontrado.');
}

$stmt = $conn->prepare(
    'SELECT l.id, l.curso_id, l.evento_id, l.contenido_texto, l.vista_previa, l.estado_publicacion
     FROM lecciones l
     WHERE l.id = ? LIMIT 1'
);
$stmt->bind_param('i', $leccionId);
$stmt->execute();
$leccion = $stmt->get_result()->fetch_assoc();
$stmt->close();

$rutaRelativa = 'uploads/lecciones_adjuntos/' . $archivo;
$contenido = (string) ($leccion['contenido_texto'] ?? '');
if (!$leccion || stripos($contenido, $rutaRelativa) === false) {
    http_response_code(404);
    exit('Archivo no encontrado.');
}

$usuario = current_user();
$esAdmin = $usuario && ($usuario['rol'] ?? '') === 'admin';
$esDemoPublicada = (int) $leccion['vista_previa'] === 1
    && $leccion['estado_publicacion'] === 'publicado';
$tieneAcceso = false;

if ($esAdmin) {
    $tieneAcceso = true;
} elseif ($leccion['estado_publicacion'] === 'publicado') {
    if ($esDemoPublicada) {
        $tieneAcceso = true;
    } elseif ($usuario && $leccion['curso_id'] !== null) {
        $tieneAcceso = usuario_tiene_acceso_curso((int) $usuario['id'], (int) $leccion['curso_id']);
    } elseif ($usuario && $leccion['evento_id'] !== null) {
        $tieneAcceso = usuario_esta_inscrito_evento((int) $usuario['id'], (int) $leccion['evento_id']);
    }
}

if (!$tieneAcceso) {
    http_response_code($usuario ? 403 : 401);
    header('Content-Type: text/plain; charset=utf-8');
    exit($usuario ? 'No tienes acceso a este material.' : 'Inicia sesion para acceder a este material.');
}

$ruta = __DIR__ . '/../' . $rutaRelativa;
if (!is_file($ruta) || !is_readable($ruta)) {
    http_response_code(404);
    exit('Archivo no encontrado.');
}

$mimes = [
    'pdf' => 'application/pdf',
    'zip' => 'application/zip',
    'epub' => 'application/epub+zip',
    'mp3' => 'audio/mpeg',
    'mp4' => 'video/mp4',
];
$extension = strtolower(pathinfo($archivo, PATHINFO_EXTENSION));
$disposicion = isset($_GET['descargar']) ? 'attachment' : 'inline';

// El nombre de descarga usa el nombre público (editable desde el editor,
// ver pf_url_adjunto_leccion_protegido()) en vez del hash en disco — el
// hash sigue siendo la única forma de localizar el archivo real, esto solo
// cambia la etiqueta que ve el usuario al descargar.
$nombreDescarga = trim((string) ($_GET['nombre'] ?? ''));
$nombreDescarga = preg_replace('/[\\\\\/:*?"<>|\x00-\x1f]+/', '-', $nombreDescarga);
$nombreDescarga = trim((string) $nombreDescarga, '. ');
if ($nombreDescarga === '') {
    $nombreDescarga = $archivo;
} elseif (!preg_match('/\.' . preg_quote($extension, '/') . '$/i', $nombreDescarga)) {
    $nombreDescarga .= '.' . $extension;
}

header('Content-Type: ' . ($mimes[$extension] ?? 'application/octet-stream'));
header('Content-Length: ' . filesize($ruta));
header('Content-Disposition: ' . $disposicion . '; filename="' . $nombreDescarga . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');
readfile($ruta);
exit;
