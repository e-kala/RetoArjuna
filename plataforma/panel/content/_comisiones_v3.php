<?php
// Wireframe de roles v3.0.1 en «Promueve y gana» (incluido por content/comisiones.php).
// Solo con comision_config.red_v3 encendido (backend/red_v3.php):
// orientación básica obligatoria, formación continua (seguir mentores),
// regalos habilitados para promotores, solicitudes de vinculación de raíz,
// reserva condicional y montos en revisión.
if (!red3_on($conn)) return;
$v3H = static fn($t) => htmlspecialchars((string) $t, ENT_QUOTES);
$v3Activo = red3_promotor_activo($promotor);
$v3Recibidos = red3_vinculos_recibidos($conn, $usuarioPerfilId);
$s = $conn->prepare("SELECT estado, COALESCE(SUM(monto_comision),0) total FROM comisiones WHERE promotor_id=? AND estado IN ('reserva','controversia') GROUP BY estado");
$s->bind_param('i', $promotor['id']);
$s->execute();
$v3Retenido = [];
foreach ($s->get_result() as $r) $v3Retenido[$r['estado']] = (float) $r['total'];
$s->close();
?>
<?php if (!$v3Activo && $promotor['estado'] === 'invitado'): ?>
<div class="alert alert-light border small mb-4" id="comisionesConoce">
  <strong>Conoce el programa de promotores.</strong> Puedes activar tu cuenta por iniciativa propia o por invitación: no necesitas comprar cursos, tener una membresía ni contar con un patrocinador. Después del alta completarás una orientación básica.
  Si solo quieres compartir una experiencia con alguien, usa <strong>Regalar</strong> desde el contenido que adquiriste: no necesitas activar este programa.
</div>
<?php endif; ?>

<?php if ($v3Retenido): ?>
<div class="row g-3 mb-4" id="comisionesReserva">
  <?php if (!empty($v3Retenido['reserva'])): ?><div class="col-md-6"><div class="card h-100 border-0 shadow-sm border-start border-4 border-warning"><div class="card-body"><div class="small text-muted">Reserva condicional</div><div class="h4 mb-1">$<?= number_format($v3Retenido['reserva'], 2) ?></div><div class="small text-muted">Participaciones generadas mientras tu cuenta está suspendida. No se pueden retirar; si te reincorporas pasan a retención ordinaria.</div></div></div></div><?php endif; ?>
  <?php if (!empty($v3Retenido['controversia'])): ?><div class="col-md-6"><div class="card h-100 border-0 shadow-sm border-start border-4 border-warning"><div class="card-body"><div class="small text-muted">En revisión</div><div class="h4 mb-1">$<?= number_format($v3Retenido['controversia'], 2) ?></div><div class="small text-muted">Solo este importe está en revisión; el resto de tu saldo sigue disponible.</div></div></div></div><?php endif; ?>
</div>
<?php endif; ?>

<?php if ($v3Recibidos): ?>
<div class="card border-0 shadow-sm mb-4" id="redVinculos"><div class="card-body">
  <h3 class="h5 mb-1">Solicitudes de vinculación de red</h3>
  <p class="small text-muted">Aceptar integra esa raíz y todo su árbol a tu equipo. Sus relaciones internas se conservan y solo cambian las ventas futuras.</p>
  <?php foreach ($v3Recibidos as $v): ?>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 border rounded-3 p-2 mb-2">
      <div><strong><?= $v3H($v['solicitante']) ?></strong> solicita integrar su red a la tuya.<div class="small text-muted">Vigente hasta el <?= $v3H(date('d/m/Y', strtotime((string) $v['expira_at']))) ?></div></div>
      <div class="d-flex gap-2">
        <form method="post" data-ajax-form><?= csrf_field() ?><input type="hidden" name="accion" value="red3_vinculo_responder"><input type="hidden" name="invitacion_id" value="<?= (int) $v['id'] ?>"><input type="hidden" name="respuesta" value="aceptar"><button class="btn btn-sm btn-dark">Aceptar</button></form>
        <form method="post" data-ajax-form><?= csrf_field() ?><input type="hidden" name="accion" value="red3_vinculo_responder"><input type="hidden" name="invitacion_id" value="<?= (int) $v['id'] ?>"><input type="hidden" name="respuesta" value="rechazar"><button class="btn btn-sm btn-outline-secondary">No, gracias</button></form>
      </div>
    </div>
  <?php endforeach; ?>
</div></div>
<?php endif; ?>

<?php if ($v3Activo):
    $v3Orient = red3_orientacion($conn, (int) $promotor['id']);
    $v3Hechos = count($v3Orient);
    $v3Total = count(RED3_ORIENTACION);
    $v3Mentores = red3_mentores_promotores($conn, $usuarioPerfilId);
    $v3Sigo = red3_seguidos($conn, $usuarioPerfilId);
    $v3Regalos = red3_regalos_habilitados($conn, $usuarioPerfilId);
    $v3Raiz = (int) ($cfg['red_activa'] ?? 0) && red_patrocinador_id($conn, $usuarioPerfilId) === null;
    $v3Enviados = red3_vinculos_enviados($conn, $usuarioPerfilId);
?>
<div class="card border-0 shadow-sm mb-4" id="comisionesOrientacion"><div class="card-body">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
    <h3 class="h5 mb-0">Tu orientación básica</h3>
    <span class="badge <?= $v3Hechos === $v3Total ? 'bg-success' : 'bg-warning text-dark' ?>"><?= $v3Hechos === $v3Total ? 'Completa' : 'Obligatoria · pendiente' ?></span>
  </div>
  <p class="small text-muted">Conoce las herramientas y responsabilidades para colaborar en la Red Arjuna. <?= $v3Hechos ?> de <?= $v3Total ?> temas completados.</p>
  <div class="progress mb-3" role="progressbar" aria-label="Avance de la orientación" aria-valuenow="<?= $v3Hechos ?>" aria-valuemin="0" aria-valuemax="<?= $v3Total ?>"><div class="progress-bar bg-success" style="width:<?= round($v3Hechos / $v3Total * 100) ?>%"></div></div>
  <div class="list-group list-group-flush">
  <?php foreach (RED3_ORIENTACION as $i => [$titulo, $texto]): $hecho = isset($v3Orient[$i]); ?>
    <div class="list-group-item px-0">
      <div class="d-flex align-items-center gap-3">
        <span class="badge rounded-pill <?= $hecho ? 'bg-success' : 'bg-light text-dark border' ?>"><?= $hecho ? '✓' : $i + 1 ?></span>
        <strong class="small flex-grow-1"><?= $v3H($titulo) ?></strong>
        <button type="button" class="btn btn-sm btn-outline-dark" data-bs-toggle="collapse" data-bs-target="#v3Tema<?= $i ?>" aria-expanded="false"><?= $hecho ? 'Repasar' : 'Empezar' ?></button>
      </div>
      <div class="collapse" id="v3Tema<?= $i ?>"><div class="border rounded-3 p-3 mt-2 small bg-light">
        <p><?= $v3H($texto) ?></p>
        <?php if (!$hecho): ?>
        <form method="post" data-ajax-form class="d-flex flex-wrap gap-3 align-items-center"><?= csrf_field() ?><input type="hidden" name="accion" value="red3_orientacion"><input type="hidden" name="tema" value="<?= $i ?>">
          <div class="form-check mb-0"><input class="form-check-input" type="checkbox" name="confirmo" value="1" id="v3Conf<?= $i ?>" required><label class="form-check-label" for="v3Conf<?= $i ?>">He revisado y comprendido esta orientación</label></div>
          <button class="btn btn-sm btn-dark">Marcar como completada</button>
        </form>
        <?php else: ?><span class="text-success">Completada el <?= $v3H(date('d/m/Y', strtotime((string) $v3Orient[$i]))) ?></span><?php endif; ?>
      </div></div>
    </div>
  <?php endforeach; ?>
  </div>
  <p class="small text-muted mt-3 mb-0">Tu alta es inmediata. El plazo y las medidas por no completarla están pendientes de definición; no hay sanción automática.</p>
</div></div>

<div class="card border-0 shadow-sm mb-4" id="comisionesFormacion"><div class="card-body">
  <h3 class="h5 mb-1">Formación comercial continua</h3>
  <p class="small text-muted">Voluntaria. Aprende con uno o varios mentores de promotores: seguirlos no crea patrocinio ni derechos económicos.</p>
  <?php if ($v3Mentores): ?>
  <div class="list-group mb-2">
    <?php foreach ($v3Mentores as $m): $sigo = in_array((int) $m['id'], $v3Sigo, true); ?>
    <div class="list-group-item d-flex justify-content-between align-items-center gap-2">
      <span><strong><?= $v3H($m['nombre']) ?></strong> <span class="small text-muted">· Mentor(a) de promotores acreditado(a)</span></span>
      <form method="post" data-ajax-form><?= csrf_field() ?><input type="hidden" name="accion" value="red3_seguir_mentor"><input type="hidden" name="mentor_id" value="<?= (int) $m['id'] ?>"><button class="btn btn-sm <?= $sigo ? 'btn-outline-secondary' : 'btn-dark' ?>"><?= $sigo ? 'Dejar de seguir' : 'Seguir' ?></button></form>
    </div>
    <?php endforeach; ?>
  </div>
  <?php else: ?><p class="small text-muted mb-0">Todavía no hay mentores de promotores acreditados.</p><?php endif; ?>
</div></div>

<div class="card border-0 shadow-sm mb-4" id="comisionesRegalos"><div class="card-body">
  <h3 class="h5 mb-1">Regalos habilitados</h3>
  <p class="small text-muted">Como promotor(a) activo(a) puedes regalar los cursos y eventos habilitados aunque no los hayas adquirido. Generar un regalo no da comisión; si la persona lo acepta y luego compra algo elegible, la venta puede beneficiarte según el origen y el plan.</p>
  <?php if ($v3Regalos): ?>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Contenido</th><th>Acceso disponible</th><th>Descuentos disponibles</th><th></th></tr></thead><tbody>
    <?php foreach ($v3Regalos as $r): ?>
      <tr><td><?= $v3H($r['titulo']) ?></td><td><?= (int) $r['acceso'] ?></td><td><?= (int) $r['descuento'] ?></td><td class="text-end"><a class="btn btn-sm btn-outline-dark" href="<?= $v3H($r['url']) ?>">🎁 Regalar</a></td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
  <?php else: ?><p class="small text-muted mb-0">Por ahora no hay contenidos habilitados para regalar.</p><?php endif; ?>
</div></div>

<?php if ($v3Raiz || $v3Enviados): ?>
<div class="card border-0 shadow-sm mb-4" id="comisionesVinculo"><div class="card-body">
  <h3 class="h5 mb-1">Vincular mi red a otro equipo</h3>
  <p class="small text-muted">Participar de forma independiente es válido. Si lo deseas, puedes solicitar integrar tu red (tú y todo tu árbol) al equipo de otro(a) promotor(a) activo(a). Se conservan tus relaciones internas, no cambian ventas ni comisiones anteriores y la otra persona debe aceptar.</p>
  <?php if ($v3Raiz): ?>
  <form method="post" data-ajax-form class="row g-2 align-items-end"><?= csrf_field() ?><input type="hidden" name="accion" value="red3_vinculo_solicitar">
    <div class="col-md-6"><label class="form-label small fw-semibold" for="v3Destino">Correo, usuario o código del promotor(a)</label><input class="form-control" id="v3Destino" name="destino" required maxlength="190"></div>
    <div class="col-md-6"><div class="form-check"><input class="form-check-input" type="checkbox" name="consiento" value="1" id="v3Consiento" required><label class="form-check-label small" for="v3Consiento">Entiendo los efectos futuros y solicito esta vinculación voluntaria</label></div></div>
    <div class="col-12"><button class="btn btn-outline-dark btn-sm">Enviar solicitud</button></div>
  </form>
  <?php endif; ?>
  <?php if ($v3Enviados): ?>
  <div class="table-responsive mt-3"><table class="table table-sm mb-0"><thead><tr><th>Equipo</th><th>Fecha</th><th>Estado</th></tr></thead><tbody>
    <?php foreach ($v3Enviados as $v): ?><tr><td><?= $v3H($v['destino']) ?></td><td class="small"><?= $v3H(date('d/m/Y', strtotime((string) $v['created_at']))) ?></td><td><span class="badge <?= $v['estado'] === 'aceptada' ? 'bg-success' : ($v['estado'] === 'pendiente' ? 'bg-warning text-dark' : 'bg-light text-dark border') ?>"><?= $v3H($v['estado']) ?></span></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
</div></div>
<?php endif; ?>
<?php endif; ?>
