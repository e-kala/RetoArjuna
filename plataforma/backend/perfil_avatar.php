<?php
// Sube o quita la foto de perfil propia (Mi perfil). POST accion=subir con el
// archivo «avatar» (ya recortado a cuadro por el navegador) o accion=quitar.
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/uploads.php';
require_once __DIR__ . '/avatar.php';
header('Content-Type: application/json');
requerir_csrf_json();

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Debes iniciar sesión.']);
    exit;
}

$usuarioId = (int) $_SESSION['usuario_perfil_id'];
$stmt = $conn->prepare('SELECT avatar_cache FROM usuarios_perfil WHERE id = ?');
$stmt->bind_param('i', $usuarioId);
$stmt->execute();
$anterior = (string) ($stmt->get_result()->fetch_assoc()['avatar_cache'] ?? '');
$stmt->close();

$accion = (string) ($_POST['accion'] ?? 'subir');
$nueva = null;
if ($accion === 'subir') {
    try {
        $nueva = procesar_subida_imagen('avatar', 'avatares');
    } catch (RuntimeException $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
    if ($nueva === null) {
        echo json_encode(['success' => false, 'message' => 'Elige una imagen.']);
        exit;
    }
    // Además del tipo (finfo), que de verdad se pueda leer como imagen.
    $info = @getimagesize(__DIR__ . '/../' . $nueva);
    if (!$info || $info[0] < 32 || $info[1] < 32) {
        avatar_borrar_archivo($nueva);
        echo json_encode(['success' => false, 'message' => 'La imagen no es válida o es demasiado pequeña.']);
        exit;
    }
} elseif ($accion !== 'quitar') {
    echo json_encode(['success' => false, 'message' => 'Acción no válida.']);
    exit;
}

$stmt = $conn->prepare('UPDATE usuarios_perfil SET avatar_cache = ? WHERE id = ?');
$stmt->bind_param('si', $nueva, $usuarioId);
$stmt->execute();
$stmt->close();
$_SESSION['avatar'] = $nueva;
if ($anterior !== '' && $anterior !== $nueva) avatar_borrar_archivo($anterior);

echo json_encode(['success' => true, 'url' => avatar_url($nueva)]);
