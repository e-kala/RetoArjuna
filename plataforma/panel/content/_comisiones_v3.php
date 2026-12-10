<?php
// Roles v3.0.1 en «Promueve y gana» (incluido por content/comisiones.php).
// Solo con comision_config.red_v3 encendido (backend/red_v3.php). Cada
// sección se marca con pyg_corte() para que _comisiones_v3_pagina.php la
// acomode en su paso/pestaña:
// - conoce: paso 1, beneficios y botón «Solicitar unirme al programa» (el formulario está en _comisiones_v3_solicitud.php).
// - reserva: reserva condicional y montos en revisión (Ganancias).
// - vinculos: solicitudes de vinculación de red recibidas (Mi red).
// - orientacion: orientación básica; la registra un promotor certificado (Mi formación).
// - formacion: seguir a otros promotores, sin patrocinio (Mi formación).
// - regalos: regalos habilitados para el promotor activo (Herramientas).
// - vinculo: solicitar vincular mi red a otro equipo (Mi red).
if (!red3_on($conn)) return;
$v3H = static fn($t) => htmlspecialchars((string) $t, ENT_QUOTES);
$v3Activo = red3_promotor_activo($promotor);
$v3Recibidos = red3_vinculos_recibidos($conn, $usuarioPerfilId);
$v3Certificados = red3_mentores_promotores($conn, $usuarioPerfilId);
$s = $conn->prepare("SELECT estado, COALESCE(SUM(monto_comision),0) total FROM comisiones WHERE promotor_id=? AND estado IN ('reserva','controversia') GROUP BY estado");
$s->bind_param('i', $promotor['id']);
$s->execute();
$v3Retenido = [];
foreach ($s->get_result() as $r) $v3Retenido[$r['estado']] = (float) $r['total'];
$s->close();
?>
<?php pyg_corte('conoce'); if (!$v3Activo): ?>
<div class="card border-0 shadow-sm mb-4" id="comisionesConoce"><div class="card-body">
  <h3 class="h5 mb-1">Beneficios de ser promotor(a) Arjuna</h3>
  <p class="small text-muted">Promueve y gana es el programa de colaboración comercial de Academia Arjuna. Puedes incorporarte por iniciativa propia o por invitación de otro(a) promotor(a): no necesitas comprar cursos, tener una membresía ni contar con un patrocinador.</p>
  <div class="row g-3 small">
    <div class="col-md-6"><div class="border rounded-3 p-3 h-100">
      <strong>Como promotor(a) activo(a)</strong>
      <ul class="mb-0 mt-2 ps-3">
        <li>Tu enlace personal y el kit de promoción.</li>
        <li>Tu cartera de clientes y, si quieres, tu propio equipo.</li>
        <li>Comisiones por las ventas elegibles, conforme al plan vigente.</li>
        <li>Puedes regalar los cursos y eventos habilitados aunque no los hayas adquirido.</li>
      </ul>
    </div></div>
    <div class="col-md-6"><div class="border rounded-3 p-3 h-100">
      <strong>Cómo funciona</strong>
      <ol class="mb-0 mt-2 ps-3">
        <li>Aceptas las condiciones del programa: tu alta es inmediata.</li>
        <li>Un(a) promotor(a) certificado(a) te da la orientación básica.</li>
        <li>Si quieres, sigues formándote con otros promotores.</li>
      </ol>
    </div></div>
  </div>
  <p class="small text-muted mt-3">¿Solo quieres compartir algo que te gustó? Usa <strong>Regalar</strong> desde el curso o evento que adquiriste: no necesitas incorporarte a este programa y no hay comisiones.</p>
  <?php if ($promotor['estado'] === 'invitado' && red_patrocinador_id($conn, (int) $usuarioPerfilId) === null): // Si ya está en un equipo (aceptó invitación), el formulario va directo abajo.
    if (!empty($v11Recibidas)): // Tiene una invitación pendiente (arriba): se une aceptándola, no solicitando. ?><p class="small mb-0"><strong>Te invitaron a un equipo.</strong> Acepta la invitación de arriba y aquí mismo aparecerá el formulario para completar tu registro.</p>
    <?php else: ?><button type="button" class="btn btn-dark" data-pyg-solicitar>Solicitar unirme al programa</button><?php endif; ?>
  <?php endif; ?>
</div></div>
<?php endif; ?>

<?php pyg_corte('reserva'); if ($v3Retenido): ?>
<div class="row g-3 mb-4" id="comisionesReserva">
  <?php if (!empty($v3Retenido['reserva'])): ?><div class="col-md-6"><div class="card h-100 border-0 shadow-sm border-start border-4 border-warning"><div class="card-body"><div class="small text-muted">Reserva condicional</div><div class="h4 mb-1">$<?= number_format($v3Retenido['reserva'], 2) ?></div><div class="small text-muted">Participaciones generadas mientras tu cuenta está suspendida. No se pueden retirar; si te reincorporas pasan a retención ordinaria.</div></div></div></div><?php endif; ?>
  <?php if (!empty($v3Retenido['controversia'])): ?><div class="col-md-6"><div class="card h-100 border-0 shadow-sm border-start border-4 border-warning"><div class="card-body"><div class="small text-muted">En revisión</div><div class="h4 mb-1">$<?= number_format($v3Retenido['controversia'], 2) ?></div><div class="small text-muted">Solo este importe está en revisión; el resto de tu saldo sigue disponible.</div></div></div></div><?php endif; ?>
</div>
<?php endif; ?>

<?php pyg_corte('vinculos'); if ($v3Recibidos): ?>
<div class="card border-0 shadow-sm mb-4" id="redVinculos"><div class="card-body">
  <h3 class="h5 mb-1">Solicitudes de vinculación de red</h3>
  <p class="small text-muted">Aceptar integra esa red independiente y todo su equipo al tuyo. Sus relaciones internas se conservan y solo cambian las ventas futuras.</p>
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
    $v3Orient = red3_orientacion_detalle($conn, (int) $promotor['id']);
    $v3Hechos = count($v3Orient);
    $v3Total = count(RED3_ORIENTACION);
    $v3Sigo = red3_seguidos($conn, $usuarioPerfilId);
    $v3MeSiguen = count(red3_seguidores($conn, $usuarioPerfilId));
    $v3Regalos = red3_regalos_habilitados($conn, $usuarioPerfilId);
    $v3Raiz = (int) ($cfg['red_activa'] ?? 0) && red_patrocinador_id($conn, $usuarioPerfilId) === null;
    $v3Enviados = red3_vinculos_enviados($conn, $usuarioPerfilId);
    $v3CertIds = array_map('intval', array_column($v3Certificados, 'id'));
?>
<?php pyg_corte('orientacion'); require_once __DIR__ . '/../../backend/tutoriales.php'; ?>
<div class="card border-0 shadow-sm mb-4" id="comisionesOrientacion"><div class="card-body">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
    <h3 class="h5 mb-0">Tu orientación básica</h3>
    <span class="badge <?= $v3Hechos === $v3Total ? 'bg-success' : 'bg-warning text-dark' ?>"><?= $v3Hechos === $v3Total ? 'Completa' : 'Obligatoria · ' . $v3Hechos . ' de ' . $v3Total ?></span>
  </div>
  <p class="small text-muted">Te la imparte un(a) promotor(a) certificado(a). Al terminar cada tema, esa persona lo registra aquí. Mientras tanto puedes usar todas tus herramientas.</p>
  <div class="progress mb-3" role="progressbar" aria-label="Avance de la orientación" aria-valuenow="<?= $v3Hechos ?>" aria-valuemin="0" aria-valuemax="<?= $v3Total ?>"><div class="progress-bar bg-success" style="width:<?= round($v3Hechos / $v3Total * 100) ?>%"></div></div>
  <div class="list-group list-group-flush">
  <?php foreach (RED3_ORIENTACION as $i => [$titulo, $texto]): $hecho = $v3Orient[$i] ?? null; ?>
    <div class="list-group-item px-0">
      <div class="d-flex align-items-center gap-3">
        <span class="badge rounded-pill <?= $hecho ? 'bg-success' : 'bg-light text-dark border' ?>"><?= $hecho ? '✓' : $i + 1 ?></span>
        <div class="flex-grow-1"><strong class="small"><?= $v3H($titulo) ?></strong>
          <div class="small text-muted"><?= $v3H($texto) ?></div>
          <div class="small text-muted mt-1"><?= $hecho ? 'Registrado' . ($hecho['por'] !== '' ? ' por ' . $v3H($hecho['por']) : '') . ' el ' . $v3H(date('d/m/Y', strtotime((string) $hecho['fecha']))) : 'Pendiente' ?></div></div>
        <?php // «Iniciar tutorial» del tema (pedido 2026-12-09; antes «Ver tema»). ?>
        <?php $v3TutSlug = RED3_ORIENTACION_TUTORIAL[$i] ?? ''; $v3TutUrl = $v3TutSlug !== '' ? tutorial_url_slug($conn, $v3TutSlug) : ''; ?>
        <?php if ($v3TutUrl !== ''): ?><a class="btn btn-sm btn-dark text-nowrap" href="<?= $v3H($v3TutUrl) ?>" data-tut-ir="<?= $v3H($v3TutSlug) ?>">Iniciar tutorial</a><?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>
  </div>
  <?php if ($v3Hechos < $v3Total): ?>
  <div class="small mt-3"><strong>Promotores certificados:</strong>
    <?= $v3Certificados ? implode(', ', array_map(fn($m) => $v3H($m['nombre']), $v3Certificados)) : 'todavía no hay; Academia Arjuna te contactará.' ?>
  </div>
  <?php endif; ?>
</div></div>

<?php pyg_corte('formacion'); ?>
<div class="card border-0 shadow-sm mb-4" id="comisionesFormacion"><div class="card-body">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
    <h3 class="h5 mb-0">Formación comercial continua</h3>
    <span class="badge bg-light text-dark border">Voluntaria</span>
  </div>
  <p class="small text-muted">Sigue a los promotores de quienes quieras aprender; puedes seguir a varios a la vez. Seguir a alguien no crea patrocinio ni derechos económicos.<?= $v3MeSiguen ? ' Te siguen ' . $v3MeSiguen . ' promotor(es).' : '' ?></p>
  <form method="post" data-ajax-form class="row g-2 align-items-end mb-3"><?= csrf_field() ?><input type="hidden" name="accion" value="red3_seguir">
    <div class="col-md-8"><label class="form-label small fw-semibold" for="v3Seguir">Correo, usuario o código del promotor(a)</label><input class="form-control" id="v3Seguir" name="destino" required maxlength="190"></div>
    <div class="col-md-4 d-grid"><button class="btn btn-dark">Seguir</button></div>
  </form>
  <?php if ($v3Sigo): ?>
  <h4 class="h6">Sigues a</h4>
  <div class="list-group mb-3">
    <?php foreach ($v3Sigo as $sid): ?>
    <div class="list-group-item d-flex justify-content-between align-items-center gap-2">
      <span><strong><?= $v3H(red_nombre_usuario($conn, $sid)) ?></strong><?= in_array($sid, $v3CertIds, true) ? ' <span class="badge bg-success-subtle text-success-emphasis border">Certificado(a)</span>' : '' ?></span>
      <form method="post" data-ajax-form><?= csrf_field() ?><input type="hidden" name="accion" value="red3_seguir_mentor"><input type="hidden" name="mentor_id" value="<?= (int) $sid ?>"><button class="btn btn-sm btn-outline-secondary">Dejar de seguir</button></form>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
  <?php $v3Sugeridos = array_values(array_filter($v3Certificados, fn($m) => !in_array((int) $m['id'], $v3Sigo, true))); if ($v3Sugeridos): ?>
  <h4 class="h6">Promotores certificados</h4>
  <div class="list-group">
    <?php foreach ($v3Sugeridos as $m): ?>
    <div class="list-group-item d-flex justify-content-between align-items-center gap-2">
      <span><strong><?= $v3H($m['nombre']) ?></strong> <span class="small text-muted">· imparte la orientación básica</span></span>
      <form method="post" data-ajax-form><?= csrf_field() ?><input type="hidden" name="accion" value="red3_seguir_mentor"><input type="hidden" name="mentor_id" value="<?= (int) $m['id'] ?>"><button class="btn btn-sm btn-outline-dark">Seguir</button></form>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div></div>

<?php pyg_corte('regalos'); ?>
<div class="card border-0 shadow-sm mb-4" id="comisionesRegalos"><div class="card-body">
  <h3 class="h5 mb-1">Regalos habilitados</h3>
  <p class="small text-muted">Puedes regalar los cursos que tienes y los eventos en los que estás inscrito(a), si tienen regalos habilitados. Generar un regalo no da comisión; si la persona lo acepta y luego compra algo elegible, la venta puede beneficiarte según el origen y el plan.</p>
  <?php if ($v3Regalos): ?>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Contenido</th><th>Acceso disponible</th><th>Descuentos disponibles</th><th></th></tr></thead><tbody>
    <?php foreach ($v3Regalos as $r): ?>
      <tr><td><?= $v3H($r['titulo']) ?></td><td><?= (int) $r['acceso'] ?></td><td><?= (int) $r['descuento'] ?></td><td class="text-end"><a class="btn btn-sm btn-outline-dark" href="<?= $v3H($r['url']) ?>">🎁 Regalar</a></td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
  <?php else: ?><p class="small text-muted mb-0">Por ahora no tienes contenidos que se puedan regalar. Aparecen aquí los cursos que tienes y los eventos en los que estás inscrito(a), si tienen regalos habilitados.</p><?php endif; ?>
</div></div>

<?php pyg_corte('vinculo'); if ($v3Raiz || $v3Enviados): ?>
<div class="card border-0 shadow-sm mb-4" id="comisionesVinculo"><div class="card-body">
  <h3 class="h5 mb-1">Vincular mi red a otro equipo</h3>
  <p class="small text-muted">Participar de forma independiente es válido. Si lo deseas, puedes solicitar integrar tu red (tú y todo tu equipo) al de otro(a) promotor(a) activo(a). Se conservan tus relaciones internas, no cambian ventas ni comisiones anteriores y la otra persona debe aceptar.</p>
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
