<?php
// POST texto=… → comprueba un enlace de promotor (ver backend/comisiones_enlace.php).
// Sesión obligatoria. El admin ve de quién es cualquier código; el promotor solo si es el suyo.
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/comisiones_enlace.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$usuario = current_user();
if (!$usuario) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Inicia sesión de nuevo.']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Método no permitido.']);
    exit;
}
requerir_csrf_json();
// «Ver como» (admin viendo el panel de alguien): se responde como esa persona, sin datos de admin.
$esAdmin = ($usuario['rol'] ?? '') === 'admin' && empty($_SESSION['ver_como']) && !empty($_POST['admin']);
try {
    $r = comisiones_revisar_enlace($conn, mb_substr((string) ($_POST['texto'] ?? ''), 0, 2000), (int) $usuario['id'], $esAdmin);
    if ($esAdmin && $r['promotor']) $r['promotor']['perfil_url'] = BASE_URL . '/panel/admin/usuario_ver.php?id=' . (int) $r['promotor']['id'];
    echo json_encode(['success' => true] + $r);
} catch (Throwable $e) {
    if (function_exists('ra_registrar_error_suave')) ra_registrar_error_suave('comisiones_enlace_api: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'No se pudo comprobar. Intenta de nuevo.']);
}
