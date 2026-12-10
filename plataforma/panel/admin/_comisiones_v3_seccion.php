<?php
// Admin → Comisiones → «Roles v3» (wireframe de roles v3.0.1): interruptor del
// modelo v3, migración de promotores automáticos sin red (DO02), reserva por
// suspensión y Fondo de Incentivos y Desarrollo (DO04) y controversias por
// importe. Acciones red3_* → backend/red_v3.php (red3_admin_accion).
// Un modal por acción (no se repite el formulario por fila).
$vh = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$vAcc = (string) ($_POST['accion'] ?? '');
$vAbrir = str_starts_with($vAcc, 'red3_') || isset($_GET['v3']);
$vOn = red3_on($conn);
$vAdmin = (int) $_SESSION['usuario_perfil_id'];
$vClasif = red3_migracion_clasificar($conn);
$vClases = ['red' => ['Vinculado a red', 'bg-success'], 'raiz' => ['Raíz reconocida', 'bg-success'], 'independiente' => ['Independiente / líder pionero', 'bg-success'], 'automatico' => ['Automático sin red', 'bg-warning text-dark'], 'sin_condicion' => ['Sin condición activa', 'bg-light text-dark border']];
$vAuto = array_filter($vClasif, fn($r) => $r['clase'] === 'automatico');
$vReservas = $conn->query("SELECT p.id, p.estado, p.estado_motivo, u.username_cache nombre, COALESCE(SUM(c.monto_comision),0) total, COUNT(c.id) movimientos FROM comisiones c JOIN comision_promotores p ON p.id=c.promotor_id JOIN usuarios_perfil u ON u.id=p.usuario_id WHERE c.estado='reserva' GROUP BY p.id ORDER BY total DESC")->fetch_all(MYSQLI_ASSOC);
$vFondo = $conn->query("SELECT f.*, u.username_cache promotor, a.username_cache admin FROM comision_fondo f JOIN comision_promotores p ON p.id=f.promotor_id JOIN usuarios_perfil u ON u.id=p.usuario_id LEFT JOIN usuarios_perfil a ON a.id=f.admin_id ORDER BY f.id DESC LIMIT 50")->fetch_all(MYSQLI_ASSOC);
$vFondoTotal = (float) $conn->query('SELECT COALESCE(SUM(monto),0) FROM comision_fondo')->fetch_row()[0];
$vContro = $conn->query("SELECT c.id, c.monto_comision, c.controversia_motivo, c.updated_at, u.username_cache promotor, p.usuario_id FROM comisiones c JOIN comision_promotores p ON p.id=c.promotor_id JOIN usuarios_perfil u ON u.id=p.usuario_id WHERE c.estado='controversia' ORDER BY c.updated_at DESC")->fetch_all(MYSQLI_ASSOC);
$vCandidatas = $conn->query("SELECT c.id, c.monto_comision, c.estado, c.created_at, u.username_cache promotor, p.usuario_id FROM comisiones c JOIN comision_promotores p ON p.id=c.promotor_id JOIN usuarios_perfil u ON u.id=p.usuario_id WHERE c.estado IN ('disponible','pendiente') AND c.monto_comision>0 ORDER BY c.id DESC LIMIT 150")->fetch_all(MYSQLI_ASSOC);
?>
<div class="accordion-item"><h2 class="accordion-header"><button class="accordion-button <?= $vAbrir ? '' : 'collapsed' ?>" data-bs-toggle="collapse" data-bs-target="#rolesv3">Roles v3 <span class="badge <?= $vOn ? 'bg-success' : 'bg-secondary' ?> ms-2"><?= $vOn ? 'encendido' : 'apagado' ?></span><?php if ($vReservas): ?> <span class="badge bg-warning text-dark ms-1"><?= count($vReservas) ?> reserva(s)</span><?php endif; ?><?php if ($vContro): ?> <span class="badge bg-warning text-dark ms-1"><?= count($vContro) ?> en revisión</span><?php endif; ?></button></h2>
<div id="rolesv3" class="accordion-collapse collapse <?= $vAbrir ? 'show' : '' ?>"><div class="accordion-body">

  <form method="post" class="border rounded-3 p-3 mb-4"><?= csrf_field() ?><input type="hidden" name="accion" value="red3_config">
    <h3 class="h6">Interruptor del modelo v3</h3>
    <p class="small text-muted">Orientación obligatoria y formación continua; regalos de promotores sin compra previa (y origen por regalo); administradores pueden ser promotores con control de conflicto de interés; reserva por suspensión, fondo y controversias; seguir mentores sin patrocinio y vinculación de raíces; roles con acreditación.</p>
    <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" role="switch" name="red_v3" value="1" id="v3Switch" <?= $vOn ? 'checked' : '' ?>><label class="form-check-label" for="v3Switch">Modelo de roles v3 encendido</label></div>
    <?php $vDef = red3_equipo_default($conn); ?>
    <div class="mb-3"><label class="form-label small fw-semibold" for="v3EquipoDef">Equipo de quien se une sin invitación</label><input class="form-control" id="v3EquipoDef" name="equipo_default" maxlength="190" value="<?= $vh($vDef ? (string) red_nombre_usuario($conn, $vDef) : '') ?>" placeholder="Correo, usuario o código del promotor(a)"><div class="form-text">Quien solicita unirse sin que nadie lo invitara entra al equipo de esta persona. Déjalo vacío para que inicie su propia red (líder pionero).</div></div>
    <div class="row g-2 align-items-end"><div class="col-md-9"><label class="form-label small fw-semibold" for="v3Motivo">Motivo / aprobación (obligatorio al cambiar)</label><input class="form-control" id="v3Motivo" name="motivo" maxlength="255"></div><div class="col-md-3"><button class="btn btn-dark w-100">Guardar</button></div></div>
  </form>

  <?php $vSolic = red3_solicitudes_recientes($conn); ?>
  <h3 class="h6">Solicitudes de ingreso al programa <span class="badge bg-light text-dark border"><?= count($vSolic) ?></span></h3>
  <p class="small text-muted">Registro «Solicitar unirme al programa». La activación es inmediata; aquí se da seguimiento (orientación, contacto) y, si algo está mal, se suspende desde Promotores.</p>
  <div class="table-responsive mb-4" style="max-height:420px;overflow:auto"><table class="table table-sm align-middle"><thead class="sticky-top bg-white"><tr><th>Fecha</th><th>Persona</th><th>WhatsApp</th><th>Lugar</th><th>Motivo</th><th>Invitó</th><th>Orientación</th></tr></thead><tbody>
    <?php if (!$vSolic): ?><tr><td colspan="7" class="text-muted small">Aún no hay solicitudes.</td></tr><?php endif; ?>
    <?php foreach ($vSolic as $r): ?><tr>
      <td class="small text-nowrap"><?= $vh(date('d/m/Y', strtotime((string) $r['created_at']))) ?></td>
      <td><?= $vh($r['nombre']) ?><div class="small text-muted"><?= $vh($r['correo']) ?> · <?= $vh($r['estado_promotor'] ?? '') ?></div></td>
      <td class="small text-nowrap"><a href="https://wa.me/<?= $vh($r['whatsapp']) ?>" target="_blank" rel="noopener">+<?= $vh($r['whatsapp']) ?></a><?= (int) $r['contacto_whatsapp'] ? '' : '<div class="text-muted">sin autorización de contacto</div>' ?></td>
      <td class="small"><?= $vh($r['ciudad']) ?>, <?= $vh($r['estado_region']) ?></td>
      <td class="small" style="min-width:220px"><?= $vh($r['motivo']) ?></td>
      <td class="small"><?= $vh($r['invito_nombre'] ?? '—') ?></td>
      <td class="small text-nowrap"><?= (int) $r['temas'] ?>/<?= count(RED3_ORIENTACION) ?></td>
    </tr><?php endforeach; ?>
  </tbody></table></div>

  <h3 class="h6">Migración de promotores existentes <span class="badge bg-light text-dark border"><?= count($vAuto) ?> automático(s) sin red</span></h3>
  <p class="small text-muted">Se retira la condición comercial de los perfiles creados automáticamente que no tienen red (sin patrocinador, sin equipo y con términos de legado). Se conservan compras, regalos, orígenes, saldos e historial, y la persona puede volver a activarse aceptando los términos. Desmarca las raíces legítimas que participan voluntariamente. Quienes se registraron sin invitación (independientes) o fueron reconocidos como líderes pioneros quedan protegidos desde su alta y nunca aparecen para retiro.</p>
  <form method="post" class="mb-4"><?= csrf_field() ?><input type="hidden" name="accion" value="red3_migracion">
    <div class="table-responsive" style="max-height:360px;overflow:auto"><table class="table table-sm align-middle"><thead class="sticky-top bg-body"><tr><th></th><th>Cuenta</th><th>Clasificación</th><th>Equipo</th><th>Saldo disponible</th><th>Por liberar</th></tr></thead><tbody>
      <?php if (!$vClasif): ?><tr><td colspan="6" class="text-muted small">No hay promotores.</td></tr><?php endif; ?>
      <?php foreach ($vClasif as $r): [$ct, $cc] = $vClases[$r['clase']]; ?>
        <tr><td><?php if ($r['clase'] === 'automatico' && (int) $r['usuario_id'] !== $vAdmin): ?><input class="form-check-input" type="checkbox" name="retirar[]" value="<?= (int) $r['id'] ?>" checked aria-label="Retirar condición de <?= $vh($r['nombre']) ?>"><?php endif; ?></td>
          <td><?= $vh($r['nombre']) ?><div class="small text-muted"><?= $vh($r['correo']) ?></div></td>
          <td><span class="badge <?= $cc ?>"><?= $ct ?></span><?php if ($r['clase'] === 'automatico'): ?><div class="small text-muted">Retirar condición</div><?php endif; ?></td>
          <td class="small"><?= (int) $r['hijos'] ?> directo(s)</td><td>$<?= number_format((float) $r['disponible'], 2) ?></td><td>$<?= number_format((float) $r['por_liberar'], 2) ?></td></tr>
      <?php endforeach; ?>
    </tbody></table></div>
    <div class="row g-2 align-items-end"><div class="col-md-6"><label class="form-label small fw-semibold" for="v3MigMotivo">Motivo</label><input class="form-control" id="v3MigMotivo" name="motivo" maxlength="200" required></div>
      <div class="col-md-4"><div class="form-check"><input class="form-check-input" type="checkbox" name="revisado" value="1" id="v3MigRev" required><label class="form-check-label small" for="v3MigRev">Revisé la clasificación y las raíces legítimas</label></div></div>
      <div class="col-md-2"><button class="btn btn-outline-dark w-100" <?= $vOn && $vAuto ? '' : 'disabled' ?>>Aplicar</button></div></div>
    <?php if (!$vOn): ?><p class="small text-muted mt-1 mb-0">Disponible con el modelo v3 encendido.</p><?php endif; ?>
  </form>

  <h3 class="h6">Reserva condicional y Fondo de Incentivos y Desarrollo</h3>
  <div class="alert alert-warning small">Política pendiente de aprobación: causas, plazos, revisión, regularización y reglamento del fondo. La reincorporación se hace cambiando el estado del promotor a «Activo» (la reserva pasa a retención ordinaria; no se paga sola).</div>
  <div class="row g-3 mb-3"><div class="col-md-6"><div class="border rounded-3 p-3"><div class="small text-muted">Reserva condicional</div><div class="h5 mb-0">$<?= number_format(array_sum(array_map(fn($r) => (float) $r['total'], $vReservas)), 2) ?></div></div></div><div class="col-md-6"><div class="border rounded-3 p-3"><div class="small text-muted">Fondo de desarrollo</div><div class="h5 mb-0">$<?= number_format($vFondoTotal, 2) ?></div></div></div></div>
  <div class="table-responsive mb-3"><table class="table table-sm align-middle"><thead><tr><th>Promotor(a)</th><th>Estado</th><th>Movimientos</th><th>Reserva</th><th></th></tr></thead><tbody>
    <?php if (!$vReservas): ?><tr><td colspan="5" class="text-muted small">No hay participaciones en reserva.</td></tr><?php endif; ?>
    <?php foreach ($vReservas as $r): ?><tr><td><?= $vh($r['nombre']) ?><?php if ($r['estado_motivo']): ?><div class="small text-muted"><?= $vh($r['estado_motivo']) ?></div><?php endif; ?></td><td><?= $vh($r['estado']) ?></td><td><?= (int) $r['movimientos'] ?></td><td>$<?= number_format((float) $r['total'], 2) ?></td>
      <td class="text-end"><?php if ($r['estado'] === 'suspendido'): ?><button type="button" class="btn btn-sm btn-outline-dark" data-v3-modal="fondoModal" data-valores="<?= $vh(json_encode(['promotor_id' => (int) $r['id'], 'nombre' => $r['nombre'] . ' · $' . number_format((float) $r['total'], 2)], JSON_UNESCAPED_UNICODE)) ?>">Plazo vencido → fondo</button><?php endif; ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <?php if ($vFondo): ?>
  <details class="mb-4"><summary class="small fw-semibold">Movimientos del fondo (<?= count($vFondo) ?>)</summary>
    <div class="table-responsive"><table class="table table-sm"><thead><tr><th>Fecha</th><th>Promotor de origen</th><th>Importe</th><th>Motivo</th><th>Resolvió</th></tr></thead><tbody>
      <?php foreach ($vFondo as $f): ?><tr><td class="small"><?= $vh(date('d/m/Y', strtotime((string) $f['created_at']))) ?></td><td><?= $vh($f['promotor']) ?></td><td>$<?= number_format((float) $f['monto'], 2) ?></td><td class="small"><?= $vh($f['motivo']) ?></td><td class="small"><?= $vh($f['admin']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div></details>
  <?php endif; ?>

  <h3 class="h6">Controversias por importe</h3>
  <p class="small text-muted">Una investigación específica no congela los saldos de un(a) promotor(a): solo se retiene el importe identificado. Nadie resuelve controversias sobre sus propias comisiones.</p>
  <button type="button" class="btn btn-sm btn-outline-dark mb-2" data-v3-modal="controModal" <?= $vOn ? '' : 'disabled' ?>>Registrar controversia</button>
  <div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Comisión</th><th>Promotor(a)</th><th>Importe</th><th>Causa</th><th></th></tr></thead><tbody>
    <?php if (!$vContro): ?><tr><td colspan="5" class="text-muted small">Sin importes en revisión.</td></tr><?php endif; ?>
    <?php foreach ($vContro as $c): ?><tr><td>#<?= (int) $c['id'] ?></td><td><?= $vh($c['promotor']) ?></td><td>$<?= number_format((float) $c['monto_comision'], 2) ?></td><td class="small"><?= $vh($c['controversia_motivo']) ?></td>
      <td class="text-end"><?php if ((int) $c['usuario_id'] !== $vAdmin): ?><button type="button" class="btn btn-sm btn-outline-dark" data-v3-modal="resolverModal" data-valores="<?= $vh(json_encode(['comision_id' => (int) $c['id'], 'nombre' => '#' . $c['id'] . ' · ' . $c['promotor'] . ' · $' . number_format((float) $c['monto_comision'], 2)], JSON_UNESCAPED_UNICODE)) ?>">Resolver</button><?php else: ?><span class="small text-muted">Otro admin</span><?php endif; ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
</div></div></div>

<div class="modal fade" id="fondoModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><form method="post" class="modal-content"><?= csrf_field() ?><input type="hidden" name="accion" value="red3_fondo"><input type="hidden" name="promotor_id">
  <div class="modal-header"><h2 class="modal-title h5">Transferir reserva al fondo</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
  <div class="modal-body"><p class="fw-semibold" data-campo="nombre"></p>
    <label class="form-label small fw-semibold w-100">Resolución documentada<textarea class="form-control" name="motivo" rows="3" required maxlength="255"></textarea></label>
    <div class="form-check"><input class="form-check-input" type="checkbox" name="confirmo" value="1" id="fondoConf" required><label class="form-check-label small" for="fondoConf">El plazo venció sin regularización y la política del fondo está aprobada</label></div>
    <p class="small text-muted mt-2 mb-0">Solo se transfiere la reserva generada durante la suspensión; el saldo anterior no se toca.</p></div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-dark">Transferir</button></div>
</form></div></div>

<div class="modal fade" id="controModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><form method="post" class="modal-content"><?= csrf_field() ?><input type="hidden" name="accion" value="red3_controversia">
  <div class="modal-header"><h2 class="modal-title h5">Retención por controversia</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
  <div class="modal-body">
    <label class="form-label small fw-semibold w-100">Comisión<select class="form-select" name="comision_id" required><?php foreach ($vCandidatas as $c): if ((int) $c['usuario_id'] === $vAdmin) continue; ?><option value="<?= (int) $c['id'] ?>">#<?= (int) $c['id'] ?> · <?= $vh($c['promotor']) ?> · $<?= number_format((float) $c['monto_comision'], 2) ?> · <?= $c['estado'] === 'pendiente' ? 'en retención' : 'disponible' ?></option><?php endforeach; ?></select></label>
    <label class="form-label small fw-semibold w-100">Importe controvertido<input class="form-control" type="number" name="monto" min="0.01" step="0.01" required></label>
    <label class="form-label small fw-semibold w-100">Causa documentada<textarea class="form-control" name="motivo" rows="3" required maxlength="255"></textarea></label></div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-dark">Retener importe</button></div>
</form></div></div>

<div class="modal fade" id="resolverModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><form method="post" class="modal-content"><?= csrf_field() ?><input type="hidden" name="accion" value="red3_controversia_resolver"><input type="hidden" name="comision_id">
  <div class="modal-header"><h2 class="modal-title h5">Resolver controversia</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
  <div class="modal-body"><p class="fw-semibold" data-campo="nombre"></p>
    <label class="form-label small fw-semibold w-100">Resultado<select class="form-select" name="resultado"><option value="liberar">Liberar: vuelve a estar disponible</option><option value="anular">Anular el importe</option></select></label>
    <label class="form-label small fw-semibold w-100">Resolución documentada<textarea class="form-control" name="motivo" rows="3" required maxlength="255"></textarea></label></div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-dark">Guardar</button></div>
</form></div></div>
<script>
(function () {
  ['fondoModal', 'controModal', 'resolverModal'].forEach(function (id) { var m = document.getElementById(id); document.querySelectorAll('body > #' + id).forEach(function (v) { if (v !== m) v.remove(); }); if (m && m.parentElement !== document.body) document.body.appendChild(m); });
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-v3-modal]');
    if (!b) return;
    var m = document.getElementById(b.getAttribute('data-v3-modal')), f = m.querySelector('form');
    f.reset();
    var v = b.getAttribute('data-valores') ? JSON.parse(b.getAttribute('data-valores')) : {};
    Object.keys(v).forEach(function (k) { if (f.elements[k]) f.elements[k].value = v[k]; var c = m.querySelector('[data-campo="' + k + '"]'); if (c) c.textContent = v[k]; });
    bootstrap.Modal.getOrCreateInstance(m).show();
  });
})();
</script>
