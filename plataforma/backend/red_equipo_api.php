<?php
// API de «Mi red» ampliada (ver backend/red_equipo.php). Solo personas de la red propia.
//   GET  ?accion=lista            → árbol ampliado
//   GET  ?accion=persona&id=N     → detalle de una persona
//   POST accion=nota, id, nota    → guarda la nota privada de seguimiento (con CSRF)
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/red_equipo.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$usuario = current_user();
if (!$usuario) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Inicia sesión de nuevo.']);
    exit;
}
$uid = (int) $usuario['id'];
$accion = (string) ($_POST['accion'] ?? $_GET['accion'] ?? '');
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $accion === 'nota') {
        requerir_csrf_json();
        if (!empty($_SESSION['ver_como'])) throw new RuntimeException('En «Ver como» no se guardan notas.');
        $ok = red_eq_guardar_nota($conn, $uid, (int) ($_POST['id'] ?? 0), (string) ($_POST['nota'] ?? ''));
        echo json_encode($ok ? ['success' => true, 'message' => 'Nota guardada.'] : ['success' => false, 'message' => 'Esa persona no está en tu red.']);
    } elseif ($accion === 'lista') {
        echo json_encode(['success' => true, 'personas' => red_eq_lista($conn, $uid)]);
    } elseif ($accion === 'persona') {
        $p = red_eq_persona($conn, $uid, (int) ($_GET['id'] ?? 0));
        if (!$p) { http_response_code(404); echo json_encode(['success' => false, 'message' => 'Esa persona no está en tu red.']); exit; }
        echo json_encode(['success' => true, 'persona' => $p]);
    } else {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Acción no válida.']);
    }
} catch (Throwable $e) {
    if (function_exists('ra_registrar_error_suave')) ra_registrar_error_suave('red_equipo_api: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo cargar. Intenta de nuevo.']);
}
