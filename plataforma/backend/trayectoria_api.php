<?php
/** Acciones de la persona en «Mi trayectoria» (Trayectoria de Facilitador(a) Arjuna). Formularios normales con aviso flash. */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/trayectoria_facilitacion.php';
require_login(BASE_URL . '/index.php?action=ingreso');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/panel/dashboard.php?action=trayectoria');
    exit;
}
requerir_csrf_form();
trayectoria_asegurar_esquema($conn);
$usuarioId = (int) $_SESSION['usuario_perfil_id'];
$accion = (string) ($_POST['accion'] ?? '');
$ids = array_map('intval', (array) ($_POST['evidencias'] ?? []));
$msg = '';
$err = '';
try {
    switch ($accion) {
        case 'enviar':
            trayectoria_enviar($conn, $usuarioId, $ids, (string) ($_POST['mensaje'] ?? ''), !empty($_POST['consentimiento']));
            $msg = 'Solicitud enviada. El admin revisará tu avance y solo las evidencias privadas que elegiste.';
            break;
        case 'evidencias':
            trayectoria_cambiar_evidencias($conn, $usuarioId, $ids);
            $msg = 'Selección de evidencias actualizada.';
            break;
        case 'practica':
            trayectoria_solicitar_practica($conn, $usuarioId, (string) ($_POST['practica_nota'] ?? ''));
            $msg = 'Pediste la valoración de tu práctica. El admin la revisará con la rúbrica.';
            break;
        default:
            throw new RuntimeException('Acción no válida.');
    }
} catch (Throwable $e) {
    $err = $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo guardar. Intenta de nuevo.';
    if (!$e instanceof RuntimeException) error_log('trayectoria_api: ' . $e->getMessage());
}
if (es_peticion_ajax()) {
    header('Content-Type: application/json');
    echo json_encode(['success' => $err === '', 'mensaje' => $err ?: $msg, 'reload' => true]);
    exit;
}
$_SESSION['roles_flash'] = $err ?: $msg;
$_SESSION['roles_flash_error'] = $err !== '';
header('Location: ' . BASE_URL . '/panel/dashboard.php?action=trayectoria');
exit;
