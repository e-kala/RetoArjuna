<?php
require_once __DIR__ . '/../../backend/auth.php';
require_once __DIR__ . '/_listado_acciones.php';
require_role('admin');
requerir_csrf_form();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_listado_acciones_basicas($conn, 'cupones', [
        'eliminar' => 'eliminar_cupon',
        'eliminado' => 'Cupón eliminado.',
        'mensajes' => ['Cupón activado.', 'Cupón desactivado.'],
        'botones' => ['Desactivar', 'Activar'],
        'estados' => ['<span class="badge bg-success">Activo</span>', '<span class="badge bg-secondary">Desactivado</span>'],
    ]);
    header('Location: cupones.php');
    exit;
}

$cupones = $conn->query(
    "SELECT c.*,
       (SELECT COUNT(*) FROM pagos WHERE cupon_id = c.id AND estado = 'confirmado') +
       (SELECT COUNT(*) FROM membresia_suscripciones WHERE cupon_id = c.id AND estado = 'activa') AS usos,
       (SELECT COUNT(*) FROM cupon_alcance WHERE cupon_id = c.id) AS n_alcance
     FROM cupones c
     ORDER BY c.created_at DESC"
)->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Cupones';
include __DIR__ . '/_header.php';
?>
<div class="d-flex justify-content-between mb-3">
  <h1 class="h4">Cupones</h1>
  <a href="cupon_form.php" class="btn btn-success btn-sm">+ Nuevo cupón</a>
</div>
<p class="text-muted small">Cupones internos (calculados en la plataforma, no en Stripe) — código o enlace, un solo uso por Cuenta Arjuna.</p>
<div class="table-responsive">
<table class="table table-bordered bg-white">
  <thead><tr><th>Código</th><th>Descuento</th><th>Alcance</th><th>Vigencia</th><th>Usos</th><th>Creado</th><th>Estado</th><th>Acciones</th></tr></thead>
  <tbody>
    <?php foreach ($cupones as $c): ?>
      <tr>
        <td><code><?= htmlspecialchars($c['codigo']) ?></code> <?= $c['origen'] === 'incentivo_cuenta_nueva' ? '<span class="badge bg-info">incentivo cuenta nueva</span>' : '' ?> <?= $c['combinable'] ? '<span class="badge bg-secondary">combinable</span>' : '' ?></td>
        <td><?= $c['tipo_descuento'] === 'monto' ? '$' . number_format((float) $c['valor'], 2) : (float) $c['valor'] . '%' ?></td>
        <td><?= (int) $c['n_alcance'] === 0 ? 'Global' : $c['n_alcance'] . ' ítem(s)' ?></td>
        <td class="small">
          <?php if ($c['vigencia_tipo'] === 'meses'): ?>
            Por <?= (int) $c['vigencia_meses'] ?> mes<?= (int) $c['vigencia_meses'] === 1 ? '' : 'es' ?> (membresía)
          <?php elseif ($c['vigencia_tipo'] === 'una_vez'): ?>
            Un solo uso
          <?php else: ?>
            Para siempre
          <?php endif; ?>
          <?php if ($c['fecha_inicio'] || $c['fecha_fin']): ?>
            <br><span class="text-muted"><?= $c['fecha_inicio'] ? htmlspecialchars($c['fecha_inicio']) : 'sin inicio' ?> — <?= $c['fecha_fin'] ? htmlspecialchars($c['fecha_fin']) : 'sin fin' ?></span>
          <?php endif; ?>
        </td>
        <td><?= (int) $c['usos'] ?><?= $c['usos_totales'] !== null ? ' / ' . (int) $c['usos_totales'] : '' ?></td>
        <td><?= htmlspecialchars(date('d/m/Y', strtotime($c['created_at']))) ?></td>
        <td data-ajax-estado><?= (int) $c['activo'] === 1 ? '<span class="badge bg-success">Activo</span>' : '<span class="badge bg-secondary">Desactivado</span>' ?></td>
        <td class="d-flex gap-2">
          <a href="cupon_form.php?id=<?= (int) $c['id'] ?>" class="btn btn-sm btn-outline-primary">Editar</a>
          <form method="post" data-ajax="toggle" class="d-flex align-items-center"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><input type="hidden" name="accion" value="toggle_activo"><div class="form-check form-switch mb-0"><input type="checkbox" class="form-check-input" role="switch" <?= (int) $c['activo'] === 1 ? 'checked' : '' ?> aria-label="<?= (int) $c['activo'] === 1 ? 'Desactivar' : 'Activar' ?>"></div></form>
          <form method="post" data-ajax="eliminar" data-confirm="¿Eliminar este cupón?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><input type="hidden" name="accion" value="eliminar_cupon"><button class="btn btn-sm btn-outline-danger">Eliminar</button></form>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$cupones): ?><tr><td colspan="8" class="text-muted">No hay cupones todavía.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
<?php include __DIR__ . '/_footer.php'; ?>
