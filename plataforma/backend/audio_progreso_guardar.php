<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/audio_progreso.php';

header('Content-Type: application/json; charset=utf-8');
requerir_csrf_json();

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Debes iniciar sesión.']);
    exit;
}

$audioId = (int) ($_POST['audio_id'] ?? 0);
$posicion = max(0, min(604800, (int) ($_POST['posicion_seg'] ?? 0)));
$duracion = max(0, min(604800, (int) ($_POST['duracion_seg'] ?? 0)));
$finalizado = !empty($_POST['finalizado']) ? 1 : 0;
$usuario = current_user();
$usuarioId = (int) $usuario['id'];

$stmt = $conn->prepare(
    'SELECT a.leccion_id, l.curso_id, l.evento_id, l.vista_previa, l.estado_publicacion
     FROM leccion_audios a
     JOIN lecciones l ON l.id = a.leccion_id
     WHERE a.id = ? LIMIT 1'
);
$stmt->bind_param('i', $audioId);
$stmt->execute();
$audio = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$audio) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Audio no encontrado.']);
    exit;
}

$cursoId = $audio['curso_id'] !== null ? (int) $audio['curso_id'] : null;
$eventoId = $audio['evento_id'] !== null ? (int) $audio['evento_id'] : null;
$esAdmin = ($usuario['rol'] ?? '') === 'admin';
$tieneAcceso = $esAdmin || ($audio['estado_publicacion'] === 'publicado' && ((int) $audio['vista_previa'] === 1
    || ($cursoId !== null
        ? usuario_tiene_acceso_curso($usuarioId, $cursoId)
        : usuario_esta_inscrito_evento($usuarioId, (int) $eventoId))));

if (!$tieneAcceso) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'No tienes acceso a este audio.']);
    exit;
}

if ($duracion > 0) $posicion = min($posicion, $duracion);
audio_progreso_asegurar_esquema($conn);

$stmt = $conn->prepare(
    'INSERT INTO audio_progreso (usuario_id,audio_id,posicion_seg,duracion_seg,finalizado)
     VALUES (?,?,?,?,?)
     ON DUPLICATE KEY UPDATE posicion_seg=VALUES(posicion_seg), duracion_seg=VALUES(duracion_seg),
       finalizado=VALUES(finalizado), updated_at=CURRENT_TIMESTAMP'
);
$stmt->bind_param('iiiii', $usuarioId, $audioId, $posicion, $duracion, $finalizado);
$stmt->execute();
$stmt->close();

// Una reproducción también cuenta como inicio de la lección, pero nunca la
// completa automáticamente: el usuario conserva el control del botón
// “Marcar como completada”. Esto hace que todos los CTAs existentes detecten
// avance real y que `ultimo_acceso` señale la lección correcta.
$leccionId = (int) $audio['leccion_id'];
$stmt = $conn->prepare(
    'INSERT INTO progreso (usuario_id,curso_id,evento_id,leccion_id,completado,tiempo_visto_seg)
     VALUES (?,?,?,?,0,?)
     ON DUPLICATE KEY UPDATE tiempo_visto_seg=VALUES(tiempo_visto_seg), ultimo_acceso=CURRENT_TIMESTAMP'
);
$stmt->bind_param('iiiii', $usuarioId, $cursoId, $eventoId, $leccionId, $posicion);
$stmt->execute();
$stmt->close();

echo json_encode(['success' => true]);
