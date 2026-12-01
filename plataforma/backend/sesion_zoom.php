<?php
// «Ver acceso» de una sesión en vivo (content/leccion.php): la liga de Zoom
// nunca se imprime en la página; este endpoint confirma que quien la pide
// está inscrito al evento (o es admin) y solo entonces redirige. Usa el Zoom
// propio de la sesión o, si no tiene, el del evento (si su ubicación es un enlace).
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/sesiones_evento.php';
sesiones_evento_asegurar_esquema($conn);

$leccionId = (int) ($_GET['id'] ?? 0);
$volver = BASE_URL . '/index.php?action=leccion&id=' . $leccionId;
$usuario = current_user();
if (!$usuario) {
    header('Location: ' . BASE_URL . '/index.php?action=ingreso&volver=' . urlencode('index.php?action=leccion&id=' . $leccionId));
    exit;
}

$stmt = $conn->prepare('SELECT l.evento_id, l.zoom_url, l.estado_publicacion, e.ubicacion FROM lecciones l JOIN eventos e ON e.id = l.evento_id WHERE l.id = ?');
$stmt->bind_param('i', $leccionId);
$stmt->execute();
$fila = $stmt->get_result()->fetch_assoc();
$stmt->close();

$esAdmin = ($usuario['rol'] ?? '') === 'admin';
if (!$fila || (!$esAdmin && ($fila['estado_publicacion'] !== 'publicado' || !usuario_esta_inscrito_evento((int) $usuario['id'], (int) $fila['evento_id'])))) {
    header('Location: ' . $volver);
    exit;
}

$zoom = trim((string) $fila['zoom_url']);
if ($zoom === '' && preg_match('~^https?://\S+$~i', trim((string) $fila['ubicacion']))) $zoom = trim((string) $fila['ubicacion']);
if ($zoom === '' || !preg_match('~^https?://~i', $zoom)) {
    header('Location: ' . $volver);
    exit;
}
header('Cache-Control: no-store');
header('Location: ' . $zoom);
