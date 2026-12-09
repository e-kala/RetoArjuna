<?php
// Red Arjuna v1.1 (reparto_compartido): el comprador elige, antes de pagar,
// a quién favorece la comisión cuando su origen comercial y el promotor del
// enlace son personas distintas (70/30 por defecto a favor del origen; 30/70
// si elige al vendedor). Solo cambia el reparto entre ellos: el precio es el
// mismo y el origen no cambia. Se guarda en sesión y, si ya había un intento
// de pago sin confirmar, se rehace su reparto.
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../comisiones.php';
header('Content-Type: application/json');
requerir_csrf_json();
if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Debes iniciar sesión.']);
    exit;
}
$datos = json_decode((string) file_get_contents('php://input'), true) ?: $_POST;
$tipo = (string) ($datos['tipo'] ?? '');
$itemId = (int) ($datos['item_id'] ?? 0);
$eleccion = ($datos['eleccion'] ?? '') === 'vendedor' ? 'vendedor' : 'origen';
if (!in_array($tipo, ['curso', 'evento', 'producto'], true) || $itemId <= 0) {
    echo json_encode(['success' => false, 'message' => 'Datos incompletos.']);
    exit;
}
$usuarioId = (int) $_SESSION['usuario_perfil_id'];
try {
    if (!red11_eleccion_checkout($conn, $usuarioId, $tipo, $itemId)) {
        echo json_encode(['success' => true, 'aplica' => false]);
        exit;
    }
    $_SESSION['reparto_eleccion'][$tipo . ':' . $itemId] = $eleccion;
    $col = $tipo . '_id';
    $s = $conn->prepare("SELECT id FROM pagos WHERE usuario_id=? AND $col=? AND estado='pendiente' AND modo='live' ORDER BY id DESC LIMIT 5");
    $s->bind_param('ii', $usuarioId, $itemId);
    $s->execute();
    foreach ($s->get_result()->fetch_all(MYSQLI_ASSOC) as $p) red11_reparto_reaplicar($conn, (int) $p['id'], $eleccion);
    $s->close();
    echo json_encode(['success' => true, 'aplica' => true, 'eleccion' => $eleccion]);
} catch (Throwable $e) {
    error_log('reparto_eleccion: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'No se pudo guardar tu elección. Intenta de nuevo.']);
}
