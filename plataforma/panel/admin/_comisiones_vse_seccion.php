<?php
// Admin → Comisiones → «Ventas sin enlace» (2026-12-09): solicitudes de
// promotores cuya venta se hizo sin su enlace. El admin elige la compra que
// corresponde y aprueba (genera la comisión) o rechaza con motivo.
// Acción red3_vse_resolver → backend/red_ventas_sin_enlace.php.
$wh = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$wLista = red3_vse_lista_admin($conn);
$wPend = count(array_filter($wLista, fn($r) => $r['estado'] === 'pendiente'));
$wAbrir = $wPend > 0 || isset($_GET['vse']) || ($_POST['accion'] ?? '') === 'red3_vse_resolver';
$wAdmin = (int) $_SESSION['usuario_perfil_id'];
$wEstados = ['pendiente' => ['En revisión', 'bg-warning text-dark'], 'aprobada' => ['Aprobada', 'bg-success'], 'rechazada' => ['Rechazada', 'bg-secondary']];
?>
<div class="accordion-item" id="ventasSinEnlace"><h2 class="accordion-header"><button class="accordion-button <?= $wAbrir ? '' : 'collapsed' ?>" data-bs-toggle="collapse" data-bs-target="#vseCuerpo">Ventas sin enlace <?php if ($wPend): ?><span class="badge bg-warning text-dark ms-2"><?= $wPend ?> por revisar</span><?php endif; ?></button></h2>
<div id="vseCuerpo" class="accordion-collapse collapse <?= $wAbrir ? 'show' : '' ?>"><div class="accordion-body">
  <p class="small text-muted">Promotores que compartieron su enlace, pero la persona compró sin él. Elige la compra que corresponde y aprueba: se genera la comisión como en una venta normal (con su cadena). <strong>Si la compra ya generó comisión para alguien, no se puede asignar.</strong> Nadie aprueba una venta a su favor.</p>
  <?php if (!$wLista): ?><p class="text-muted small mb-0">Aún no hay solicitudes.</p><?php endif; ?>
  <?php foreach ($wLista as $r): [$wTxt, $wCls] = $wEstados[$r['estado']] ?? [$r['estado'], 'bg-secondary']; $wArt = red3_vse_articulo_nombre($conn, $r['articulo']); ?>
  <div class="border rounded-3 p-3 mb-3<?= $r['estado'] === 'pendiente' ? ' border-warning' : '' ?>">
    <div class="d-flex flex-wrap justify-content-between gap-2">
      <div><strong><?= $wh($r['promotor']) ?></strong> <span class="small text-muted"><?= $wh($r['promotor_correo']) ?></span> pide la compra de <strong><?= $wh($r['cliente_correo']) ?></strong><?= $r['cliente'] ? ' <span class="small text-muted">(' . $wh($r['cliente']) . ')</span>' : '' ?>
        <div class="small text-muted">Dice que compró: <?= $wh($wArt ?? 'no especificó') ?><?= $r['fecha_aprox'] ? ' · hacia el ' . $wh(date('d/m/Y', strtotime($r['fecha_aprox']))) : '' ?> · enviada el <?= $wh(date('d/m/Y H:i', strtotime($r['created_at']))) ?></div>
        <div class="small mt-1">«<?= $wh($r['explicacion']) ?>»</div></div>
      <div class="text-end"><span class="badge <?= $wCls ?>"><?= $wTxt ?></span>
        <?php if ($r['estado'] !== 'pendiente'): ?><div class="small text-muted"><?= $wh($r['admin'] ?? '') ?> · <?= $r['resuelto_at'] ? $wh(date('d/m/Y', strtotime($r['resuelto_at']))) : '' ?></div><?php endif; ?>
        <?php if ($r['estado'] === 'aprobada'): ?><div class="small">Pago #<?= (int) $r['pago_id'] ?> · comisión $<?= number_format((float) $r['comision_monto'], 2) ?></div><?php endif; ?>
        <?php if ($r['estado'] === 'rechazada'): ?><div class="small text-muted"><?= $wh($r['respuesta']) ?></div><?php endif; ?></div>
    </div>
    <?php if ($r['estado'] === 'pendiente'): ?>
      <?php if ((int) $r['promotor_usuario_id'] === $wAdmin): ?>
        <div class="alert alert-secondary small mt-2 mb-0">Es una solicitud a tu favor: otro administrador debe resolverla.</div>
      <?php else: $wCand = $r['cliente_id'] ? red3_vse_candidatas($conn, (int) $r['cliente_id']) : []; ?>
      <form method="post" class="mt-3"><?= csrf_field() ?><input type="hidden" name="accion" value="red3_vse_resolver"><input type="hidden" name="solicitud_id" value="<?= (int) $r['id'] ?>">
        <?php if (!$r['cliente_id']): ?>
          <div class="alert alert-light border small mb-2">No hay ninguna cuenta con ese correo. Pídele al promotor el correo correcto o rechaza la solicitud.</div>
        <?php elseif (!$wCand): ?>
          <div class="alert alert-light border small mb-2">Esta persona no tiene compras en los últimos <?= RED3_VSE_DIAS_COMPRA ?> días.</div>
        <?php else: ?>
          <div class="small fw-semibold mb-1">Compras de la persona (últimos <?= RED3_VSE_DIAS_COMPRA ?> días):</div>
          <div class="list-group mb-2">
          <?php foreach ($wCand as $c): $wCoincide = $r['articulo'] && $r['articulo'] === $c['valor']; ?>
            <label class="list-group-item d-flex gap-2 align-items-start small<?= $c['bloqueo'] ? ' text-muted' : '' ?>">
              <input class="form-check-input mt-1" type="radio" name="pago_id" value="<?= (int) $c['id'] ?>" <?= $c['bloqueo'] ? 'disabled' : '' ?>>
              <span>#<?= (int) $c['id'] ?> · <strong><?= $wh($c['articulo']) ?></strong> · $<?= number_format((float) $c['monto'], 2) ?> · <?= $c['metodo_pago'] === 'stripe' ? 'tarjeta' : 'transferencia' ?> · <?= $wh($c['estado']) ?> · <?= $wh(date('d/m/Y', strtotime($c['created_at']))) ?>
                <?= $wCoincide ? '<span class="badge bg-info text-dark ms-1">coincide con lo que dijo</span>' : '' ?>
                <?= $c['bloqueo'] ? '<div class="text-danger">No se puede asignar: ' . $wh($c['bloqueo']) . '</div>' : '' ?></span>
            </label>
          <?php endforeach; ?>
          </div>
          <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="origen" value="1" id="vseOrigen<?= (int) $r['id'] ?>" checked><label class="form-check-label small" for="vseOrigen<?= (int) $r['id'] ?>">Registrar también a la persona como referida del promotor (si aún no es referida de nadie)</label></div>
        <?php endif; ?>
        <div class="row g-2 align-items-end">
          <div class="col-md"><label class="form-label small" for="vseResp<?= (int) $r['id'] ?>">Nota para el promotor (obligatoria si rechazas)</label><input class="form-control form-control-sm" id="vseResp<?= (int) $r['id'] ?>" name="respuesta" maxlength="500"></div>
          <div class="col-md-auto d-flex gap-2">
            <?php if (array_filter($wCand, fn($c) => !$c['bloqueo'])): ?><button class="btn btn-sm btn-success" name="decision" value="aprobar" onclick="var f=this.form;if(!f.querySelector('[name=pago_id]:checked')){alert('Elige la compra que corresponde.');return false;}return confirm('¿Asignar esta compra al promotor y generar su comisión?')">Aprobar y generar comisión</button><?php endif; ?>
            <button class="btn btn-sm btn-outline-danger" name="decision" value="rechazar" onclick="if(!this.form.respuesta.value.trim()){alert('Escribe el motivo del rechazo.');this.form.respuesta.focus();return false;}">Rechazar</button>
          </div>
        </div>
      </form>
      <?php endif; ?>
    <?php endif; ?>
  </div>
  <?php endforeach; ?>
</div></div></div>
