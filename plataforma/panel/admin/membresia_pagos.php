<?php
// Historial de pagos de una membresía manual/transferencia (ver
// backend/membresia_pagos.php). GET ?suscripcion_id=N → fragmento HTML que
// Admin → Membresías muestra en un modal. POST accion=eliminar → borra un
// registro capturado por error (el archivo del comprobante se conserva).
require_once __DIR__ . '/../../backend/auth.php';
require_once __DIR__ . '/../../backend/membresia_pagos.php';
require_role('admin');
header('Cache-Control: no-store');
membresia_pagos_esquema($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    if (!csrf_valido($_POST['csrf_token'] ?? null)) {
        echo json_encode(['success' => false, 'mensaje' => 'Sesión vencida, recarga la página.']);
        exit;
    }
    $id = (int) ($_POST['id'] ?? 0);
    $stmt = $conn->prepare('DELETE FROM membresia_pagos WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $ok = $stmt->affected_rows > 0;
    $stmt->close();
    echo json_encode(['success' => $ok, 'mensaje' => $ok ? 'Pago eliminado del historial.' : 'No se encontró el pago.']);
    exit;
}

$suscripcionId = (int) ($_GET['suscripcion_id'] ?? 0);
$pagos = membresia_pagos_de($conn, $suscripcionId);
$h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
?>
<?php if (!$pagos): ?>
  <p class="text-muted mb-0">Todavía no hay pagos registrados para esta membresía. Usa «Registrar pago» para agregar el de cada mes o periodo, con su comprobante.</p>
<?php else: ?>
  <div class="table-responsive">
  <table class="table table-sm align-middle mb-0" data-sin-filtros>
    <thead><tr><th>Periodo</th><th>Monto</th><th>Comprobante</th><th>Nota</th><th>Registrado</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($pagos as $p): ?>
      <tr>
        <td class="text-nowrap"><?= $p['periodo_inicio'] ? $h(date('d/m/Y', strtotime($p['periodo_inicio']))) : '—' ?> → <?= $p['periodo_fin'] ? $h(date('d/m/Y', strtotime($p['periodo_fin']))) : 'sin vencimiento' ?></td>
        <td class="text-nowrap"><?= $p['monto'] !== null ? '$' . number_format((float) $p['monto'], 2) : '—' ?></td>
        <td>
          <?php if ($p['comprobante_url']): ?>
            <a href="../../<?= $h($p['comprobante_url']) ?>" target="_blank" rel="noopener" data-comprobante-zoom><i class="bi bi-<?= str_ends_with($p['comprobante_url'], '.pdf') ? 'file-earmark-pdf' : 'image' ?>"></i> Ver</a>
          <?php else: ?><span class="text-muted">—</span><?php endif; ?>
        </td>
        <td class="small"><?= $p['nota'] ? $h($p['nota']) : '<span class="text-muted">—</span>' ?></td>
        <td class="small text-nowrap"><?= $h(date('d/m/Y', strtotime($p['created_at']))) ?><br><span class="text-muted"><?= $h($p['registrado_por_nombre'] ?? '') ?></span></td>
        <td><button type="button" class="btn btn-sm btn-link text-danger p-0" data-pago-eliminar="<?= (int) $p['id'] ?>" title="Eliminar este registro (capturado por error)"><i class="bi bi-trash"></i></button></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
<?php endif; ?>
