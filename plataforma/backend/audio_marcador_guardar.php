<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/audio_marcadores.php';

header('Content-Type: application/json; charset=utf-8');
requerir_csrf_json();
if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Inicia sesión para guardar marcadores.']);
    exit;
}

$usuario = current_user();
$usuarioId = (int) $usuario['id'];
$esAdmin = ($usuario['rol'] ?? '') === 'admin';
$accion = trim((string) ($_POST['accion'] ?? 'guardar'));
$audioId = (int) ($_POST['audio_id'] ?? 0);
$audio = audio_marcadores_audio_permitido($conn, $audioId, $usuario);
if (!$audio) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'El audio no está disponible.']);
    exit;
}

audio_marcadores_asegurar_esquema($conn);
$marcadorId = (int) ($_POST['marcador_id'] ?? 0);
$marcador = null;
if ($marcadorId > 0) {
    $stmt = $conn->prepare(
        'SELECT id,audio_id,usuario_id,alcance FROM audio_marcadores WHERE id = ? AND audio_id = ? LIMIT 1'
    );
    $stmt->bind_param('ii', $marcadorId, $audioId);
    $stmt->execute();
    $marcador = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$marcador) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Marcador no encontrado.']);
        exit;
    }
}

$puedeEditar = $marcador && ($marcador['alcance'] === 'publico'
    ? $esAdmin
    : (int) $marcador['usuario_id'] === $usuarioId);

if ($accion === 'eliminar') {
    if (!$puedeEditar) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'No puedes eliminar este marcador.']);
        exit;
    }
    $stmt = $conn->prepare('DELETE FROM audio_marcadores WHERE id = ?');
    $stmt->bind_param('i', $marcadorId);
    $stmt->execute();
    $stmt->close();
} elseif ($accion === 'toggle') {
    if (!$marcador || !$esAdmin || $marcador['alcance'] !== 'publico') {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Solo un administrador puede cambiar la visibilidad.']);
        exit;
    }
    $stmt = $conn->prepare('UPDATE audio_marcadores SET activo = IF(activo = 1, 0, 1) WHERE id = ?');
    $stmt->bind_param('i', $marcadorId);
    $stmt->execute();
    $stmt->close();
} elseif ($accion === 'guardar') {
    $posicion = max(0, min(604800, (int) ($_POST['posicion_seg'] ?? 0)));
    $titulo = trim((string) ($_POST['titulo'] ?? ''));
    $nota = trim((string) ($_POST['nota'] ?? ''));
    $titulo = mb_substr($titulo, 0, 120);
    $nota = $nota !== '' ? mb_substr($nota, 0, 2000) : null;
    if ($titulo === '') {
        $titulo = 'Marcador ' . floor($posicion / 60) . ':' . str_pad((string) ($posicion % 60), 2, '0', STR_PAD_LEFT);
    }
    $alcanceSolicitado = (string) ($_POST['alcance'] ?? 'personal');
    $alcance = $esAdmin && $alcanceSolicitado === 'publico' ? 'publico' : 'personal';

    if ($marcadorId > 0) {
        if (!$puedeEditar) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'No puedes editar este marcador.']);
            exit;
        }
        $stmt = $conn->prepare(
            "UPDATE audio_marcadores
             SET alcance = ?, posicion_seg = ?, titulo = ?, nota = ?,
                 activo = IF(? = 'personal', 1, activo)
             WHERE id = ?"
        );
        $stmt->bind_param('sisssi', $alcance, $posicion, $titulo, $nota, $alcance, $marcadorId);
    } else {
        $stmt = $conn->prepare(
            'INSERT INTO audio_marcadores (audio_id,usuario_id,alcance,posicion_seg,titulo,nota)
             VALUES (?,?,?,?,?,?)'
        );
        $stmt->bind_param('iisiss', $audioId, $usuarioId, $alcance, $posicion, $titulo, $nota);
    }
    $stmt->execute();
    $stmt->close();
} else {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Acción no válida.']);
    exit;
}

echo json_encode([
    'success' => true,
    'marcadores' => audio_marcadores_de_audio($conn, $audioId, $usuarioId, $esAdmin),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
