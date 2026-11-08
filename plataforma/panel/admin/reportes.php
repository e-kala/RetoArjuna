<?php
require_once __DIR__ . '/../../backend/auth.php';
require_role('admin');

// Filtro live/prueba — nunca "todos" aquí (a diferencia de pagos.php): sumar
// dinero real con montos de prueba en el mismo total sería engañoso. Por
// defecto "live" (lo que de verdad importa); "prueba" sirve para revisar tus
// propias pruebas de pago sin ensuciar el reporte real.
$modoReporte = ($_GET['modo'] ?? 'live') === 'prueba' ? 'prueba' : 'live';

// Rango de fechas del desglose de pagos confirmados — por defecto los
// últimos 6 meses (mismo default de siempre), pero ahora editable.
$desde = trim((string) ($_GET['desde'] ?? ''));
$hasta = trim((string) ($_GET['hasta'] ?? ''));
if ($desde === '' || !strtotime($desde)) $desde = date('Y-m-d', strtotime('-6 months'));
if ($hasta === '' || !strtotime($hasta)) $hasta = date('Y-m-d');

// Origen del pago: de qué tipo de contenido viene el dinero. Un pago solo
// tiene UNA de estas columnas distinta de NULL (o combo_suscripcion_id para
// un combo de membresía), así que CASE cubre todos los casos sin solapes.
$origenes = [
    'todos'      => 'Todos los orígenes',
    'curso'      => 'Cursos',
    'evento'     => 'Eventos',
    'producto'   => 'Productos',
    'membresia'  => 'Membresías',
    'regalo'     => 'Regalos',
];
$origenFiltro = (string) ($_GET['origen'] ?? 'todos');
if (!isset($origenes[$origenFiltro])) $origenFiltro = 'todos';

$claraOrigen = "CASE
    WHEN p.curso_id IS NOT NULL THEN 'curso'
    WHEN p.evento_id IS NOT NULL THEN 'evento'
    WHEN p.producto_id IS NOT NULL THEN 'producto'
    WHEN p.combo_suscripcion_id IS NOT NULL THEN 'membresia'
    WHEN p.regalo_id IS NOT NULL THEN 'regalo'
    ELSE 'membresia'
END";

$condicionOrigen = $origenFiltro === 'todos' ? '1=1' : "$claraOrigen = ?";

$sqlDesglose = "SELECT $claraOrigen AS origen, COUNT(*) AS n, SUM(p.monto) AS total
     FROM pagos p
     WHERE p.estado = 'confirmado' AND p.modo = ? AND DATE(p.fecha_pago) BETWEEN ? AND ?
       AND $condicionOrigen
     GROUP BY origen ORDER BY total DESC";
if ($origenFiltro === 'todos') {
    $porOrigen = $conn->prepare($sqlDesglose);
    $porOrigen->bind_param('sss', $modoReporte, $desde, $hasta);
} else {
    $porOrigen = $conn->prepare($sqlDesglose);
    $porOrigen->bind_param('ssss', $modoReporte, $desde, $hasta, $origenFiltro);
}
$porOrigen->execute();
$porOrigen = $porOrigen->get_result()->fetch_all(MYSQLI_ASSOC);
$totalDesglose = array_sum(array_column($porOrigen, 'total'));

$porMes = $conn->prepare(
    "SELECT DATE_FORMAT(fecha_pago, '%Y-%m') AS mes, SUM(monto) AS total
     FROM pagos WHERE estado = 'confirmado' AND modo = ? AND fecha_pago >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
     GROUP BY mes ORDER BY mes"
);
$porMes->bind_param('s', $modoReporte);
$porMes->execute();
$porMes = $porMes->get_result()->fetch_all(MYSQLI_ASSOC);

$porMetodo = $conn->prepare(
    "SELECT metodo_pago, COUNT(*) AS n, SUM(monto) AS total
     FROM pagos WHERE estado = 'confirmado' AND modo = ? GROUP BY metodo_pago"
);
$porMetodo->bind_param('s', $modoReporte);
$porMetodo->execute();
$porMetodo = $porMetodo->get_result()->fetch_all(MYSQLI_ASSOC);

$porEstado = $conn->prepare("SELECT estado, COUNT(*) AS n FROM pagos WHERE modo = ? GROUP BY estado");
$porEstado->bind_param('s', $modoReporte);
$porEstado->execute();
$porEstado = $porEstado->get_result()->fetch_all(MYSQLI_ASSOC);

$porCurso = $conn->prepare(
    "SELECT c.titulo, COUNT(p.id) AS ventas, COALESCE(SUM(p.monto), 0) AS total
     FROM cursos c LEFT JOIN pagos p ON p.curso_id = c.id AND p.estado = 'confirmado' AND p.modo = ?
     GROUP BY c.id ORDER BY total DESC"
);
$porCurso->bind_param('s', $modoReporte);
$porCurso->execute();
$porCurso = $porCurso->get_result()->fetch_all(MYSQLI_ASSOC);

$porEvento = $conn->prepare(
    "SELECT e.titulo, COUNT(p.id) AS ventas, COALESCE(SUM(p.monto), 0) AS total
     FROM eventos e LEFT JOIN pagos p ON p.evento_id = e.id AND p.estado = 'confirmado' AND p.modo = ?
     GROUP BY e.id HAVING ventas > 0 ORDER BY total DESC"
);
$porEvento->bind_param('s', $modoReporte);
$porEvento->execute();
$porEvento = $porEvento->get_result()->fetch_all(MYSQLI_ASSOC);

$porProducto = $conn->prepare(
    "SELECT pr.nombre, COUNT(p.id) AS ventas, COALESCE(SUM(p.monto), 0) AS total
     FROM productos pr LEFT JOIN pagos p ON p.producto_id = pr.id AND p.estado = 'confirmado' AND p.modo = ?
     GROUP BY pr.id HAVING ventas > 0 ORDER BY total DESC"
);
$porProducto->bind_param('s', $modoReporte);
$porProducto->execute();
$porProducto = $porProducto->get_result()->fetch_all(MYSQLI_ASSOC);

$certificados = (int) $conn->query('SELECT COUNT(*) t FROM certificados')->fetch_assoc()['t'];
$temasForo = (int) $conn->query('SELECT COUNT(*) t FROM foro_temas')->fetch_assoc()['t'];
$respuestasForo = (int) $conn->query('SELECT COUNT(*) t FROM foro_respuestas')->fetch_assoc()['t'];
$activos = (int) $conn->query('SELECT COUNT(*) t FROM usuarios_perfil WHERE activo = 1')->fetch_assoc()['t'];
$inactivos = (int) $conn->query('SELECT COUNT(*) t FROM usuarios_perfil WHERE activo = 0')->fetch_assoc()['t'];

$pageTitle = 'Reportes';
include __DIR__ . '/_header.php';
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
  <h1 class="h4 mb-0">Reportes</h1>
  <div class="btn-group btn-group-sm" role="group">
    <a href="?modo=live" class="btn <?= $modoReporte === 'live' ? 'btn-primary' : 'btn-outline-primary' ?>">Live</a>
    <a href="?modo=prueba" class="btn <?= $modoReporte === 'prueba' ? 'btn-primary' : 'btn-outline-primary' ?>">🧪 Prueba</a>
  </div>
</div>
<?php if ($modoReporte === 'prueba'): ?><div class="alert alert-warning py-2">Viendo solo pagos de prueba de Stripe — esto no es dinero real.</div><?php endif; ?>

<div class="card p-3 mb-4">
  <h5 class="mb-3">¿De dónde vienen los pagos confirmados?</h5>
  <form method="get" class="row g-2 align-items-end mb-3">
    <input type="hidden" name="modo" value="<?= htmlspecialchars($modoReporte) ?>">
    <div class="col-auto">
      <label class="form-label small mb-0">Desde</label>
      <input type="date" name="desde" value="<?= htmlspecialchars($desde) ?>" class="form-control form-control-sm">
    </div>
    <div class="col-auto">
      <label class="form-label small mb-0">Hasta</label>
      <input type="date" name="hasta" value="<?= htmlspecialchars($hasta) ?>" class="form-control form-control-sm">
    </div>
    <div class="col-auto">
      <label class="form-label small mb-0">Origen</label>
      <select name="origen" class="form-select form-select-sm">
        <?php foreach ($origenes as $valor => $etiqueta): ?>
          <option value="<?= htmlspecialchars($valor) ?>" <?= $origenFiltro === $valor ? 'selected' : '' ?>><?= htmlspecialchars($etiqueta) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-auto">
      <button class="btn btn-sm btn-primary">Filtrar</button>
      <a href="?modo=<?= htmlspecialchars($modoReporte) ?>" class="btn btn-sm btn-outline-secondary">Limpiar</a>
    </div>
  </form>
  <div class="table-responsive">
    <table class="table table-sm mb-0">
      <thead><tr><th>Origen</th><th>Pagos</th><th>Total</th><th>% del total</th></tr></thead>
      <tbody>
        <?php if (!$porOrigen): ?>
          <tr><td colspan="4" class="text-muted">Sin pagos confirmados en este rango.</td></tr>
        <?php endif; ?>
        <?php foreach ($porOrigen as $o): ?>
          <tr>
            <td><?= htmlspecialchars($origenes[$o['origen']] ?? $o['origen']) ?></td>
            <td><?= (int) $o['n'] ?></td>
            <td>$<?= number_format((float) $o['total'], 2) ?></td>
            <td><?= $totalDesglose > 0 ? number_format(($o['total'] / $totalDesglose) * 100, 1) : '0' ?>%</td>
          </tr>
        <?php endforeach; ?>
      </tbody>
      <?php if ($porOrigen): ?>
        <tfoot><tr class="fw-bold"><td>Total</td><td><?= array_sum(array_column($porOrigen, 'n')) ?></td><td>$<?= number_format($totalDesglose, 2) ?></td><td>100%</td></tr></tfoot>
      <?php endif; ?>
    </table>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-md-3"><div class="card p-3"><div class="text-muted small">Certificados emitidos</div><div class="h4"><?= $certificados ?></div></div></div>
  <div class="col-md-3"><div class="card p-3"><div class="text-muted small">Temas del foro</div><div class="h4"><?= $temasForo ?></div></div></div>
  <div class="col-md-3"><div class="card p-3"><div class="text-muted small">Respuestas del foro</div><div class="h4"><?= $respuestasForo ?></div></div></div>
  <div class="col-md-3"><div class="card p-3"><div class="text-muted small">Usuarios activos</div><div class="h4"><?= $activos ?></div></div></div>
  <div class="col-md-3"><div class="card p-3"><div class="text-muted small">Usuarios inactivos</div><div class="h4"><?= $inactivos ?></div></div></div>
</div>

<div class="row g-3">
  <div class="col-md-6">
    <div class="card p-3">
      <h5>Ingresos por mes</h5>
      <div class="table-responsive">
      <table class="table table-sm">
        <?php foreach ($porMes as $m): ?>
          <tr><td><?= htmlspecialchars($m['mes']) ?></td><td>$<?= number_format((float) $m['total'], 2) ?></td></tr>
        <?php endforeach; ?>
      </table>
      </div>
    </div>
  </div>
  <div class="col-md-6">
    <div class="card p-3">
      <h5>Por método de pago</h5>
      <div class="table-responsive">
      <table class="table table-sm">
        <?php foreach ($porMetodo as $m): ?>
          <tr><td><?= htmlspecialchars($m['metodo_pago']) ?></td><td><?= (int) $m['n'] ?> pagos</td><td>$<?= number_format((float) $m['total'], 2) ?></td></tr>
        <?php endforeach; ?>
      </table>
      </div>
    </div>
  </div>
  <div class="col-md-6">
    <div class="card p-3">
      <h5>Pagos por estado</h5>
      <div class="table-responsive">
      <table class="table table-sm">
        <?php foreach ($porEstado as $e): ?>
          <tr><td><?= htmlspecialchars($e['estado']) ?></td><td><?= (int) $e['n'] ?></td></tr>
        <?php endforeach; ?>
      </table>
      </div>
    </div>
  </div>
  <div class="col-md-6">
    <div class="card p-3">
      <h5>Ventas por curso</h5>
      <div class="table-responsive">
      <table class="table table-sm">
        <?php foreach ($porCurso as $c): ?>
          <tr><td><?= htmlspecialchars($c['titulo']) ?></td><td><?= (int) $c['ventas'] ?></td><td>$<?= number_format((float) $c['total'], 2) ?></td></tr>
        <?php endforeach; ?>
      </table>
      </div>
    </div>
  </div>
  <div class="col-md-6">
    <div class="card p-3">
      <h5>Ventas por evento</h5>
      <div class="table-responsive">
      <table class="table table-sm">
        <?php if (!$porEvento): ?><tr><td class="text-muted">Sin ventas de eventos.</td></tr><?php endif; ?>
        <?php foreach ($porEvento as $e): ?>
          <tr><td><?= htmlspecialchars($e['titulo']) ?></td><td><?= (int) $e['ventas'] ?></td><td>$<?= number_format((float) $e['total'], 2) ?></td></tr>
        <?php endforeach; ?>
      </table>
      </div>
    </div>
  </div>
  <div class="col-md-6">
    <div class="card p-3">
      <h5>Ventas por producto</h5>
      <div class="table-responsive">
      <table class="table table-sm">
        <?php if (!$porProducto): ?><tr><td class="text-muted">Sin ventas de productos.</td></tr><?php endif; ?>
        <?php foreach ($porProducto as $p): ?>
          <tr><td><?= htmlspecialchars($p['nombre']) ?></td><td><?= (int) $p['ventas'] ?></td><td>$<?= number_format((float) $p['total'], 2) ?></td></tr>
        <?php endforeach; ?>
      </table>
      </div>
    </div>
  </div>
</div>
<?php include __DIR__ . '/_footer.php'; ?>
