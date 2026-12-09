<?php
// «Mi acompañamiento» (Mi espacio): quién me facilita, mi mentor(a) por programa
// (con mi consentimiento), quién me presentó Arjuna y mis solicitudes de cambio.
// Separado de lo comercial: aquí no hay comisiones ni datos de ventas.
require_once __DIR__ . '/../../backend/roles_arjuna.php';
$ac = roles_mi_acompanamiento($conn, $usuarioPerfilId);
$h = static fn($t) => htmlspecialchars((string) $t, ENT_QUOTES);
include __DIR__ . '/_roles_flash.php';
?>
<h2 class="h4 mb-1">Mi acompañamiento</h2>
<p class="text-muted">Las personas que te acompañan en tu camino Arjuna. Si algo no está bien, pide un cambio: no afecta tus compras ni tu acceso.</p>
<div class="row g-3">
  <div class="col-lg-6">
    <div class="card border-0 shadow-sm h-100" id="acompMentoria"><div class="card-body">
      <h3 class="h5">Mentoría</h3>
      <?php if (!$ac['mentorias']): ?><p class="small text-muted mb-0">Por ahora no tienes mentor(a) asignado(a).</p><?php endif; ?>
      <?php foreach ($ac['mentorias'] as $m): ?>
        <div class="border rounded-3 p-3 mb-2">
          <div class="small text-muted"><?= $h(ROLES_PROGRAMAS[$m['programa_tipo']] ?? '') ?> · <?= $h($m['programa']) ?></div>
          <div class="fw-semibold"><?= $h($m['mentor']) ?></div>
          <?php if ($m['suplente']): ?><div class="small text-muted">Suplente: <?= $h($m['suplente']) ?></div><?php endif; ?>
          <?php if ($m['consentimiento'] === 'pendiente'): ?>
            <p class="small mt-2 mb-2">¿Aceptas este acompañamiento? Tu mentor(a) podrá ver tu avance en este programa (no tus notas privadas) y registrar sus seguimientos.</p>
            <div class="d-flex gap-2">
              <form method="post" data-ajax-form><?= csrf_field() ?><input type="hidden" name="accion" value="rol_consentimiento"><input type="hidden" name="asignacion_id" value="<?= (int) $m['id'] ?>"><input type="hidden" name="respuesta" value="aceptar"><button class="btn btn-dark btn-sm">Acepto</button></form>
              <form method="post" data-ajax-form><?= csrf_field() ?><input type="hidden" name="accion" value="rol_consentimiento"><input type="hidden" name="asignacion_id" value="<?= (int) $m['id'] ?>"><input type="hidden" name="respuesta" value="rechazar"><button class="btn btn-outline-secondary btn-sm">Prefiero que no</button></form>
            </div>
          <?php else: ?>
            <div class="small mt-1"><?= $m['consentimiento'] === 'aceptado' ? '<span class="text-success">Aceptaste este acompañamiento.</span>' : '<span class="text-muted">Preferiste no compartir tu avance.</span>' ?></div>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div></div>
  </div>
  <div class="col-lg-6">
    <div class="card border-0 shadow-sm h-100" id="acompFacilitadores"><div class="card-body">
      <h3 class="h5">Facilitadores</h3>
      <?php if (!$ac['facilitadores']): ?><p class="small text-muted mb-0">Tus cursos, eventos y grupos aún no tienen facilitadores asignados.</p><?php endif; ?>
      <?php foreach ($ac['facilitadores'] as $f): ?>
        <div class="mb-2"><div class="small text-muted"><?= $h(ROLES_PROGRAMAS[$f['tipo']] ?? '') ?> · <?= $h($f['programa']) ?></div><div class="fw-semibold"><?= $h(implode(', ', $f['personas'])) ?></div></div>
      <?php endforeach; ?>
      <?php if ($ac['origen'] && red11_flag($conn, 'relaciones_v11')): ?>
        <hr><div class="small text-muted">Te presentó Arjuna</div><div class="fw-semibold"><?= $h($ac['origen']['nombre']) ?></div>
        <?php if ($ac['origen']['consentimiento'] === 'implicito'): ?>
          <div class="d-flex flex-wrap gap-2 align-items-center mt-1"><span class="small">¿Es correcto?</span>
            <form method="post" data-ajax-form><?= csrf_field() ?><input type="hidden" name="accion" value="rol_origen"><input type="hidden" name="respuesta" value="si"><button class="btn btn-outline-dark btn-sm">Sí</button></form>
            <form method="post" data-ajax-form><?= csrf_field() ?><input type="hidden" name="accion" value="rol_origen"><input type="hidden" name="respuesta" value="no"><button class="btn btn-outline-secondary btn-sm">No la/lo conozco</button></form></div>
        <?php endif; ?>
      <?php endif; ?>
      <?php if ($ac['mentor_comercial']): ?>
        <hr><div class="small text-muted">Mentoría comercial (Promueve y gana)</div><div class="fw-semibold"><?= $ac['mentor_comercial']['excepcion_pionera'] ? 'Líder pionero(a): coordinación directa con Arjuna' : $h($ac['mentor_comercial']['nombre']) ?></div>
      <?php endif; ?>
    </div></div>
  </div>
</div>
<div class="card border-0 shadow-sm mt-3" id="acompSolicitudes"><div class="card-body">
  <h3 class="h5">Solicitar un cambio</h3>
  <form method="post" data-ajax-form class="row g-2 align-items-end"><?= csrf_field() ?><input type="hidden" name="accion" value="rol_solicitud">
    <div class="col-md-3"><label class="form-label small fw-semibold" for="solTipo">Sobre</label><select class="form-select" name="tipo" id="solTipo"><option value="mentor">Mi mentor(a)</option><option value="facilitador">Facilitadores</option><option value="origen">Quién me presentó Arjuna</option><option value="mentor_comercial">Mentoría comercial</option><option value="otro">Otro</option></select></div>
    <div class="col-md-7"><label class="form-label small fw-semibold" for="solMsg">Qué necesitas</label><input class="form-control" name="mensaje" id="solMsg" maxlength="1000" required></div>
    <div class="col-md-2 d-grid"><button class="btn btn-dark">Enviar</button></div>
  </form>
  <?php if ($ac['solicitudes']): ?>
    <div class="table-responsive mt-3"><table class="table table-sm align-middle mb-0"><thead><tr><th>Fecha</th><th>Sobre</th><th>Mensaje</th><th>Respuesta</th></tr></thead><tbody>
      <?php foreach ($ac['solicitudes'] as $s): ?><tr><td class="small"><?= $h(date('d/m/Y', strtotime((string) $s['created_at']))) ?></td><td class="small"><?= $h($s['tipo']) ?></td><td class="small"><?= $h($s['mensaje']) ?></td><td class="small"><?= $s['estado'] === 'abierta' ? '<span class="badge bg-warning text-dark">En revisión</span>' : $h($s['respuesta']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>
</div></div>
