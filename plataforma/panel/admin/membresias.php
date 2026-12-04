<?php
require_once __DIR__ . '/../../backend/auth.php';
require_once __DIR__ . '/../../backend/mailer.php';
require_once __DIR__ . '/_filtro_tipo_usuario.php';
require_role('admin');
requerir_csrf_form();

$miId = (int) $_SESSION['usuario_perfil_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $esAjax = es_peticion_ajax();
    $id = (int) ($_POST['id'] ?? 0);
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'eliminar_membresia') {
        $stmt = $conn->prepare('DELETE FROM membresias WHERE id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $stmt->close();
        if ($esAjax) {
            echo json_encode(['success' => true, 'eliminado' => true, 'mensaje' => 'Membresía eliminada.']);
            exit;
        }
    } elseif ($accion === 'toggle_activo') {
        $stmt = $conn->prepare('UPDATE membresias SET activo = 1 - activo WHERE id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $stmt->close();
        if ($esAjax) {
            $stmt = $conn->prepare('SELECT activo FROM membresias WHERE id = ?');
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $activo = (int) ($stmt->get_result()->fetch_assoc()['activo'] ?? 0);
            $stmt->close();
            echo json_encode([
                'success' => true,
                'mensaje' => $activo ? 'Membresía activada.' : 'Membresía oculta.',
                'boton_texto' => $activo ? 'Ocultar' : 'Mostrar',
                'boton_accion' => 'toggle_activo',
                'estado_html' => $activo ? 'Activa' : 'Oculta',
            ]);
            exit;
        }
    } elseif ($accion === 'sincronizar_stripe') {
        // Trae de Stripe el estado y la fecha de fin reales de todas las
        // membresías de Stripe activas (ver backend/pagos/stripe_suscripcion_sync.php).
        require_once __DIR__ . '/../../backend/pagos/stripe_suscripcion_sync.php';
        $r = membresia_stripe_sincronizar_todas($conn);
        $_SESSION['flash_membresias'] = "Sincronizado con Stripe: {$r['revisadas']} revisadas, {$r['activas']} con acceso, {$r['sin_acceso']} sin acceso" . ($r['error'] ? ", {$r['error']} sin respuesta de Stripe" : '') . '.';
        header('Location: membresias.php' . (($_POST['volver_query'] ?? '') !== '' ? '?' . preg_replace('/[^\w=&%.+-]/', '', (string) $_POST['volver_query']) : ''));
        exit;
    } elseif ($accion === 'revisar_ahora') {
        require_once __DIR__ . '/../../backend/revision_membresias.php';
        $r = revision_membresias_ejecutar($conn, 'admin');
        $_SESSION['flash_membresias'] = $r['estado'] === 'ok' ? 'Revisión completa: todo en orden.' : 'Revisión completa: ' . count($r['alertas']) . ' alerta(s), ver abajo.';
        header('Location: membresias.php#revision');
        exit;
    } elseif ($accion === 'cancelar_pendiente') {
        $stmt = $conn->prepare("DELETE FROM membresia_suscripciones WHERE id = ? AND estado = 'pendiente'");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $stmt->close();
        if ($esAjax) {
            echo json_encode(['success' => true, 'eliminado' => true, 'mensaje' => 'Solicitud descartada.']);
            exit;
        }
    }

    header('Location: membresias.php');
    exit;
}

$membresias = $conn->query('SELECT * FROM membresias ORDER BY orden ASC, nombre ASC')->fetch_all(MYSQLI_ASSOC);

// Caducidad (2026-12-03): las manuales/transferencia cuya fecha ya pasó se
// muestran como «vencida» (antes seguían diciendo «activa» aunque ya no daban
// acceso). Barato: un UPDATE indexado; también lo hace la revisión semanal.
require_once __DIR__ . '/../../backend/revision_membresias.php';
membresias_marcar_vencidas($conn);
$revision = revision_membresias_ultima($conn);
require_once __DIR__ . '/../../backend/membresia_pagos.php';
$conteosPagos = membresia_pagos_conteos($conn);

// Por defecto, cuentas reales (2026-12-03). Búsqueda y filtros por GET; se
// aplican a «Pendientes» y a «Suscripciones», sin recargar (assets/pf_tablas_admin.js
// reemplaza las zonas [data-filtro-region]).
$tipoUsuario = pf_tipo_usuario_actual();
$filtroTipoUsuario = pf_filtro_tipo_usuario_sql($tipoUsuario, 'u', 's.modo');
$whereFiltroTipo = $filtroTipoUsuario ? " AND {$filtroTipoUsuario}" : '';

$fBusqueda = trim((string) ($_GET['q'] ?? ''));
$fMembresia = (int) ($_GET['membresia'] ?? 0);
$fEstado = (string) ($_GET['estado'] ?? '');
$fMetodo = (string) ($_GET['metodo'] ?? '');
$estadosFiltro = ['activa' => 'Activa', 'gracia' => 'En gracia', 'cancelada' => 'Cancelada', 'vencida' => 'Vencida'];
$metodosFiltro = ['stripe' => 'Stripe', 'transferencia' => 'Transferencia', 'manual' => 'Manual', 'oxxo_recurrente' => 'OXXO'];
if (!isset($estadosFiltro[$fEstado])) $fEstado = '';
if (!isset($metodosFiltro[$fMetodo])) $fMetodo = '';

$condExtra = '';
$tiposBind = '';
$valoresBind = [];
if ($fBusqueda !== '') {
    $condExtra .= ' AND (u.username_cache LIKE ? OR u.email_cache LIKE ?)';
    $like = '%' . $fBusqueda . '%';
    $tiposBind .= 'ss';
    array_push($valoresBind, $like, $like);
}
if ($fMembresia > 0) {
    $condExtra .= ' AND s.membresia_id = ?';
    $tiposBind .= 'i';
    $valoresBind[] = $fMembresia;
}
if ($fMetodo !== '') {
    $condExtra .= ' AND s.metodo = ?';
    $tiposBind .= 's';
    $valoresBind[] = $fMetodo;
}

$consultaSuscripciones = function (string $where, string $orden, string $tipos, array $valores) use ($conn): array {
    $s = $conn->prepare(
        "SELECT s.*, u.username_cache, u.email_cache, m.nombre AS membresia_nombre, admin.username_cache AS otorgada_por_nombre
         FROM membresia_suscripciones s
         JOIN usuarios_perfil u ON u.id = s.usuario_id
         JOIN membresias m ON m.id = s.membresia_id
         LEFT JOIN usuarios_perfil admin ON admin.id = s.activada_por
         WHERE {$where} ORDER BY {$orden}"
    );
    if ($tipos !== '') $s->bind_param($tipos, ...$valores);
    $s->execute();
    $filas = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return $filas;
};

$pendientes = $consultaSuscripciones("s.estado = 'pendiente'{$whereFiltroTipo}{$condExtra}", 's.created_at ASC', $tiposBind, $valoresBind);

$whereSus = "s.estado <> 'pendiente'{$whereFiltroTipo}{$condExtra}";
$tiposSus = $tiposBind;
$valoresSus = $valoresBind;
if ($fEstado !== '') {
    $whereSus .= ' AND s.estado = ?';
    $tiposSus .= 's';
    $valoresSus[] = $fEstado;
}
$limiteSuscripciones = 500;
$suscripciones = $consultaSuscripciones($whereSus, "(s.estado = 'activa') DESC, s.created_at DESC LIMIT {$limiteSuscripciones}", $tiposSus, $valoresSus);

$hayFiltros = $fBusqueda !== '' || $fMembresia > 0 || $fEstado !== '' || $fMetodo !== '';
$qsFiltros = http_build_query(array_filter(['q' => $fBusqueda, 'membresia' => $fMembresia ?: '', 'estado' => $fEstado, 'metodo' => $fMetodo], fn($v) => $v !== ''));
$volverQueryActual = http_build_query(array_filter(['tipo' => $tipoUsuario, 'q' => $fBusqueda, 'membresia' => $fMembresia ?: '', 'estado' => $fEstado, 'metodo' => $fMetodo], fn($v) => $v !== ''));

$usuarios = $conn->query('SELECT id, username_cache, email_cache FROM usuarios_perfil ORDER BY username_cache ASC')->fetch_all(MYSQLI_ASSOC);
$listaMembresiasModal = $membresias;
$listaUsuariosModal = $usuarios;

$estadoBadge = ['activa' => 'bg-success', 'gracia' => 'bg-warning text-dark', 'cancelada' => 'bg-secondary', 'vencida' => 'bg-danger', 'pendiente' => 'bg-warning'];
$metodoLabel = ['stripe' => 'Stripe', 'transferencia' => 'Transferencia', 'manual' => 'Manual'];
$pageTitle = 'Membresías';
include __DIR__ . '/_header.php';
?>
<div class="d-flex justify-content-between mb-3">
  <h1 class="h4">Membresías</h1>
  <a href="membresia_form.php" class="btn btn-success btn-sm">+ Nueva membresía</a>
</div>
<div class="table-responsive">
<table class="table table-bordered bg-white mb-5">
  <thead><tr><th>Nombre</th><th>Precio</th><th>Intervalo</th><th>Stripe Price ID</th><th>Creada</th><th>Estado</th><th>Acciones</th></tr></thead>
  <tbody>
    <?php foreach ($membresias as $m): ?>
      <tr>
        <td><?= htmlspecialchars($m['nombre']) ?></td>
        <td>$<?= number_format((float) $m['precio'], 2) ?> MXN</td>
        <td><?= $m['intervalo'] === 'anual' ? 'Anual' : 'Mensual' ?></td>
        <td><?= $m['stripe_price_id'] ? '<code>' . htmlspecialchars($m['stripe_price_id']) . '</code>' : '<span class="text-danger">sin configurar</span>' ?></td>
        <td><?= htmlspecialchars(date('d/m/Y', strtotime($m['created_at']))) ?></td>
        <td data-ajax-estado><?= (int) $m['activo'] === 1 ? 'Activa' : 'Oculta' ?></td>
        <td class="d-flex gap-2">
          <a href="membresia_form.php?id=<?= (int) $m['id'] ?>" class="btn btn-sm btn-outline-primary">Editar</a>
          <form method="post" data-ajax="toggle" class="d-flex align-items-center"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $m['id'] ?>"><input type="hidden" name="accion" value="toggle_activo"><div class="form-check form-switch mb-0"><input type="checkbox" class="form-check-input" role="switch" <?= (int) $m['activo'] === 1 ? 'checked' : '' ?> aria-label="<?= (int) $m['activo'] === 1 ? 'Ocultar' : 'Mostrar' ?>"></div></form>
          <form method="post" data-ajax="eliminar" data-confirm="¿Eliminar membresía?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $m['id'] ?>"><input type="hidden" name="accion" value="eliminar_membresia"><button class="btn btn-sm btn-outline-danger">Eliminar</button></form>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$membresias): ?><tr><td colspan="7" class="text-muted">No hay membresías creadas.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>

<div class="card p-3 mb-4" id="revision">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
      <h2 class="h6 mb-1"><i class="bi bi-shield-check"></i> Revisión semanal de membresías y Stripe</h2>
      <div class="small text-muted">
        <?php if ($revision && $revision['ultima_ejecucion']): ?>
          Última: <?= htmlspecialchars(date('d/m/Y H:i', strtotime($revision['ultima_ejecucion']))) ?> ·
          <?= $revision['estado'] === 'ok' ? '<span class="text-success fw-semibold">todo en orden</span>' : '<span class="text-danger fw-semibold">' . count($revision['resumen']['alertas'] ?? []) . ' alerta(s)</span>' ?>
          · se repite sola cada 7 días.
        <?php else: ?>
          Todavía no se ha ejecutado; corre sola al usar el panel.
        <?php endif; ?>
      </div>
    </div>
    <form method="post" class="m-0"><?= csrf_field() ?><input type="hidden" name="accion" value="revisar_ahora"><button class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-clockwise"></i> Revisar ahora</button></form>
  </div>
  <?php if ($revision && ($revision['resumen']['alertas'] ?? [])): ?>
    <ul class="small text-danger mb-0 mt-2"><?php foreach ($revision['resumen']['alertas'] as $a): ?><li><?= htmlspecialchars($a) ?></li><?php endforeach; ?></ul>
  <?php endif; ?>
  <?php if ($revision && ($revision['resumen']['info'] ?? [])): ?>
    <details class="small mt-2"><summary class="text-muted">Detalle</summary><ul class="mb-0 mt-1"><?php foreach ($revision['resumen']['info'] as $a): ?><li><?= htmlspecialchars($a) ?></li><?php endforeach; ?></ul></details>
  <?php endif; ?>
</div>

<?php if (!empty($_SESSION['flash_membresias'])): ?>
  <div class="alert alert-success py-2 small"><?= htmlspecialchars($_SESSION['flash_membresias']) ?></div>
  <?php unset($_SESSION['flash_membresias']); ?>
<?php endif; ?>
<div class="mb-5">
  <h2 class="h5 mb-2"> Membresías de usuarios</h2>
  <p class="text-muted small">Para pagos en efectivo, cortesías, o cualquier alta que no pase por Stripe.</p>
  <?php if ($membresias): ?>
    <button type="button" class="btn btn-success btn-sm mb-3" onclick="abrirMembresiaModal({ titulo: 'Otorgar membresía', pagoSugerido: true, volver: 'membresias.php', volverQuery: location.search.slice(1) })">+ Otorgar membresía</button>
  <?php endif; ?>
  <form method="post" class="d-inline">
    <?= csrf_field() ?>
    <input type="hidden" name="accion" value="sincronizar_stripe">
    <input type="hidden" name="volver_query" value="<?= htmlspecialchars($volverQueryActual) ?>">
    <button class="btn btn-outline-primary btn-sm mb-3" title="Trae de Stripe el estado y la fecha de renovación reales de cada membresía con tarjeta"><i class="bi bi-arrow-repeat"></i> Sincronizar con Stripe</button>
  </form>
  <div data-filtro-region><?= pf_filtro_tipo_usuario_botones($tipoUsuario, 'membresias.php', $qsFiltros) ?></div>
  <form method="get" class="row g-2 align-items-end" id="filtrosMembresias">
    <input type="hidden" name="tipo" value="<?= htmlspecialchars($tipoUsuario) ?>">
    <div class="col-12 col-md-4">
      <label class="form-label small mb-1" for="fmQ">Buscar</label>
      <input type="search" class="form-control form-control-sm" id="fmQ" name="q" value="<?= htmlspecialchars($fBusqueda) ?>" placeholder="Nombre o correo">
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label small mb-1" for="fmMembresia">Membresía</label>
      <select class="form-select form-select-sm" id="fmMembresia" name="membresia">
        <option value="">Todas</option>
        <?php foreach ($membresias as $m): ?><option value="<?= (int) $m['id'] ?>" <?= $fMembresia === (int) $m['id'] ? 'selected' : '' ?>><?= htmlspecialchars($m['nombre']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label small mb-1" for="fmEstado">Estado</label>
      <select class="form-select form-select-sm" id="fmEstado" name="estado">
        <option value="">Todos</option>
        <?php foreach ($estadosFiltro as $v => $t): ?><option value="<?= $v ?>" <?= $fEstado === $v ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label small mb-1" for="fmMetodo">Método</label>
      <select class="form-select form-select-sm" id="fmMetodo" name="metodo">
        <option value="">Todos</option>
        <?php foreach ($metodosFiltro as $v => $t): ?><option value="<?= $v ?>" <?= $fMetodo === $v ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-2 d-flex gap-2">
      <button class="btn btn-sm btn-primary flex-fill"><i class="bi bi-search"></i> Filtrar</button>
      <button type="button" class="btn btn-sm btn-outline-secondary" data-filtro-limpiar title="Limpiar filtros"><i class="bi bi-x-lg"></i></button>
    </div>
  </form>
</div>

<div data-filtro-region data-filtros-servidor>
<?php if ($pendientes): ?>
<h2 class="h5 mb-3">Pendientes de confirmar <span class="badge bg-secondary-subtle text-secondary-emphasis fw-normal"><?= count($pendientes) ?></span></h2>
<div class="table-responsive overflow-auto border rounded mb-5" style="max-height:60vh">
<table class="table table-bordered bg-white mb-0">
  <thead class="sticky-top table-light"><tr><th>Usuario</th><th>Membresía</th><th>Método</th><th>Comprobante</th><th>Solicitado</th><th>Confirmar</th></tr></thead>
  <tbody>
    <?php foreach ($pendientes as $p): ?>
      <tr>
        <td><?= htmlspecialchars((string) $p['username_cache']) ?><br><span class="text-muted small"><?= htmlspecialchars((string) $p['email_cache']) ?></span></td>
        <td><?= htmlspecialchars($p['membresia_nombre']) ?></td>
        <td><?= $metodoLabel[$p['metodo']] ?? htmlspecialchars($p['metodo']) ?></td>
        <td>
          <?php if ($p['metodo'] === 'stripe'): ?>
            <span class="text-muted">—</span>
          <?php else: ?>
            <?= $p['comprobante_url'] ? '<a href="../../' . htmlspecialchars($p['comprobante_url']) . '" target="_blank" data-comprobante-zoom>Ver</a>' : '<span class="text-muted">— (revisa WhatsApp)</span>' ?>
          <?php endif; ?>
        </td>
        <td><?= htmlspecialchars(date('d/m/Y', strtotime($p['created_at']))) ?></td>
        <td class="d-flex gap-2 flex-wrap">
          <?php if ($p['metodo'] === 'oxxo_recurrente'): ?>
            <span class="text-muted small">🎫 Se activa sola cuando el usuario pague su voucher OXXO en tienda — no requiere confirmar aquí.</span>
          <?php elseif ($p['metodo'] !== 'stripe'): ?>
            <button type="button" class="btn btn-sm btn-success" onclick="abrirMembresiaModal({
              titulo: 'Confirmar transferencia',
              suscripcionId: <?= (int) $p['id'] ?>,
              usuarioId: <?= (int) $p['usuario_id'] ?>,
              usuarioLabel: <?= htmlspecialchars(json_encode($p['username_cache'] . ' — ' . $p['email_cache']), ENT_QUOTES) ?>,
              membresiaId: <?= (int) $p['membresia_id'] ?>,
              metodo: 'transferencia',
              comprobanteUsuario: <?= $p['comprobante_url'] ? 'true' : 'false' ?>,
              pagoSugerido: true,
              volver: 'membresias.php',
              volverQuery: <?= htmlspecialchars(json_encode($volverQueryActual), ENT_QUOTES) ?>
            })">Confirmar</button>
          <?php else: ?>
            <span class="text-muted small">Pendiente de que el usuario confirme el pago con tarjeta</span>
          <?php endif; ?>
          <form method="post" class="d-inline" data-ajax="eliminar" data-confirm="¿Descartar esta solicitud?">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
            <input type="hidden" name="accion" value="cancelar_pendiente">
            <button class="btn btn-sm btn-outline-danger">Descartar</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>

<h2 class="h5 mb-3">Suscripciones <span class="badge bg-secondary-subtle text-secondary-emphasis fw-normal"><?= count($suscripciones) ?><?= count($suscripciones) >= $limiteSuscripciones ? '+' : '' ?></span></h2>
<?php if (count($suscripciones) >= $limiteSuscripciones): ?><p class="small text-muted">Se muestran las primeras <?= $limiteSuscripciones ?>; usa la búsqueda o los filtros para acotar.</p><?php endif; ?>
<div class="table-responsive overflow-auto border rounded" style="max-height:75vh">
<table class="table table-bordered bg-white mb-0">
  <thead class="sticky-top table-light"><tr><th>Usuario</th><th>Membresía</th><th>Método</th><th>Estado</th><th>Vence/renueva</th><th>Desde</th><th>Otorgada por</th><th>Acciones</th></tr></thead>
  <tbody>
    <?php foreach ($suscripciones as $s): ?>
      <tr>
        <td><?= htmlspecialchars((string) $s['username_cache']) ?><br><span class="text-muted small"><?= htmlspecialchars((string) $s['email_cache']) ?></span></td>
        <td><?= htmlspecialchars($s['membresia_nombre']) ?></td>
        <td><?= $metodoLabel[$s['metodo']] ?? htmlspecialchars($s['metodo']) ?></td>
        <?php $activaVencida = in_array($s['estado'], ['activa', 'gracia'], true) && $s['periodo_actual_fin'] && strtotime($s['periodo_actual_fin']) < time() - ($s['estado'] === 'gracia' ? 2 * 86400 : 0); ?>
        <td>
          <?php if ($activaVencida): ?>
            <span class="badge bg-danger" title="La fecha de fin ya pasó: hoy NO da acceso. Si es de Stripe, pulsa «Sincronizar con Stripe».">sin acceso: venció</span>
          <?php else: ?>
            <span class="badge <?= $estadoBadge[$s['estado']] ?? 'bg-secondary' ?>"><?= htmlspecialchars($s['estado']) ?></span>
          <?php endif; ?>
        </td>
        <td>
          <?= $s['periodo_actual_fin'] ? htmlspecialchars(date('d/m/Y', strtotime($s['periodo_actual_fin']))) : 'No caduca' ?>
          <?php if ((int) $s['renovacion_automatica'] === 1): ?><span class="badge bg-info text-dark ms-1" title="Se renueva automáticamente">🔁</span><?php endif; ?>
        </td>
        <td><?= htmlspecialchars(date('d/m/Y', strtotime($s['fecha_inicio'] ?? $s['created_at']))) ?></td>
        <td><?= $s['otorgada_por_nombre'] ? htmlspecialchars($s['otorgada_por_nombre']) : '<span class="text-muted">—</span>' ?></td>
        <td>
          <?php if ($s['metodo'] !== 'stripe'): ?>
            <button type="button" class="btn btn-sm btn-outline-primary" onclick="abrirMembresiaModal({
              titulo: 'Editar suscripción',
              suscripcionId: <?= (int) $s['id'] ?>,
              usuarioId: <?= (int) $s['usuario_id'] ?>,
              usuarioLabel: <?= htmlspecialchars(json_encode($s['username_cache'] . ' — ' . $s['email_cache']), ENT_QUOTES) ?>,
              membresiaId: <?= (int) $s['membresia_id'] ?>,
              metodo: <?= htmlspecialchars(json_encode($s['metodo']), ENT_QUOTES) ?>,
              fechaInicio: <?= htmlspecialchars(json_encode($s['fecha_inicio'] ?? date('Y-m-d', strtotime($s['created_at']))), ENT_QUOTES) ?>,
              caduca: <?= $s['periodo_actual_fin'] ? 'true' : 'false' ?>,
              renovacionAutomatica: <?= (int) $s['renovacion_automatica'] === 1 ? 'true' : 'false' ?>,
              notificar: false,
              volver: 'membresias.php',
              volverQuery: <?= htmlspecialchars(json_encode($volverQueryActual), ENT_QUOTES) ?>
            })">Editar</button>
            <?php
            // «Registrar pago»: renueva por un periodo más a partir de donde
            // termina el actual (o desde hoy si ya venció hace tiempo / no caduca),
            // con monto y comprobante del nuevo pago.
            $finActual = $s['periodo_actual_fin'] ? strtotime($s['periodo_actual_fin']) : null;
            $inicioSiguiente = $finActual && $finActual > strtotime('-15 days') ? date('Y-m-d', $finActual) : date('Y-m-d');
            ?>
            <button type="button" class="btn btn-sm btn-outline-success" title="Registra el pago del siguiente mes o periodo, con su comprobante" onclick="abrirMembresiaModal({
              titulo: <?= htmlspecialchars(json_encode('Registrar pago — ' . $s['username_cache']), ENT_QUOTES) ?>,
              pagoSugerido: true,
              suscripcionId: <?= (int) $s['id'] ?>,
              usuarioId: <?= (int) $s['usuario_id'] ?>,
              usuarioLabel: <?= htmlspecialchars(json_encode($s['username_cache'] . ' — ' . $s['email_cache']), ENT_QUOTES) ?>,
              membresiaId: <?= (int) $s['membresia_id'] ?>,
              metodo: <?= htmlspecialchars(json_encode($s['metodo']), ENT_QUOTES) ?>,
              fechaInicio: <?= htmlspecialchars(json_encode($inicioSiguiente), ENT_QUOTES) ?>,
              caduca: true,
              notificar: true,
              volver: 'membresias.php',
              volverQuery: <?= htmlspecialchars(json_encode($volverQueryActual), ENT_QUOTES) ?>
            })"><i class="bi bi-cash-coin"></i> Registrar pago</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-pagos-ver="<?= (int) $s['id'] ?>" data-pagos-nombre="<?= htmlspecialchars((string) $s['username_cache'], ENT_QUOTES) ?>"><i class="bi bi-receipt"></i> Pagos (<?= $conteosPagos[(int) $s['id']] ?? 0 ?>)</button>
          <?php else: ?>
            <span class="text-muted small">Gestionada por Stripe</span>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$suscripciones): ?><tr><td colspan="8" class="text-muted"><?= $hayFiltros ? 'Ninguna suscripción coincide con la búsqueda o los filtros.' : 'Todavía no hay suscripciones.' ?></td></tr><?php endif; ?>
  </tbody>
</table>
</div>
</div>
<div class="modal fade" id="pagosModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header"><h5 class="modal-title" id="pagosModalTitulo">Pagos</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
      <div class="modal-body" id="pagosModalCuerpo"></div>
    </div>
  </div>
</div>
<script>
// Historial de pagos con comprobantes (panel/admin/membresia_pagos.php).
(function () {
  var cuerpo = document.getElementById('pagosModalCuerpo');
  var actual = 0;
  function cargar() {
    cuerpo.innerHTML = '<div class="text-muted small">Cargando…</div>';
    fetch('membresia_pagos.php?suscripcion_id=' + actual, { credentials: 'same-origin' })
      .then(function (r) { if (!r.ok) throw new Error(r.status); return r.text(); })
      .then(function (html) { cuerpo.innerHTML = html; })
      .catch(function () { cuerpo.innerHTML = '<div class="text-danger small">No se pudo cargar el historial. Intenta de nuevo.</div>'; });
  }
  document.addEventListener('click', function (e) {
    var ver = e.target.closest('[data-pagos-ver]');
    if (ver) {
      actual = ver.dataset.pagosVer;
      document.getElementById('pagosModalTitulo').textContent = 'Pagos — ' + ver.dataset.pagosNombre;
      bootstrap.Modal.getOrCreateInstance(document.getElementById('pagosModal')).show();
      cargar();
      return;
    }
    var borrar = e.target.closest('[data-pago-eliminar]');
    if (borrar) {
      if (borrar.dataset.confirmar !== '1') {
        borrar.dataset.confirmar = '1';
        borrar.innerHTML = '¿Eliminar?';
        return;
      }
      var datos = new FormData();
      datos.append('id', borrar.dataset.pagoEliminar);
      datos.append('csrf_token', <?= json_encode(csrf_token()) ?>);
      fetch('membresia_pagos.php', { method: 'POST', body: datos, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (d) { if (window.$ && $.notify) $.notify(d.mensaje, d.success ? 'success' : 'error'); cargar(); })
        .catch(function () { if (window.$ && $.notify) $.notify('Error de conexión.', 'error'); });
    }
  });
})();
</script>
<?php include __DIR__ . '/_membresia_modal.php'; ?>
<?php include __DIR__ . '/_footer.php'; ?>
