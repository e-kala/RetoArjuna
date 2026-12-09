<?php
// Admin → Comisiones → «Relaciones v1.1» (Arquitectura Red Arjuna v1.1.1, P1 y
// pendientes de P0): interruptores, orígenes comerciales (migración,
// reasignación con motivo), invitaciones, cupos de becas y códigos de
// promotor, nombres/logos de rangos, y el modal compartido «Editar promotor»
// (estado + rango mínimo) que usan las filas de la sección Promotores.
// Acciones red11_* → backend/red_relaciones.php (red11_admin_accion).
$rh = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$rPct = static fn($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
$rAcc = (string) ($_POST['accion'] ?? '');
$abrirRel = str_starts_with($rAcc, 'red11_') || isset($_GET['relaciones']);
$rCfg = comisiones_config($conn);
$rFlags = ['relaciones_v11' => 'Relaciones v1.1', 'reparto_compartido' => 'Reparto 70/30', 'descuentos_promotor' => 'Descuentos y becas', 'recurrencia_activa' => 'Recurrencia'];
$rEncendidos = array_filter(array_keys($rFlags), fn($k) => (int) $rCfg[$k]);
$rBuscar = trim((string) ($_GET['origen_buscar'] ?? ''));
$rWhere = '';
if ($rBuscar !== '') {
    $b = '%' . $conn->real_escape_string($rBuscar) . '%';
    $rWhere = "WHERE u.email_cache LIKE '$b' OR u.username_cache LIKE '$b' OR r.email_cache LIKE '$b' OR r.username_cache LIKE '$b'";
}
$rOrigenes = $conn->query("SELECT o.*, u.username_cache usuario, u.email_cache usuario_correo, r.username_cache referente, r.email_cache referente_correo FROM comision_origenes o JOIN usuarios_perfil u ON u.id=o.usuario_id JOIN usuarios_perfil r ON r.id=o.referente_id $rWhere ORDER BY o.estado='revision' DESC, o.updated_at DESC LIMIT 100")->fetch_all(MYSQLI_ASSOC);
$rTotOrigen = $conn->query("SELECT COUNT(*) total, SUM(estado='revision') revision, SUM(modalidad='remunerada') remunerada FROM comision_origenes")->fetch_assoc();
$rSinMigrar = (int) $conn->query('SELECT COUNT(*) FROM red_patrocinios rp LEFT JOIN comision_origenes o ON o.usuario_id=rp.usuario_id WHERE o.usuario_id IS NULL')->fetch_row()[0];
$rInv = $conn->query("SELECT i.*, p.username_cache patrocinador, u.username_cache invitado FROM red_invitaciones i JOIN usuarios_perfil p ON p.id=i.patrocinador_id LEFT JOIN usuarios_perfil u ON u.id=i.invitado_id WHERE i.invitado_id IS NOT NULL OR i.tipo='enlace' ORDER BY i.id DESC LIMIT 50")->fetch_all(MYSQLI_ASSOC);
$rCupos = $conn->query("SELECT b.*, u.username_cache, (SELECT COUNT(*) FROM cupones c WHERE c.promotor_id=b.promotor_id AND c.origen='beca') emitidas FROM comision_becas_cupo b JOIN comision_promotores p ON p.id=b.promotor_id JOIN usuarios_perfil u ON u.id=p.usuario_id ORDER BY b.updated_at DESC")->fetch_all(MYSQLI_ASSOC);
$rCodigos = $conn->query("SELECT c.*, u.username_cache promotor, COALESCE(cu.titulo, e.titulo, pr.nombre) contenido, COALESCE(cu.precio, e.precio, pr.precio) precio,
    (SELECT COUNT(*) FROM pagos pg WHERE pg.cupon_id=c.id AND pg.estado='confirmado') usos,
    (SELECT GROUP_CONCAT(CONCAT('#', pg.id, ' ', pu.username_cache) SEPARATOR ', ') FROM pagos pg JOIN usuarios_perfil pu ON pu.id=pg.usuario_id WHERE pg.cupon_id=c.id AND pg.estado='confirmado') transacciones
    FROM cupones c JOIN comision_promotores p ON p.id=c.promotor_id JOIN usuarios_perfil u ON u.id=p.usuario_id LEFT JOIN cupon_alcance a ON a.cupon_id=c.id LEFT JOIN cursos cu ON cu.id=a.curso_id LEFT JOIN eventos e ON e.id=a.evento_id LEFT JOIN productos pr ON pr.id=a.producto_id
    WHERE c.origen IN ('promotor','beca') ORDER BY c.id DESC LIMIT 60")->fetch_all(MYSQLI_ASSOC);
$rRangos = red_rangos($conn);
$rInvBadge = ['pendiente' => 'bg-warning text-dark', 'aceptada' => 'bg-success', 'rechazada' => 'bg-secondary', 'expirada' => 'bg-light text-dark border', 'cancelada' => 'bg-light text-dark border'];
$rFuente = ['enlace' => 'Registro con enlace', 'compra' => 'Primera compra', 'correo' => 'Invitación', 'admin' => 'Administración', 'migracion' => 'Migración'];
?>
<div class="accordion-item"><h2 class="accordion-header"><button class="accordion-button <?= $abrirRel ? '' : 'collapsed' ?>" data-bs-toggle="collapse" data-bs-target="#relaciones">Relaciones v1.1 <span class="badge <?= $rEncendidos ? 'bg-success' : 'bg-secondary' ?> ms-2"><?= $rEncendidos ? count($rEncendidos) . ' encendido(s)' : 'todo apagado' ?></span><?php if ((int) $rTotOrigen['revision']): ?> <span class="badge bg-warning text-dark ms-1"><?= (int) $rTotOrigen['revision'] ?> origen(es) en revisión</span><?php endif; ?></button></h2>
<div id="relaciones" class="accordion-collapse collapse <?= $abrirRel ? 'show' : '' ?>"><div class="accordion-body">

<div class="alert alert-secondary small"><strong>Arquitectura Red Arjuna v1.1.1 · P1.</strong> El <strong>origen comercial</strong> (quién le presentó Arjuna a cada persona) se registra siempre, pero solo decide comisiones con «Relaciones v1.1» encendido. Pendientes de aprobación según el documento: reparto 70/30, términos del promotor, cupos de becas y recurrencia. <strong>No enciendas nada sin la aprobación correspondiente.</strong></div>

<h3 class="h6">Interruptores</h3>
<form method="post" class="row g-3 mb-4"><?= csrf_field() ?><input type="hidden" name="accion" value="red11_config">
  <div class="col-md-6"><div class="border rounded-3 p-3 h-100">
    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="relaciones_v11" id="rRel" <?= (int) $rCfg['relaciones_v11'] ? 'checked' : '' ?>><label class="form-check-label fw-semibold" for="rRel">Relaciones v1.1</label></div>
    <div class="small text-muted">Compra sin enlace → al <strong>origen</strong> (no al patrocinador). El registro con enlace ya no mete a nadie a la red: el equipo crece solo con <strong>invitaciones aceptadas</strong> (correo o enlace de invitación, <?= (int) $rCfg['invitacion_dias'] ?> días). Los promotores nuevos empiezan «invitados» hasta aceptar los términos; los actuales quedan como «legado».</div>
    <div class="row g-2 mt-1"><div class="col-6"><label class="form-label small" for="rInvD">Vigencia de invitaciones</label><div class="input-group input-group-sm"><input type="number" min="1" max="90" class="form-control" name="invitacion_dias" id="rInvD" value="<?= (int) $rCfg['invitacion_dias'] ?>"><span class="input-group-text">días</span></div></div>
      <div class="col-6"><label class="form-label small" for="rTv">Versión de términos</label><input class="form-control form-control-sm" name="terminos_version" id="rTv" maxlength="20" value="<?= $rh($rCfg['terminos_version']) ?>"></div>
      <div class="col-12"><label class="form-label small" for="rTt">Texto de los términos <span class="text-muted">(vacío = texto provisional)</span></label><textarea class="form-control form-control-sm" rows="3" name="terminos_texto" id="rTt" placeholder="<?= $rh(red11_terminos_texto(['terminos_texto' => ''])) ?>"><?= $rh($rCfg['terminos_texto']) ?></textarea></div></div>
  </div></div>
  <div class="col-md-6"><div class="border rounded-3 p-3 h-100">
    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="reparto_compartido" id="rRep" <?= (int) $rCfg['reparto_compartido'] ? 'checked' : '' ?>><label class="form-check-label fw-semibold" for="rRep">Reparto compartido origen / vendedor</label></div>
    <div class="small text-muted">Si el origen y quien compartió el enlace son distintos y ambos están activos, la directa se reparte <?= $rPct($rCfg['reparto_origen_pct']) ?>/<?= $rPct(100 - (float) $rCfg['reparto_origen_pct']) ?> a favor del origen; el comprador puede elegir favorecer al vendedor (se invierte). Una sola cadena indirecta: la del vendedor. Requiere el motor v1.1 y Relaciones v1.1.</div>
    <div class="mt-2" style="max-width:220px"><label class="form-label small" for="rRepPct">Porción del origen</label><div class="input-group input-group-sm"><input type="number" min="0" max="100" step=".01" class="form-control" name="reparto_origen_pct" id="rRepPct" value="<?= $rPct($rCfg['reparto_origen_pct']) ?>"><span class="input-group-text">%</span></div></div>
    <hr>
    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="recurrencia_activa" id="rRec" <?= (int) $rCfg['recurrencia_activa'] ? 'checked' : '' ?>><label class="form-check-label fw-semibold" for="rRec">Recurrencia de membresías</label></div>
    <div class="small text-muted">Cada renovación cobrada (factura de Stripe) es una venta nueva, atribuida al origen, con el plan vigente; sin cobro confirmado no hay comisión. Requiere el motor v1.1. Activar solo tras validar procesador, términos y rentabilidad (fase 2).</div>
  </div></div>
  <div class="col-12"><div class="border rounded-3 p-3">
    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="descuentos_promotor" id="rDesc" <?= (int) $rCfg['descuentos_promotor'] ? 'checked' : '' ?>><label class="form-check-label fw-semibold" for="rDesc">Descuentos y becas de promotor</label></div>
    <div class="small text-muted mb-2">Los promotores activos crean códigos de descuento para un contenido, hasta el máximo del plan del producto (campo «Descuento máx.» del plan) o el general de aquí; la venta con su código es suya. Las becas 100% necesitan cupo autorizado abajo y no generan comisión ni volumen.</div>
    <div class="row g-2"><div class="col-6 col-md-3"><label class="form-label small" for="rDMax">Descuento máx. general</label><div class="input-group input-group-sm"><input type="number" min="0" max="100" step=".01" class="form-control" name="descuento_promotor_max_pct" id="rDMax" value="<?= $rPct($rCfg['descuento_promotor_max_pct']) ?>"><span class="input-group-text">%</span></div></div>
      <div class="col-6 col-md-3"><label class="form-label small" for="rDUsos">Usos máx. por código</label><input type="number" min="1" class="form-control form-control-sm" name="descuento_promotor_usos_max" id="rDUsos" value="<?= (int) $rCfg['descuento_promotor_usos_max'] ?>"></div>
      <div class="col-6 col-md-3"><label class="form-label small" for="rDDias">Vigencia máx.</label><div class="input-group input-group-sm"><input type="number" min="1" class="form-control" name="descuento_promotor_dias_max" id="rDDias" value="<?= (int) $rCfg['descuento_promotor_dias_max'] ?>"><span class="input-group-text">días</span></div></div></div>
  </div></div>
  <div class="col-md-9"><label class="form-label small fw-semibold" for="rMotivo">Motivo / aprobación <span class="text-muted fw-normal">(obligatorio al encender algo)</span></label><input class="form-control" name="motivo" id="rMotivo" maxlength="500"></div>
  <div class="col-md-3 d-grid align-self-end"><button class="btn btn-dark">Guardar</button></div>
</form>

<h3 class="h6">Orígenes comerciales <span class="text-muted fw-normal small">(<?= (int) $rTotOrigen['total'] ?> · <?= (int) $rTotOrigen['remunerada'] ?> remunerados · <?= (int) $rTotOrigen['revision'] ?> en revisión)</span></h3>
<div class="d-flex flex-wrap gap-2 mb-2">
  <form method="get" class="d-flex gap-1"><input type="hidden" name="relaciones" value="1"><input class="form-control form-control-sm" name="origen_buscar" value="<?= $rh($rBuscar) ?>" placeholder="Buscar persona o referente"><button class="btn btn-sm btn-outline-secondary">Buscar</button></form>
  <button type="button" class="btn btn-sm btn-outline-dark" data-origen-editar="<?= $rh(json_encode(['usuario' => '', 'referente' => '', 'modalidad' => 'voluntaria', 'estado' => 'vigente'])) ?>"><i class="bi bi-plus-lg"></i> Asignar origen</button>
  <?php if ($rSinMigrar): ?><form method="post" onsubmit="return confirm('Se crearán orígenes desde la red histórica: enlace y admin quedan vigentes; los sumados por correo van a revisión. No cambia patrocinios ni comisiones. ¿Continuar?')"><?= csrf_field() ?><input type="hidden" name="accion" value="red11_migrar_origenes"><button class="btn btn-sm btn-outline-primary">Migrar orígenes desde la red (<?= $rSinMigrar ?> sin origen)</button></form><?php endif; ?>
</div>
<div class="table-responsive mb-4"><table class="table table-sm align-middle"><thead><tr><th>Persona</th><th>Origen (referente)</th><th>Modalidad</th><th>Fuente</th><th>Consentimiento</th><th>Estado</th><th></th></tr></thead><tbody>
<?php if (!$rOrigenes): ?><tr><td colspan="7" class="text-muted small">Sin orígenes registrados<?= $rBuscar !== '' ? ' con esa búsqueda' : '' ?>.</td></tr><?php endif; ?>
<?php foreach ($rOrigenes as $o): ?>
  <tr><td><?= $rh($o['usuario']) ?><br><small class="text-muted"><?= $rh($o['usuario_correo']) ?></small></td><td><?= $rh($o['referente']) ?><br><small class="text-muted"><?= $rh($o['referente_correo']) ?></small></td>
    <td><?= $o['modalidad'] === 'remunerada' ? 'Remunerada' : 'Voluntaria' ?></td><td class="small"><?= $rh($rFuente[$o['fuente']] ?? $o['fuente']) ?><?php if ($o['evidencia']): ?><div class="text-muted text-truncate" style="max-width:200px" title="<?= $rh($o['evidencia']) ?>"><?= $rh($o['evidencia']) ?></div><?php endif; ?></td>
    <td class="small"><?= ['implicito' => 'Implícito', 'confirmado' => 'Confirmado', 'rechazado' => '<span class="text-danger">Lo rechazó</span>'][$o['consentimiento']] ?? '' ?></td>
    <td><span class="badge <?= $o['estado'] === 'revision' ? 'bg-warning text-dark' : 'bg-success' ?>"><?= $o['estado'] === 'revision' ? 'En revisión' : 'Vigente' ?></span></td>
    <td class="text-end"><button type="button" class="btn btn-sm btn-outline-secondary" data-origen-editar="<?= $rh(json_encode(['usuario_id' => (int) $o['usuario_id'], 'usuario' => $o['usuario_correo'] ?: $o['usuario'], 'referente' => $o['referente_correo'] ?: $o['referente'], 'modalidad' => $o['modalidad'], 'estado' => $o['estado']], JSON_UNESCAPED_UNICODE)) ?>">Editar</button></td></tr>
<?php endforeach; ?>
</tbody></table></div>

<h3 class="h6">Invitaciones al equipo</h3>
<div class="table-responsive mb-4"><table class="table table-sm align-middle"><thead><tr><th>Fecha</th><th>Quién invita</th><th>Persona</th><th>Vía</th><th>Estado</th><th>Vence</th><th></th></tr></thead><tbody>
<?php if (!$rInv): ?><tr><td colspan="7" class="text-muted small">Aún no hay invitaciones.</td></tr><?php endif; ?>
<?php foreach ($rInv as $i): ?>
  <tr><td class="small"><?= $rh(date('d/m/Y H:i', strtotime((string) $i['created_at']))) ?></td><td><?= $rh($i['patrocinador']) ?></td><td><?= $i['invitado'] ? $rh($i['invitado']) : '<span class="text-muted small">' . ($i['tipo'] === 'enlace' ? 'enlace abierto' : '—') . '</span>' ?></td><td class="small"><?= $i['tipo'] === 'enlace' ? 'Enlace' : 'Correo' ?></td>
    <td><span class="badge <?= $rInvBadge[$i['estado']] ?? 'bg-light' ?>"><?= RED11_INV_ESTADOS[$i['estado']] ?? $i['estado'] ?></span><?php if ($i['motivo']): ?> <small class="text-muted"><?= $rh($i['motivo']) ?></small><?php endif; ?></td>
    <td class="small"><?= $rh(date('d/m/Y', strtotime((string) $i['expira_at']))) ?></td>
    <td class="text-end"><?php if ($i['estado'] === 'pendiente'): ?><form method="post" class="d-inline" onsubmit="this.motivo.value=prompt('Motivo de la cancelación')||'';return this.motivo.value!=='';"><?= csrf_field() ?><input type="hidden" name="accion" value="red11_inv_cancelar_admin"><input type="hidden" name="invitacion_id" value="<?= (int) $i['id'] ?>"><input type="hidden" name="motivo"><button class="btn btn-sm btn-outline-secondary">Cancelar</button></form><?php endif; ?></td></tr>
<?php endforeach; ?>
</tbody></table></div>

<h3 class="h6">Becas y códigos de promotores</h3>
<form method="post" class="row g-2 align-items-end mb-3"><?= csrf_field() ?><input type="hidden" name="accion" value="red11_becas_cupo">
  <div class="col-md-3"><label class="form-label small fw-semibold" for="rBecaP">Promotor(a)</label><input class="form-control form-control-sm" name="promotor" id="rBecaP" placeholder="correo, usuario o código" required></div>
  <div class="col-4 col-md-2"><label class="form-label small fw-semibold" for="rBecaC">Cupo de becas</label><input type="number" min="0" max="500" class="form-control form-control-sm" name="cupo" id="rBecaC" value="1" required></div>
  <div class="col-8 col-md-2"><label class="form-label small fw-semibold" for="rBecaV">Vigencia hasta</label><input type="date" class="form-control form-control-sm" name="vigencia_hasta" id="rBecaV"></div>
  <div class="col-md-3"><label class="form-label small fw-semibold" for="rBecaM">Motivo / autorización</label><input class="form-control form-control-sm" name="motivo" id="rBecaM" maxlength="255" required></div>
  <div class="col-md-2 d-grid"><button class="btn btn-sm btn-dark">Autorizar cupo</button></div>
</form>
<?php if ($rCupos): ?>
<div class="table-responsive mb-3"><table class="table table-sm align-middle"><thead><tr><th>Promotor(a)</th><th>Cupo</th><th>Emitidas</th><th>Vigencia</th><th>Motivo</th></tr></thead><tbody>
<?php foreach ($rCupos as $c): ?><tr><td><?= $rh($c['username_cache']) ?></td><td><?= (int) $c['cupo'] ?></td><td><?= (int) $c['emitidas'] ?></td><td class="small"><?= $c['vigencia_hasta'] ? $rh(date('d/m/Y', strtotime((string) $c['vigencia_hasta']))) : 'sin fecha' ?></td><td class="small"><?= $rh($c['motivo']) ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
<div class="table-responsive mb-4"><table class="table table-sm align-middle"><thead><tr><th>Código</th><th>Emisor</th><th>Contenido</th><th>Descuento</th><th>Importe</th><th>Usos / transacciones</th><th>Motivo</th><th></th></tr></thead><tbody>
<?php if (!$rCodigos): ?><tr><td colspan="8" class="text-muted small">Ningún promotor ha creado códigos.</td></tr><?php endif; ?>
<?php foreach ($rCodigos as $c): $vivo = (int) $c['activo'] && (!$c['fecha_fin'] || strtotime((string) $c['fecha_fin']) > time()); ?>
  <tr><td><code><?= $rh($c['codigo']) ?></code><?= $c['origen'] === 'beca' ? ' <span class="badge bg-info text-dark">Beca</span>' : '' ?><?= $vivo ? '' : ' <span class="badge bg-light text-muted border">inactivo</span>' ?></td><td><?= $rh($c['promotor']) ?></td><td class="small"><?= $rh($c['contenido']) ?></td><td><?= $rPct($c['valor']) ?>%</td>
    <td class="small">$<?= number_format((float) $c['precio'] * (float) $c['valor'] / 100, 2) ?> c/u</td><td class="small"><?= (int) $c['usos'] ?> / <?= (int) $c['usos_totales'] ?><?php if ($c['transacciones']): ?><div class="text-muted"><?= $rh($c['transacciones']) ?></div><?php endif; ?></td><td class="small"><?= $rh($c['motivo']) ?></td>
    <td class="text-end"><?php if ($vivo): ?><form method="post" class="d-inline" onsubmit="this.motivo.value=prompt('Motivo para desactivar')||'';return this.motivo.value!=='';"><?= csrf_field() ?><input type="hidden" name="accion" value="red11_cupon_desactivar_admin"><input type="hidden" name="cupon_id" value="<?= (int) $c['id'] ?>"><input type="hidden" name="motivo"><button class="btn btn-sm btn-outline-secondary">Desactivar</button></form><?php endif; ?></td></tr>
<?php endforeach; ?>
</tbody></table></div>

<h3 class="h6">Nombres y logos de rangos (v1.1)</h3>
<p class="small text-muted mb-2">Renombra los rangos por su orden (1 → Semilla, 2 → Brote, 3 → Árbol, 4 → Arboleda, 5 → Bosque) y les pone su logo. No cambia requisitos ni niveles. Hazlo cuando los logos estén aprobados.</p>
<div class="d-flex flex-wrap align-items-center gap-3 mb-2">
  <?php foreach (RED11_RANGOS_V11 as $n => $v): ?><div class="text-center small"><img src="<?= BASE_URL ?>/assets/img/rangos/<?= $v['clave'] ?>-48.png" alt="" width="40" height="40" loading="lazy"><div><?= $n ?>. <?= $v['nombre'] ?></div><div class="text-muted">hoy: <?= $rh($rRangos[$n - 1]['nombre'] ?? '—') ?></div></div><?php endforeach; ?>
  <form method="post" onsubmit="return confirm('¿Renombrar los rangos y ponerles su logo? Queda en la auditoría.')"><?= csrf_field() ?><input type="hidden" name="accion" value="red11_rangos_v11"><button class="btn btn-sm btn-outline-dark">Aplicar nombres y logos</button></form>
</div>

</div></div></div>

<div class="modal fade" id="origenModal" tabindex="-1" aria-labelledby="origenModalTitulo" aria-hidden="true"><div class="modal-dialog"><form method="post" class="modal-content"><?= csrf_field() ?><input type="hidden" name="accion" value="red11_origen_guardar"><input type="hidden" name="usuario_id">
  <div class="modal-header"><h2 class="modal-title h5" id="origenModalTitulo">Origen comercial</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
  <div class="modal-body">
    <div class="mb-2"><label class="form-label small fw-semibold" for="omUsuario">Persona</label><input class="form-control" id="omUsuario" name="usuario_texto" placeholder="correo, usuario o código" required></div>
    <div class="mb-2"><label class="form-label small fw-semibold" for="omRef">Origen (quién le presentó Arjuna)</label><input class="form-control" id="omRef" name="referente" placeholder="vacío = quitar origen"></div>
    <div class="row g-2 mb-2"><div class="col-6"><label class="form-label small fw-semibold" for="omMod">Modalidad</label><select class="form-select" id="omMod" name="modalidad"><option value="voluntaria">Voluntaria (no cobra)</option><option value="remunerada">Remunerada</option></select></div>
      <div class="col-6"><label class="form-label small fw-semibold" for="omEst">Estado</label><select class="form-select" id="omEst" name="estado"><option value="vigente">Vigente</option><option value="revision">En revisión</option></select></div></div>
    <div><label class="form-label small fw-semibold" for="omMotivo">Motivo y evidencia</label><textarea class="form-control" id="omMotivo" name="motivo" rows="2" required></textarea><div class="form-text">Los cambios no son retroactivos: no alteran ventas ya registradas.</div></div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-dark">Guardar</button></div>
</form></div></div>

<div class="modal fade" id="promotorModal" tabindex="-1" aria-labelledby="promotorModalTitulo" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
  <div class="modal-header"><h2 class="modal-title h5" id="promotorModalTitulo">Promotor(a)</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
  <div class="modal-body">
    <form method="post" class="mb-4"><?= csrf_field() ?><input type="hidden" name="accion" value="estado_promotor"><input type="hidden" name="promotor_id">
      <h3 class="h6">Estado</h3>
      <div class="row g-2"><div class="col-5"><select class="form-select" name="estado" aria-label="Estado"><?php foreach (RED11_ROLES_PROMOTOR as $k => $t): ?><option value="<?= $k ?>"><?= $t ?></option><?php endforeach; ?></select></div>
        <div class="col-7"><input class="form-control" name="motivo" placeholder="Motivo (obligatorio)" required maxlength="255" aria-label="Motivo del estado"></div></div>
      <div class="form-text">Suspendido/retirado: no genera comisiones nuevas; conserva historial y lo devengado.</div>
      <button class="btn btn-dark btn-sm mt-2">Guardar estado</button>
    </form>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="accion" value="red_rango_minimo"><input type="hidden" name="promotor_id">
      <h3 class="h6">Rango mínimo</h3>
      <div class="row g-2"><div class="col-6"><select class="form-select" name="rango_minimo_id" aria-label="Rango mínimo"><option value="0">Sin mínimo</option><?php foreach ($rRangos as $rl): ?><option value="<?= (int) $rl['id'] ?>"><?= $rh($rl['nombre']) ?></option><?php endforeach; ?></select></div>
        <div class="col-6"><input type="date" class="form-control" name="vence" aria-label="Vence"></div>
        <div class="col-12"><input class="form-control" name="motivo" placeholder="Motivo (obligatorio si asignas uno)" maxlength="255" aria-label="Motivo del rango mínimo"></div></div>
      <div class="form-text">Sin fecha = indefinido. Al vencer, vale el rango que logre por ventas.</div>
      <button class="btn btn-dark btn-sm mt-2">Guardar rango mínimo</button>
    </form>
  </div>
</div></div></div>
<script>
(function () {
  // Los modales van al <body> (el acordeón se vuelve tarjetas); tras una navegación asíncrona se quita el viejo.
  ['origenModal', 'promotorModal'].forEach(function (id) { var m = document.querySelector('#comisionesAdmin #' + id) || document.getElementById(id); document.querySelectorAll('body > #' + id).forEach(function (v) { if (v !== m) v.remove(); }); if (m && m.parentElement !== document.body) document.body.appendChild(m); });
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-origen-editar]');
    if (b) {
      var d = JSON.parse(b.getAttribute('data-origen-editar')), m = document.getElementById('origenModal'), f = m.querySelector('form');
      f.reset();
      f.usuario_id.value = d.usuario_id || '';
      f.usuario_texto.value = d.usuario || ''; f.usuario_texto.readOnly = !!d.usuario_id;
      f.referente.value = d.referente || ''; f.modalidad.value = d.modalidad || 'voluntaria'; f.estado.value = d.estado || 'vigente';
      bootstrap.Modal.getOrCreateInstance(m).show();
      return;
    }
    var p = e.target.closest('[data-promotor-editar]');
    if (p) {
      var q = JSON.parse(p.getAttribute('data-promotor-editar')), pm = document.getElementById('promotorModal');
      pm.querySelectorAll('form').forEach(function (f) { f.reset(); f.promotor_id.value = q.id; });
      document.getElementById('promotorModalTitulo').textContent = 'Promotor(a) · ' + q.nombre;
      var fs = pm.querySelectorAll('form');
      fs[0].estado.value = q.estado;
      fs[1].rango_minimo_id.value = q.rango_minimo_id || 0; fs[1].vence.value = q.vence || ''; fs[1].motivo.value = q.motivo_rango || '';
      bootstrap.Modal.getOrCreateInstance(pm).show();
    }
  });
  // El origen se elige por texto (correo/usuario/código): se resuelve en el servidor.
  var of = document.querySelector('#origenModal form');
  if (of) of.addEventListener('submit', function () { if (!of.usuario_id.value) of.usuario_id.value = '0'; });
})();
</script>
