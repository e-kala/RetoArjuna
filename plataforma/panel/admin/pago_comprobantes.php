<?php
// Admin → Pagos → «Comprobantes» de una compra (modal _pago_comprobantes_modal.php).
//   GET  ?pago_id=N                                  → lista
//   POST accion=subir, pago_id, comprobante, monto?, nota?
//   POST accion=quitar, id
// Lógica en backend/pago_comprobantes.php.
require_once __DIR__ . '/../../backend/auth.php';
require_role('admin');
require_once __DIR__ . '/../../backend/pago_comprobantes.php';
require_once __DIR__ . '/../../backend/uploads.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function pc_respuesta(mysqli $conn, int $pagoId, array $extra = []): void
{
    $s = $conn->prepare(
        "SELECT p.id, p.monto, p.estado, p.metodo_pago, u.username_cache usuario,
                COALESCE(c.titulo, e.titulo, pr.nombre, 'Compra') articulo
         FROM pagos p JOIN usuarios_perfil u ON u.id = p.usuario_id
         LEFT JOIN cursos c ON c.id = p.curso_id LEFT JOIN eventos e ON e.id = p.evento_id LEFT JOIN productos pr ON pr.id = p.producto_id
         WHERE p.id = ?"
    );
    $s->bind_param('i', $pagoId);
    $s->execute();
    $pago = $s->get_result()->fetch_assoc();
    $s->close();
    if (!$pago) { http_response_code(404); echo json_encode(['success' => false, 'mensaje' => 'Esa compra no existe.']); exit; }
    $lista = array_map(function ($c) {
        $c['url'] = BASE_URL . '/' . ltrim($c['url'], '/');
        $c['monto'] = $c['monto'] !== null ? (float) $c['monto'] : null;
        $c['fecha'] = date('d/m/Y H:i', strtotime($c['created_at']));
        $c['es_pdf'] = str_ends_with(strtolower($c['url']), '.pdf');
        return $c;
    }, pago_comprobantes_lista($conn, $pagoId));
    $suma = array_sum(array_map(fn($c) => (float) ($c['monto'] ?? 0), $lista));
    echo json_encode(['success' => true, 'pago' => ['id' => (int) $pago['id'], 'monto' => (float) $pago['monto'], 'estado' => $pago['estado'], 'usuario' => $pago['usuario'], 'articulo' => $pago['articulo']], 'comprobantes' => $lista, 'suma' => $suma] + $extra);
    exit;
}

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        pc_respuesta($conn, (int) ($_GET['pago_id'] ?? 0));
    }
    requerir_csrf_json();
    $accion = (string) ($_POST['accion'] ?? '');
    if ($accion === 'subir') {
        $pagoId = (int) ($_POST['pago_id'] ?? 0);
        $s = $conn->prepare('SELECT id FROM pagos WHERE id = ?');
        $s->bind_param('i', $pagoId);
        $s->execute();
        if (!$s->get_result()->fetch_row()) throw new RuntimeException('Esa compra no existe.');
        $s->close();
        $url = procesar_subida_comprobante('comprobante', 'comprobantes');
        if ($url === null) throw new RuntimeException('Elige el archivo del comprobante (foto o PDF).');
        $montoTxt = trim((string) ($_POST['monto'] ?? ''));
        $monto = $montoTxt === '' ? null : round((float) str_replace([',', '$', ' '], ['', '', ''], $montoTxt), 2);
        if ($monto !== null && $monto < 0) throw new RuntimeException('El monto no puede ser negativo.');
        pago_comprobantes_agregar($conn, $pagoId, $url, 'admin', (int) $_SESSION['usuario_perfil_id'], $monto, (string) ($_POST['nota'] ?? ''));
        pc_respuesta($conn, $pagoId, ['mensaje' => 'Comprobante agregado.']);
    }
    if ($accion === 'quitar') {
        $id = (int) ($_POST['id'] ?? 0);
        pago_comprobantes_asegurar_esquema($conn);
        $s = $conn->prepare('SELECT pago_id FROM pago_comprobantes WHERE id = ?');
        $s->bind_param('i', $id);
        $s->execute();
        $pagoId = (int) ($s->get_result()->fetch_row()[0] ?? 0);
        $s->close();
        if (!$pagoId || !pago_comprobantes_quitar($conn, $id)) throw new RuntimeException('Ese comprobante ya no existe.');
        pc_respuesta($conn, $pagoId, ['mensaje' => 'Comprobante quitado de la lista.']);
    }
    throw new RuntimeException('Acción no válida.');
} catch (RuntimeException $e) {
    echo json_encode(['success' => false, 'mensaje' => $e->getMessage()]);
}
