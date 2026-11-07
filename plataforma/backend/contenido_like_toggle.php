<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/contenido_likes.php';

header('Content-Type: application/json; charset=utf-8');
requerir_csrf_json();

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Inicia sesion para dar Me gusta.']);
    exit;
}

$tipo = trim((string) ($_POST['tipo'] ?? ''));
$contenidoId = (int) ($_POST['contenido_id'] ?? 0);
$usuario = current_user();
if (!contenido_like_objetivo_permitido($conn, $tipo, $contenidoId, $usuario)) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'El contenido no esta disponible.']);
    exit;
}

contenido_likes_asegurar_esquema($conn);
$usuarioId = (int) $usuario['id'];
$conn->begin_transaction();
try {
    $stmt = $conn->prepare(
        'SELECT id FROM contenido_likes
         WHERE usuario_id = ? AND tipo = ? AND contenido_id = ? FOR UPDATE'
    );
    $stmt->bind_param('isi', $usuarioId, $tipo, $contenidoId);
    $stmt->execute();
    $likeId = (int) ($stmt->get_result()->fetch_assoc()['id'] ?? 0);
    $stmt->close();

    if ($likeId > 0) {
        $stmt = $conn->prepare('DELETE FROM contenido_likes WHERE id = ?');
        $stmt->bind_param('i', $likeId);
        $stmt->execute();
        $stmt->close();
        $activo = false;
    } else {
        $stmt = $conn->prepare(
            'INSERT INTO contenido_likes (usuario_id,tipo,contenido_id) VALUES (?,?,?)'
        );
        $stmt->bind_param('isi', $usuarioId, $tipo, $contenidoId);
        $stmt->execute();
        $stmt->close();
        $activo = true;
    }
    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    error_log('[contenido_like_toggle] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'No fue posible guardar el Me gusta.']);
    exit;
}

$resumen = contenido_like_resumen($conn, $tipo, $contenidoId, $usuarioId);
echo json_encode(['success' => true, 'activo' => $activo, 'total' => $resumen['total']]);
