<?php
// Admin → Comisiones → «Planes v1.1» (Arquitectura Red Arjuna v1.1, fase 1/P0).
// Motor (bandera), tope/IVA/retenciones, planes versionados, vista previa de
// qué paga cada contenido, ventas con instantánea + reembolso, y auditoría.
// Las acciones POST plan_*, v11_* y venta_reembolso las procesa
// backend/comisiones_planes.php (planes_admin_accion / planes_admin_reembolso).
$h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$pctTxt = static fn($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
$v11Accion = (string) ($_POST['accion'] ?? '');
$abrirPlanes = str_starts_with($v11Accion, 'plan_') || str_starts_with($v11Accion, 'v11_') || $v11Accion === 'venta_reembolso' || isset($_GET['planes']);
$v11Cfg = comisiones_config($conn);
$v11Motor = (int) $v11Cfg['motor_planes'] === 1;
$v11Planes = $conn->query("SELECT p.*, (SELECT COUNT(*) FROM comision_ventas v WHERE v.plan_id=p.id) usos, ua.username_cache autor, ub.username_cache aprobador FROM comision_planes p LEFT JOIN usuarios_perfil ua ON ua.id=p.autor_id LEFT JOIN usuarios_perfil ub ON ub.id=p.aprobado_por ORDER BY p.estado='archivado', p.clave, p.version DESC")->fetch_all(MYSQLI_ASSOC);
$v11Contenidos = planes_contenidos($conn);
$v11Nombres = [];
foreach ($v11Contenidos as $c) $v11Nombres[$c['tipo'] . ':' . $c['id']] = $c['nombre'];
$v11Items = [];
foreach ($conn->query('SELECT plan_id, tipo, item_id FROM comision_plan_items') as $i) $v11Items[(int) $i['plan_id']][] = $i['tipo'] . ':' . $i['item_id'];
$v11EstadoBadge = ['borrador' => 'bg-secondary', 'programado' => 'bg-info text-dark', 'vigente' => 'bg-success', 'finalizado' => 'bg-dark', 'archivado' => 'bg-light text-muted border'];
$v11Fuente = ['plan_producto' => 'Plan del producto', 'especifica' => '% específico', 'plan_categoria' => 'Plan de la categoría', 'general' => 'General'];
$v11Tipos = ['curso' => 'Curso', 'evento' => 'Evento', 'producto' => 'Producto', 'membresia' => 'Membresía'];
// Vista previa: contenidos de pago publicados, con lo que pagarían con el motor v1.1.
$v11Vista = [];
foreach ($conn->query("SELECT 'curso' tipo,id,titulo nombre FROM cursos WHERE activo=1 AND gratuito=0 AND precio>0 UNION ALL SELECT 'evento',id,titulo FROM eventos WHERE activo=1 AND gratuito=0 AND precio>0 UNION ALL SELECT 'producto',id,nombre FROM productos WHERE activo=1 AND precio>0 UNION ALL SELECT 'membresia',id,nombre FROM membresias WHERE activo=1 AND precio>0 ORDER BY tipo,nombre") as $c) {
    $c['res'] = planes_resolver($conn, $c['tipo'], (int) $c['id'], $v11Cfg);
    $c['categoria'] = comisiones_categoria($conn, $c['tipo'], (int) $c['id']);
    $v11Vista[] = $c;
}
$v11Ventas = $conn->query("SELECT v.*, u.username_cache comprador, COALESCE(cu.titulo,ev.titulo,pr.nombre,m.nombre,'Contenido') item FROM comision_ventas v LEFT JOIN usuarios_perfil u ON u.id=v.comprador_id LEFT JOIN cursos cu ON v.tipo='curso' AND cu.id=v.item_id LEFT JOIN eventos ev ON v.tipo='evento' AND ev.id=v.item_id LEFT JOIN productos pr ON v.tipo='producto' AND pr.id=v.item_id LEFT JOIN membresias m ON v.tipo='membresia' AND m.id=v.item_id ORDER BY v.id DESC LIMIT 50")->fetch_all(MYSQLI_ASSOC);
$v11Auditoria = $conn->query("SELECT a.*, u.username_cache actor FROM comision_auditoria a LEFT JOIN usuarios_perfil u ON u.id=a.actor_id ORDER BY a.id DESC LIMIT 30")->fetch_all(MYSQLI_ASSOC);
$v11Fecha = static fn($f) => $f ? date('d/m/Y H:i', strtotime((string) $f)) : '—';
?>
<div class="accordion-item"><h2 class="accordion-header"><button class="accordion-button <?= $abrirPlanes ? '' : 'collapsed' ?>" data-bs-toggle="collapse" data-bs-target="#planes">Planes v1.1 <span class="badge <?= $v11Motor ? 'bg-success' : 'bg-secondary' ?> ms-2"><?= $v11Motor ? 'motor encendido' : 'motor apagado' ?></span></button></h2>
<div id="planes" class="accordion-collapse collapse <?= $abrirPlanes ? 'show' : '' ?>"><div class="accordion-body">

<div class="alert <?= $v11Motor ? 'alert-success' : 'alert-secondary' ?> small">
  <strong>Arquitectura Red Arjuna v1.1 · fase 1.</strong>
  <?php if ($v11Motor): ?>
    El motor está <strong>encendido</strong>: cada venta nueva busca su plan (producto → % específico → categoría → general), calcula sobre el monto <strong>sin IVA</strong>, respeta el tope, fija los niveles 2 y 3 al confirmarse el pago (con el rango de ese momento) y guarda una instantánea. Las ventas anteriores no cambian.
  <?php else: ?>
    El motor está <strong>apagado</strong>: las comisiones se calculan exactamente como antes (% general o específico sobre el monto cobrado, niveles al registrar la compra, retención única). Aquí puedes preparar y aprobar planes y ver en la vista previa qué pagaría cada contenido antes de encenderlo.
  <?php endif; ?>
  Presenciales y productos físicos solo pagan si tienen plan propio (no heredan la general).
</div>

<form method="post" class="border rounded-3 p-3 mb-4">
  <?= csrf_field() ?><input type="hidden" name="accion" value="v11_config">
  <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
    <div><label class="fw-semibold" for="v11Motor">Motor de planes v1.1</label><div class="small text-muted">Al encender o apagar, escribe quién lo autorizó: queda en la auditoría.</div></div>
    <div class="form-check form-switch fs-4 mb-0"><input class="form-check-input" type="checkbox" role="switch" id="v11Motor" name="motor_planes" <?= $v11Motor ? 'checked' : '' ?>></div>
  </div>
  <div class="row g-3">
    <div class="col-6 col-lg-2"><label class="form-label small fw-semibold" for="v11Tope">Tope ordinario</label><div class="input-group input-group-sm"><input type="number" step=".01" min="0" max="100" class="form-control" id="v11Tope" name="tope_ordinario_pct" value="<?= $pctTxt($v11Cfg['tope_ordinario_pct']) ?>"><span class="input-group-text">%</span></div></div>
    <div class="col-6 col-lg-2"><label class="form-label small fw-semibold" for="v11Iva">IVA incluido en el precio</label><div class="input-group input-group-sm"><input type="number" step=".01" min="0" max="100" class="form-control" id="v11Iva" name="iva_pct" value="<?= $pctTxt($v11Cfg['iva_pct']) ?>"><span class="input-group-text">%</span></div></div>
    <div class="col-6 col-lg-2"><label class="form-label small fw-semibold" for="v11Ro">Retención online y cursos</label><div class="input-group input-group-sm"><input type="number" min="0" class="form-control" id="v11Ro" name="retencion_online" value="<?= (int) $v11Cfg['retencion_online'] ?>"><span class="input-group-text">días</span></div></div>
    <div class="col-6 col-lg-2"><label class="form-label small fw-semibold" for="v11Rm">Retención membresías</label><div class="input-group input-group-sm"><input type="number" min="0" class="form-control" id="v11Rm" name="retencion_membresia" value="<?= (int) $v11Cfg['retencion_membresia'] ?>"><span class="input-group-text">días</span></div></div>
    <div class="col-6 col-lg-2"><label class="form-label small fw-semibold" for="v11Rp">Presencial: después del evento</label><div class="input-group input-group-sm"><input type="number" min="0" class="form-control" id="v11Rp" name="retencion_presencial_post" value="<?= (int) $v11Cfg['retencion_presencial_post'] ?>"><span class="input-group-text">días</span></div></div>
    <div class="col-6 col-lg-2"><label class="form-label small fw-semibold" for="v11Rf">Retención físicos</label><div class="input-group input-group-sm"><input type="number" min="0" class="form-control" id="v11Rf" name="retencion_fisico" value="<?= (int) $v11Cfg['retencion_fisico'] ?>"><span class="input-group-text">días</span></div></div>
    <div class="col-lg-9"><label class="form-label small fw-semibold" for="v11Motivo">Motivo / autorización</label><input class="form-control form-control-sm" id="v11Motivo" name="motivo" maxlength="500" placeholder="Obligatorio solo al encender o apagar el motor"></div>
    <div class="col-lg-3 d-flex align-items-end"><button class="btn btn-dark btn-sm w-100">Guardar</button></div>
  </div>
  <div class="form-text">Con el motor encendido, la retención general de «Configuración» ya no se usa en ventas nuevas: cada una se libera según su tipo (o los días de su plan). Los presenciales esperan además a que pasen los días indicados después del evento.</div>
</form>

<div class="d-flex justify-content-between align-items-center mb-2">
  <h3 class="h6 mb-0">Planes</h3>
  <button type="button" class="btn btn-sm btn-outline-dark" data-plan-abrir="<?= $h(json_encode(['id' => 0])) ?>"><i class="bi bi-plus-lg"></i> Nuevo plan</button>
</div>
<div class="table-responsive mb-4"><table class="table table-sm align-middle">
  <thead><tr><th>Plan</th><th>Aplica a</th><th class="text-center">N1 / N2 / N3</th><th class="text-center">Tope</th><th>Retención</th><th>Vigencia</th><th>Estado</th><th class="text-end">Acciones</th></tr></thead>
  <tbody>
  <?php foreach ($v11Planes as $p): $ef = planes_estado_efectivo($p); $items = $v11Items[(int) $p['id']] ?? []; ?>
    <tr class="<?= $ef === 'archivado' ? 'text-muted' : '' ?>">
      <td><strong><?= $h($p['nombre']) ?></strong><br><code class="small"><?= $h($p['clave']) ?> v<?= (int) $p['version'] ?></code><?php if ((int) $p['usos']): ?> <span class="badge bg-light text-dark border"><?= (int) $p['usos'] ?> venta(s)</span><?php endif; ?></td>
      <td class="small"><?php if ($p['alcance'] === 'categoria'): ?><?= $h(PLANES_CATEGORIAS[$p['categoria']] ?? $p['categoria']) ?><?php elseif ($items): ?><?= $h(implode(', ', array_map(fn($k) => $v11Nombres[$k] ?? $k, $items))) ?><?php else: ?><span class="text-danger">Sin contenidos elegidos</span><?php endif; ?></td>
      <td class="text-center text-nowrap"><?= $pctTxt($p['n1_pct']) ?> / <?= $pctTxt($p['n2_pct']) ?> / <?= $pctTxt($p['n3_pct']) ?>%</td>
      <td class="text-center"><?= $pctTxt($p['tope_pct']) ?>%<?php if ((float) $p['tope_pct'] > (float) $v11Cfg['tope_ordinario_pct']): ?><br><span class="badge bg-warning text-dark" title="<?= $h($p['excepcion_motivo']) ?>">excepción</span><?php endif; ?></td>
      <td class="small"><?= $p['dias_retencion'] !== null ? (int) $p['dias_retencion'] . ' días' : 'por tipo' ?></td>
      <td class="small text-nowrap"><?= $p['vigencia_desde'] ? $h($v11Fecha($p['vigencia_desde'])) : 'al aprobar' ?><br>→ <?= $p['vigencia_hasta'] ? $h($v11Fecha($p['vigencia_hasta'])) : 'sin fin' ?></td>
      <td><span class="badge <?= $v11EstadoBadge[$ef] ?? 'bg-secondary' ?>"><?= $h($ef) ?></span><?php if ($p['aprobador']): ?><div class="small text-muted">aprobó <?= $h($p['aprobador']) ?></div><?php endif; ?></td>
      <td class="text-end text-nowrap">
        <?php if ($p['estado'] === 'borrador'): ?>
          <button type="button" class="btn btn-sm btn-outline-secondary" data-plan-abrir="<?= $h(json_encode(['id' => (int) $p['id'], 'nombre' => $p['nombre'], 'clave' => $p['clave'], 'alcance' => $p['alcance'], 'categoria' => $p['categoria'], 'n1_pct' => $pctTxt($p['n1_pct']), 'n2_pct' => $pctTxt($p['n2_pct']), 'n3_pct' => $pctTxt($p['n3_pct']), 'tope_pct' => $pctTxt($p['tope_pct']), 'dias_retencion' => $p['dias_retencion'], 'descuento_max_pct' => $p['descuento_max_pct'] !== null ? $pctTxt($p['descuento_max_pct']) : '', 'vigencia_desde' => $p['vigencia_desde'] ? str_replace(' ', 'T', substr($p['vigencia_desde'], 0, 16)) : '', 'vigencia_hasta' => $p['vigencia_hasta'] ? str_replace(' ', 'T', substr($p['vigencia_hasta'], 0, 16)) : '', 'motivo' => $p['motivo'], 'excepcion_motivo' => $p['excepcion_motivo'], 'items' => $items, 'version' => (int) $p['version']])) ?>">Editar</button>
          <button type="button" class="btn btn-sm btn-success" data-plan-accion="plan_aprobar" data-plan-id="<?= (int) $p['id'] ?>" data-plan-pregunta="<?= $h('¿Aprobar «' . $p['nombre'] . '»? Escribe quién lo autorizó (dirección/finanzas) y por qué. Aplicará a ventas nuevas desde su fecha de inicio' . ($v11Motor ? '.' : ' en cuanto enciendas el motor.')) ?>">Aprobar</button>
          <?php if (!(int) $p['usos']): ?><button type="button" class="btn btn-sm btn-outline-danger" data-plan-accion="plan_eliminar" data-plan-id="<?= (int) $p['id'] ?>" data-plan-confirmar="<?= $h('¿Eliminar el borrador «' . $p['nombre'] . '»?') ?>" aria-label="Eliminar"><i class="bi bi-trash"></i></button><?php endif; ?>
        <?php else: ?>
          <?php if ($p['estado'] === 'aprobado'): ?><button type="button" class="btn btn-sm btn-outline-dark" data-plan-accion="plan_version" data-plan-id="<?= (int) $p['id'] ?>" data-plan-confirmar="<?= $h('Se crea la versión siguiente como borrador para que cambies tasas o vigencia. Las ventas ya hechas conservan las de esta versión. ¿Continuar?') ?>">Nueva versión</button><?php endif; ?>
          <?php if (in_array($ef, ['vigente', 'programado'], true)): ?><button type="button" class="btn btn-sm btn-outline-danger" data-plan-accion="plan_finalizar" data-plan-id="<?= (int) $p['id'] ?>" data-plan-pregunta="<?= $h('¿Finalizar «' . $p['nombre'] . '» ahora? Deja de aplicar a ventas nuevas. Escribe el motivo.') ?>">Finalizar</button><?php endif; ?>
          <?php if ($ef === 'finalizado'): ?><button type="button" class="btn btn-sm btn-outline-secondary" data-plan-accion="plan_archivar" data-plan-id="<?= (int) $p['id'] ?>" data-plan-confirmar="<?= $h('¿Archivar «' . $p['nombre'] . '»? Queda solo para consulta.') ?>">Archivar</button><?php endif; ?>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$v11Planes): ?><tr><td colspan="8" class="text-center text-muted">Sin planes.</td></tr><?php endif; ?>
  </tbody>
</table></div>
<form method="post" id="planAccionForm" hidden><?= csrf_field() ?><input type="hidden" name="accion"><input type="hidden" name="plan_id"><input type="hidden" name="motivo"></form>

<h3 class="h6">Vista previa: qué pagaría cada contenido con el motor v1.1</h3>
<p class="small text-muted">Ejemplo sobre el precio actual. Base = precio sin IVA (<?= $pctTxt($v11Cfg['iva_pct']) ?>%). Los niveles 2 y 3 se pagan solo si quien los cobra tiene el rango que los desbloquea; lo no pagado queda en Arjuna (no se redistribuye).</p>
<div class="table-responsive mb-4"><table class="table table-sm align-middle">
  <thead><tr><th>Contenido</th><th>Categoría</th><th>De dónde sale</th><th class="text-center">N1 / N2 / N3</th><th class="text-end">Ejemplo (precio → base)</th></tr></thead>
  <tbody>
  <?php foreach ($v11Vista as $c): $r = $c['res']; ?>
    <?php $precio = (float) ($conn->query(['curso' => 'SELECT precio FROM cursos', 'evento' => 'SELECT precio FROM eventos', 'producto' => 'SELECT precio FROM productos', 'membresia' => 'SELECT precio FROM membresias'][$c['tipo']] . ' WHERE id=' . (int) $c['id'])->fetch_row()[0] ?? 0); [$base] = planes_base_neta($precio, $v11Cfg); ?>
    <tr>
      <td><?= $h($c['nombre']) ?> <span class="small text-muted">· <?= $h($v11Tipos[$c['tipo']]) ?></span></td>
      <td class="small"><?= $h(PLANES_CATEGORIAS[$c['categoria']] ?? $c['categoria']) ?></td>
      <td class="small"><?php if ($r): ?><?= $h($v11Fuente[$r['fuente']] ?? $r['fuente']) ?><?= $r['plan'] ? ' · <code>' . $h($r['plan']['clave']) . ' v' . (int) $r['plan']['version'] . '</code>' : '' ?><?= $r['recortado'] ? ' <span class="badge bg-warning text-dark">recortado al tope</span>' : '' ?><?php else: ?><span class="text-muted">No paga comisión</span><?php endif; ?></td>
      <td class="text-center text-nowrap"><?= $r ? $pctTxt($r['n1']) . ' / ' . $pctTxt($r['n2']) . ' / ' . $pctTxt($r['n3']) . '%' : '—' ?></td>
      <td class="text-end small text-nowrap"><?php if ($r): ?>$<?= number_format($precio, 2) ?> → $<?= number_format($base, 2) ?><br>$<?= number_format($base * $r['n1'] / 100, 2) ?> / $<?= number_format($base * $r['n2'] / 100, 2) ?> / $<?= number_format($base * $r['n3'] / 100, 2) ?><?php else: ?>—<?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$v11Vista): ?><tr><td colspan="5" class="text-center text-muted">No hay contenidos de pago publicados.</td></tr><?php endif; ?>
  </tbody>
</table></div>

<h3 class="h6">Ventas con instantánea</h3>
<p class="small text-muted">Cada venta guarda el plan, la base, los beneficiarios con su rango y la retención con que se calculó; los cambios de plan no la tocan. «Reembolso» registra lo devuelto (acumulado): lo no cobrado se cancela y lo ya pagado se descuenta del saldo con un ajuste. Los reembolsos y contracargos hechos en Stripe llegan solos.</p>
<div class="table-responsive mb-4"><table class="table table-sm align-middle">
  <thead><tr><th>Venta</th><th>Plan</th><th class="text-end">Cobrado → base</th><th class="text-end">Presupuesto</th><th class="text-end">Devengado</th><th class="text-end">Margen</th><th>Reversión</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($v11Ventas as $v): $inst = json_decode((string) $v['instantanea'], true) ?: []; ?>
    <tr>
      <td class="small"><strong><?= $h($v['item']) ?></strong><br><?= $h($v['comprador']) ?> · <?= $h($v11Fecha($v['created_at'])) ?><?= $v['confirmada_at'] ? '' : ' · <span class="text-warning">sin confirmar</span>' ?></td>
      <td class="small"><code><?= $h($v['plan_clave']) ?><?= $v['plan_version'] ? ' v' . (int) $v['plan_version'] : '' ?></code><br><span class="badge <?= $v['motor'] === 'v11' ? 'bg-success' : 'bg-secondary' ?>"><?= $v['motor'] === 'v11' ? 'v1.1' : 'anterior' ?></span></td>
      <td class="text-end small text-nowrap">$<?= number_format((float) $v['monto_cobrado'], 2) ?><br>→ $<?= number_format((float) $v['base'], 2) ?></td>
      <td class="text-end small"><?= $v['presupuesto_max'] !== null ? '$' . number_format((float) $v['presupuesto_max'], 2) : '—' ?></td>
      <td class="text-end small">$<?= number_format((float) $v['comision_devengada'], 2) ?></td>
      <td class="text-end small"><?= $v['margen_no_devengado'] !== null ? '$' . number_format((float) $v['margen_no_devengado'], 2) : '—' ?></td>
      <td class="small"><?= (float) $v['fraccion_reembolsada'] > 0 ? 'Reembolsado ' . $pctTxt((float) $v['fraccion_reembolsada'] * 100) . '%' : '' ?><?= $v['contracargo'] !== 'ninguno' ? '<br>Contracargo ' . $h($v['contracargo']) : '' ?></td>
      <td class="text-end text-nowrap">
        <details class="d-inline-block text-start small"><summary class="btn btn-sm btn-outline-secondary">Detalle</summary>
          <div class="border rounded p-2 mt-1 bg-light" style="max-width:420px">
            <?php foreach ($inst['beneficiarios'] ?? [] as $b): ?><div>Nivel <?= (int) $b['nivel'] ?> · <?= $h(red_nombre_usuario($conn, (int) $b['usuario_id'])) ?> (<?= $h($b['rango'] ?? '—') ?>) · <?= $pctTxt($b['pct']) ?>% · $<?= number_format((float) $b['monto'], 2) ?></div><?php endforeach; ?>
            <?php if (empty($inst['beneficiarios'])): ?><div class="text-muted">Beneficiarios al confirmar el pago.</div><?php endif; ?>
            <div class="text-muted mt-1">IVA <?= $pctTxt($inst['importe']['iva_pct'] ?? 0) ?>% ($<?= number_format((float) $v['impuesto'], 2) ?>) · origen: <?= $h($inst['origen']['modalidad'] ?? '—') ?><?= !empty($inst['retencion']['disponible_at']) ? ' · se libera ' . $h($v11Fecha($inst['retencion']['disponible_at'])) : '' ?></div>
          </div>
        </details>
        <?php if ($v['confirmada_at'] || $v['motor'] === 'legado'): ?>
        <details class="d-inline-block text-start small"><summary class="btn btn-sm btn-outline-danger">Reembolso</summary>
          <form method="post" class="border rounded p-2 mt-1 bg-light" style="min-width:260px">
            <?= csrf_field() ?><input type="hidden" name="accion" value="venta_reembolso"><input type="hidden" name="venta_id" value="<?= (int) $v['id'] ?>">
            <label class="form-label small mb-1">Total devuelto al cliente (acumulado)</label>
            <div class="input-group input-group-sm mb-2"><span class="input-group-text">$</span><input type="number" step=".01" min=".01" max="<?= $h($v['monto_cobrado']) ?>" name="monto_reembolsado" class="form-control" required value="<?= $h($v['monto_cobrado']) ?>"></div>
            <input class="form-control form-control-sm mb-2" name="motivo" placeholder="Motivo" required maxlength="200">
            <button class="btn btn-sm btn-danger w-100" onclick="return confirm('¿Registrar el reembolso y ajustar las comisiones de esta venta?')">Registrar</button>
          </form>
        </details>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$v11Ventas): ?><tr><td colspan="8" class="text-center text-muted">Aún no hay ventas registradas con instantánea.</td></tr><?php endif; ?>
  </tbody>
</table></div>

<details><summary class="h6 d-inline">Auditoría (últimos 30 cambios)</summary>
<div class="table-responsive mt-2"><table class="table table-sm small align-middle">
  <thead><tr><th>Fecha</th><th>Quién</th><th>Acción</th><th>Motivo</th></tr></thead>
  <tbody>
  <?php foreach ($v11Auditoria as $a): ?>
    <tr><td class="text-nowrap"><?= $h($v11Fecha($a['created_at'])) ?></td><td><?= $h($a['actor'] ?: 'sistema') ?></td><td><?= $h($a['accion']) ?> · <?= $h($a['entidad']) ?> #<?= (int) $a['entidad_id'] ?></td><td><?= $h($a['motivo'] ?: '—') ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$v11Auditoria): ?><tr><td colspan="4" class="text-muted text-center">Sin cambios registrados.</td></tr><?php endif; ?>
  </tbody>
</table></div></details>

</div></div></div>

<div class="modal fade" id="planModal" tabindex="-1" aria-labelledby="planModalTitulo" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-scrollable"><form method="post" class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="planModalTitulo">Plan</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
  <div class="modal-body">
    <?= csrf_field() ?><input type="hidden" name="accion" value="plan_guardar"><input type="hidden" name="plan_id">
    <p class="small text-muted">Se guarda como <strong>borrador</strong>: no paga nada hasta que lo apruebes. Un plan aprobado ya no se edita; se crea una versión nueva.</p>
    <div class="row g-3">
      <div class="col-md-7"><label class="form-label small fw-semibold" for="planNombre">Nombre</label><input class="form-control" id="planNombre" name="nombre" maxlength="140" required></div>
      <div class="col-md-5"><label class="form-label small fw-semibold" for="planClave">Clave</label><input class="form-control text-uppercase" id="planClave" name="clave" maxlength="60" required placeholder="RAO-2027-01"><div class="form-text">Al crear, si la clave ya existe se usa la versión siguiente.</div></div>
      <div class="col-md-5"><label class="form-label small fw-semibold" for="planAlcance">Aplica a</label><select class="form-select" id="planAlcance" name="alcance"><option value="categoria">Una categoría</option><option value="items">Contenidos específicos</option></select></div>
      <div class="col-md-7" data-plan-solo="categoria"><label class="form-label small fw-semibold" for="planCategoria">Categoría</label><select class="form-select" id="planCategoria" name="categoria"><?php foreach (PLANES_CATEGORIAS as $k => $t): ?><option value="<?= $h($k) ?>"><?= $h($t) ?></option><?php endforeach; ?></select></div>
      <div class="col-12" data-plan-solo="items"><label class="form-label small fw-semibold" for="planItems">Contenidos (Ctrl/⌘ para elegir varios)</label><select class="form-select" id="planItems" name="items[]" multiple size="8"><?php foreach ($v11Tipos as $t => $tt): ?><optgroup label="<?= $h($tt) ?>"><?php foreach ($v11Contenidos as $c): if ($c['tipo'] !== $t) continue; ?><option value="<?= $h($t . ':' . $c['id']) ?>"><?= $h($c['nombre']) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?></select></div>
      <?php foreach (['n1_pct' => 'N1 directa', 'n2_pct' => 'N2 patrocinador', 'n3_pct' => 'N3 segundo', 'tope_pct' => 'Tope'] as $k => $t): ?>
      <div class="col-6 col-md-3"><label class="form-label small fw-semibold" for="plan_<?= $k ?>"><?= $t ?></label><div class="input-group"><input type="number" step=".01" min="0" max="100" class="form-control" id="plan_<?= $k ?>" name="<?= $k ?>" required><span class="input-group-text">%</span></div></div>
      <?php endforeach; ?>
      <div class="col-12 small" id="planSuma" role="status"></div>
      <div class="col-md-4"><label class="form-label small fw-semibold" for="planDias">Retención propia</label><div class="input-group"><input type="number" min="0" class="form-control" id="planDias" name="dias_retencion" placeholder="por tipo"><span class="input-group-text">días</span></div></div>
      <div class="col-md-4"><label class="form-label small fw-semibold" for="planDescMax">Descuento máx. de promotor</label><div class="input-group"><input type="number" min="0" max="100" step=".01" class="form-control" id="planDescMax" name="descuento_max_pct" placeholder="el general"><span class="input-group-text">%</span></div><div class="form-text">Tope de los códigos que un promotor puede crear (p. ej. 20, 30 o 50).</div></div>
      <div class="col-md-4"><label class="form-label small fw-semibold" for="planDesde">Vigente desde</label><input type="datetime-local" class="form-control" id="planDesde" name="vigencia_desde"><div class="form-text">Vacío: desde que se apruebe.</div></div>
      <div class="col-md-4"><label class="form-label small fw-semibold" for="planHasta">Hasta</label><input type="datetime-local" class="form-control" id="planHasta" name="vigencia_hasta"><div class="form-text">Vacío: sin fin.</div></div>
      <div class="col-12"><label class="form-label small fw-semibold" for="planMotivo">Motivo / fuente</label><textarea class="form-control" id="planMotivo" name="motivo" rows="2" maxlength="1000"></textarea></div>
      <div class="col-12" id="planExcepcionBox"><label class="form-label small fw-semibold" for="planExcepcion">Motivo de la excepción al tope ordinario (<?= $pctTxt($v11Cfg['tope_ordinario_pct']) ?>%)</label><textarea class="form-control" id="planExcepcion" name="excepcion_motivo" rows="2" maxlength="1000"></textarea><div class="form-text">Obligatorio, junto con la fecha «Hasta», si N1+N2+N3 o el tope pasan del ordinario.</div></div>
    </div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-dark">Guardar borrador</button></div>
</form></div></div>
<script>
(function () {
  var modal = document.getElementById('planModal'); if (!modal) return;
  // El acordeón se oculta al volverse tarjetas: el modal debe vivir fuera de él.
  document.body.appendChild(modal);
  var f = modal.querySelector('form'), topeOrd = <?= json_encode((float) $v11Cfg['tope_ordinario_pct']) ?>;
  function campo(n) { return f.elements[n]; }
  function alcance() {
    var v = campo('alcance').value;
    modal.querySelectorAll('[data-plan-solo]').forEach(function (el) { el.hidden = el.getAttribute('data-plan-solo') !== v; });
  }
  function suma() {
    var n = ['n1_pct', 'n2_pct', 'n3_pct'].reduce(function (a, k) { return a + (parseFloat(campo(k).value) || 0); }, 0), tope = parseFloat(campo('tope_pct').value) || 0;
    var el = document.getElementById('planSuma'), excede = Math.max(n, tope) > topeOrd + 1e-6;
    el.className = 'col-12 small ' + (n > tope + 1e-6 ? 'text-danger fw-semibold' : (excede ? 'text-warning' : 'text-muted'));
    el.textContent = 'N1 + N2 + N3 = ' + Math.round(n * 100) / 100 + '%' + (n > tope + 1e-6 ? ' — pasa del tope del plan' : '') + (excede ? ' · excede el tope ordinario: necesita motivo de excepción y fecha de fin' : '');
    document.getElementById('planExcepcionBox').hidden = !excede && !campo('excepcion_motivo').value;
  }
  campo('alcance').addEventListener('change', alcance);
  ['n1_pct', 'n2_pct', 'n3_pct', 'tope_pct'].forEach(function (k) { campo(k).addEventListener('input', suma); });
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-plan-abrir]');
    if (b) {
      var d = JSON.parse(b.getAttribute('data-plan-abrir'));
      f.reset();
      campo('plan_id').value = d.id || '';
      document.getElementById('planModalTitulo').textContent = d.id ? 'Editar borrador · ' + d.clave + ' v' + d.version : 'Nuevo plan';
      ['nombre', 'clave', 'alcance', 'categoria', 'n1_pct', 'n2_pct', 'n3_pct', 'tope_pct', 'dias_retencion', 'descuento_max_pct', 'vigencia_desde', 'vigencia_hasta', 'motivo', 'excepcion_motivo'].forEach(function (k) { if (d[k] !== undefined && d[k] !== null) campo(k).value = d[k]; });
      if (!d.id) { campo('tope_pct').value = topeOrd; }
      Array.prototype.forEach.call(document.getElementById('planItems').options, function (o) { o.selected = (d.items || []).indexOf(o.value) !== -1; });
      alcance(); suma();
      bootstrap.Modal.getOrCreateInstance(modal).show();
      return;
    }
    var a = e.target.closest('[data-plan-accion]');
    if (a) {
      var form = document.getElementById('planAccionForm'), motivo = '';
      if (a.hasAttribute('data-plan-pregunta')) { motivo = prompt(a.getAttribute('data-plan-pregunta')); if (motivo === null) return; if (!motivo.trim()) { alert('El motivo es obligatorio.'); return; } }
      else if (!confirm(a.getAttribute('data-plan-confirmar'))) return;
      form.elements.accion.value = a.getAttribute('data-plan-accion');
      form.elements.plan_id.value = a.getAttribute('data-plan-id');
      form.elements.motivo.value = motivo;
      form.requestSubmit ? form.requestSubmit() : form.submit();
    }
  });
})();
</script>
