<?php
// Admin → Pagos → «Editar compra» (modal _pago_editar_modal.php). Lógica en
// backend/pagos_edicion.php. POST: pago_id, tipo, item_id, monto, cantidad, motivo, avisar.
require_once __DIR__ . '/../../backend/auth.php';
require_role('admin');
require_once __DIR__ . '/../../backend/pagos_edicion.php';
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { echo json_encode(['success' => false, 'mensaje' => 'Método no válido.']); exit; }
requerir_csrf_form();
try {
    $r = pago_editar($conn, (int) ($_POST['pago_id'] ?? 0), [
        'tipo' => $_POST['tipo'] ?? '', 'item_id' => $_POST['item_id'] ?? 0, 'monto' => $_POST['monto'] ?? -1,
        'cantidad' => $_POST['cantidad'] ?? 1, 'metodo' => $_POST['metodo'] ?? '', 'motivo' => $_POST['motivo'] ?? '', 'avisar' => !empty($_POST['avisar']),
    ], (int) $_SESSION['usuario_perfil_id']);
    echo json_encode(['success' => true, 'mensaje' => $r['mensaje'], 'aviso' => $r['aviso']]);
} catch (RuntimeException $e) {
    echo json_encode(['success' => false, 'mensaje' => $e->getMessage()]);
}
