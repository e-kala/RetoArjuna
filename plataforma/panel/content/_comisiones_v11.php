<?php
// Red Arjuna v1.1.1 en «Promueve y gana» (incluido por content/comisiones.php):
// términos del promotor, invitaciones recibidas, cartera de clientes (origen
// comercial) y descuentos/becas. Cada bloque depende de su interruptor
// (backend/red_relaciones.php); con todo apagado no imprime nada.
$v11Rel = red11_flag($conn, 'relaciones_v11');
$v11Desc = red11_flag($conn, 'descuentos_promotor');
$v11H = static fn($t) => htmlspecialchars((string) $t, ENT_QUOTES);
$v11Recibidas = ($v11Rel && (int) ($cfg['red_activa'] ?? 0)) ? red11_inv_recibidas($conn, $usuarioPerfilId) : [];
?>
<?php pyg_corte('terminos'); if (($v11Rel || red3_on($conn)) && $promotor['estado'] === 'invitado'): ?>
<div class="card border-0 shadow-sm mb-4 border-start border-4 border-warning" id="comisionesTerminos"><div class="card-body">
  <h3 class="h5 mb-1">Activa tu cuenta de promotor(a)</h3>
  <p class="small text-muted">Puedes recomendar Arjuna con tu enlace como referente voluntario(a). Para recibir comisiones, lee y acepta los términos del programa (versión <?= $v11H($cfg['terminos_version']) ?>).</p>
  <div class="border rounded-3 p-3 small bg-light mb-3" style="white-space:pre-line;max-height:240px;overflow:auto"><?= $v11H(red11_terminos_texto($cfg)) ?></div>
  <form method="post" data-ajax-form class="d-flex flex-wrap gap-3 align-items-center"><?= csrf_field() ?><input type="hidden" name="accion" value="red11_aceptar_terminos">
    <div class="form-check mb-0"><input class="form-check-input" type="checkbox" name="acepto" value="1" id="v11Acepto" required><label class="form-check-label" for="v11Acepto">Leí y acepto los términos del programa de promotores</label></div>
    <button class="btn btn-dark">Activar mi cuenta</button>
  </form>
</div></div>
<?php elseif (in_array($promotor['estado'], ['suspendido', 'retirado', 'bloqueado'], true)): ?>
<div class="alert alert-secondary" id="comisionesEstadoCuenta">Tu cuenta de promotor(a) está <strong><?= $promotor['estado'] === 'retirado' ? 'retirada' : 'suspendida' ?></strong>: por ahora no genera comisiones nuevas. Tu historial y lo ya devengado se conservan. Si tienes dudas, escríbenos.</div>
<?php endif; ?>

<?php pyg_corte('invitaciones'); if ($v11Recibidas): ?>
<div class="card border-0 shadow-sm mb-4" id="redInvitaciones"><div class="card-body">
  <h3 class="h5 mb-1">Invitaciones a un equipo</h3>
  <p class="small text-muted">Unirte a un equipo es opcional: no cambia tus compras ni tu acceso. Puedes aceptar una sola.</p>
  <?php foreach ($v11Recibidas as $inv): ?>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 border rounded-3 p-2 mb-2">
      <div><strong><?= $v11H($inv['patrocinador_nombre']) ?></strong> te invitó a su equipo de promotores.<div class="small text-muted">Vigente hasta el <?= $v11H(date('d/m/Y', strtotime((string) $inv['expira_at']))) ?></div></div>
      <div class="d-flex gap-2">
        <form method="post" data-ajax-form><?= csrf_field() ?><input type="hidden" name="accion" value="red11_inv_responder"><input type="hidden" name="invitacion_id" value="<?= (int) $inv['id'] ?>"><input type="hidden" name="respuesta" value="aceptar"><button class="btn btn-dark btn-sm">Aceptar</button></form>
        <form method="post" data-ajax-form><?= csrf_field() ?><input type="hidden" name="accion" value="red11_inv_responder"><input type="hidden" name="invitacion_id" value="<?= (int) $inv['id'] ?>"><input type="hidden" name="respuesta" value="rechazar"><button class="btn btn-outline-secondary btn-sm">No, gracias</button></form>
      </div>
    </div>
  <?php endforeach; ?>
</div></div>
<?php endif; ?>

<?php pyg_corte('cartera'); if ($v11Rel): $v11Cartera = red11_cartera($conn, $usuarioPerfilId);
    // Seguimiento (pedido 2026-12-10): quién pagó, quién empezó a pagar y no terminó, quién está inscrito sin pago.
    $v11Seg = []; try { $v11Seg = red11_cartera_seguimiento($conn, array_column($v11Cartera, 'usuario_id')); } catch (Throwable $e) {}
    $v11Estado = static function (array $items): string {
        $tipos = array_column($items, 'tipo');
        if (array_intersect(['pendiente', 'revision'], $tipos)) return 'pendiente';
        if (in_array('pagado', $tipos, true)) return 'pagado';
        if (in_array('inscrito', $tipos, true)) return 'inscrito';
        return 'sin';
    };
    $v11EstTxt = ['pendiente' => ['Pago pendiente', 'bg-warning text-dark'], 'pagado' => ['Pagó', 'bg-success'], 'inscrito' => ['Inscrito(a)', 'bg-info text-dark'], 'sin' => ['Sin compras', 'bg-light text-dark border']];
    $v11Cuenta = array_fill_keys(array_keys($v11EstTxt), 0);
    foreach ($v11Cartera as $i => $c) { $v11Cartera[$i]['_est'] = $v11Estado($v11Seg[(int) $c['usuario_id']] ?? []); $v11Cuenta[$v11Cartera[$i]['_est']]++; }
    $v11ItemCls = ['pagado' => 'text-success', 'pendiente' => 'text-warning-emphasis', 'revision' => 'text-warning-emphasis', 'inscrito' => 'text-info-emphasis', 'vencida' => 'text-muted', 'membresia' => 'text-muted'];
    $v11ItemIco = ['pagado' => 'bi-check-circle-fill', 'pendiente' => 'bi-hourglass-split', 'revision' => 'bi-hourglass-split', 'inscrito' => 'bi-person-check', 'vencida' => 'bi-x-circle', 'membresia' => 'bi-dot'];
?>
<div class="card border-0 shadow-sm mb-4" id="comisionesCartera"><div class="card-body">
  <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
    <div><h3 class="h5 mb-1">Mis clientes</h3><p class="small text-muted mb-0">Personas que se registraron o compraron contigo (tu cartera) y en qué va cada una, para que sepas a quién darle seguimiento. Cuando compran sin enlace, la venta es tuya si tu cuenta está activa.</p></div>
    <span class="badge bg-light text-dark border align-self-start"><?= count($v11Cartera) ?> cliente<?= count($v11Cartera) === 1 ? '' : 's' ?></span>
  </div>
  <?php if ($v11Cartera): ?>
  <div class="d-flex flex-wrap gap-2 my-2" role="group" aria-label="Filtrar clientes" id="carteraFiltros">
    <button type="button" class="btn btn-sm btn-dark" data-cartera-filtro="">Todos (<?= count($v11Cartera) ?>)</button>
    <?php foreach ($v11EstTxt as $k => [$txt]): if (!$v11Cuenta[$k]) continue; ?>
      <button type="button" class="btn btn-sm btn-outline-dark" data-cartera-filtro="<?= $k ?>"><?= $v11H($txt) ?> (<?= $v11Cuenta[$k] ?>)</button>
    <?php endforeach; ?>
  </div>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Persona</th><th>Seguimiento</th><th>Desde</th><th>Cómo llegó</th></tr></thead><tbody>
    <?php $v11Fuente = ['enlace' => 'Se registró con tu enlace', 'compra' => 'Compró con tu enlace o código', 'correo' => 'Invitación', 'admin' => 'Asignado por Arjuna', 'migracion' => 'Historial de tu red', 'regalo' => 'Recibió un regalo tuyo', 'registro' => 'Tú la registraste'];
    foreach ($v11Cartera as $c): $correo = (string) $c['email_cache']; $at = strpos($correo, '@'); $mask = $at > 1 ? mb_substr($correo, 0, 2) . '•••' . mb_substr($correo, $at) : '';
        [$estTxt, $estCls] = $v11EstTxt[$c['_est']]; ?>
      <tr data-cartera-estado="<?= $c['_est'] ?>"><td><?= $v11H($c['username_cache']) ?><div class="small text-muted"><?= $v11H($mask) ?></div></td>
        <td class="small"><span class="badge <?= $estCls ?>"><?= $v11H($estTxt) ?></span>
          <?php foreach ($v11Seg[(int) $c['usuario_id']] ?? [] as $it): ?>
            <div class="<?= $v11ItemCls[$it['tipo']] ?? 'text-muted' ?>"><i class="bi <?= $v11ItemIco[$it['tipo']] ?? 'bi-dot' ?>"></i> <?= $v11H($it['texto']) ?> <span class="text-muted">· <?= $v11H(date('d/m/Y', strtotime((string) $it['fecha']))) ?></span></div>
          <?php endforeach; ?></td>
        <td class="small"><?= $v11H(date('d/m/Y', strtotime((string) $c['created_at']))) ?></td>
        <td class="small"><?= $v11H($v11Fuente[$c['fuente']] ?? $c['fuente']) ?><?= $c['estado'] === 'revision' ? ' <span class="badge bg-warning text-dark">en revisión</span>' : '' ?><div class="text-muted"><?= $c['modalidad'] === 'remunerada' ? 'Remunerada' : 'Voluntaria' ?></div></td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
  <p class="small text-muted mt-2 mb-0"><strong>Pago pendiente</strong>: empezó a pagar con tarjeta y no terminó, o mandó una transferencia que Arjuna aún revisa; son a quienes conviene escribirles. No ves montos ni datos de pago.</p>
  <script>
  (function () {
    var caja = document.getElementById('comisionesCartera');
    if (!caja || caja.dataset.listo) return; caja.dataset.listo = '1';
    caja.querySelectorAll('[data-cartera-filtro]').forEach(function (b) {
      b.addEventListener('click', function () {
        caja.querySelectorAll('[data-cartera-filtro]').forEach(function (x) { x.classList.toggle('btn-dark', x === b); x.classList.toggle('btn-outline-dark', x !== b); });
        caja.querySelectorAll('tr[data-cartera-estado]').forEach(function (tr) { tr.hidden = b.dataset.carteraFiltro !== '' && tr.dataset.carteraEstado !== b.dataset.carteraFiltro; });
      });
    });
  })();
  </script>
  <?php else: ?><p class="small text-muted mb-0">Aún no hay clientes en tu cartera. Comparte tu enlace personal.</p><?php endif; ?>
</div></div>
<?php endif; ?>

<?php pyg_corte('descuentos'); if ($v11Desc && $promotor['estado'] === 'activo'):
    $v11Cupo = red11_cupo_becas($conn, (int) $promotor['id']);
    $v11Cupones = red11_cupones_de($conn, (int) $promotor['id']);
    $v11Items = [];
    foreach ($contenidos as $c) {
        if (!in_array($c['tipo'], ['curso', 'evento', 'producto'], true)) continue;
        $c['max'] = red11_descuento_max($conn, $c['tipo'], (int) $c['id']);
        $v11Items[] = $c;
    }
?>
<div class="card border-0 shadow-sm mb-4" id="comisionesDescuentos"><div class="card-body">
  <h3 class="h5 mb-1">Descuentos y becas</h3>
  <p class="small text-muted">Crea un código para un contenido. La venta con tu código cuenta como tuya y tu comisión se calcula sobre lo que la persona realmente paga. Las becas (100%) no generan comisión ni volumen.</p>
  <form method="post" data-ajax-form class="row g-2 align-items-end mb-3"><?= csrf_field() ?><input type="hidden" name="accion" value="red11_cupon_crear">
    <div class="col-md-4"><label class="form-label small fw-semibold" for="v11Contenido">Contenido</label><select class="form-select" name="contenido" id="v11Contenido" required><option value="">Elige…</option><?php foreach ($v11Items as $c): ?><option value="<?= $v11H($c['tipo'] . ':' . (int) $c['id']) ?>" data-max="<?= $v11H($c['max']) ?>"><?= $v11H($c['nombre']) ?> (descuento máx. <?= $v11H(rtrim(rtrim(number_format($c['max'], 2), '0'), '.')) ?>%)</option><?php endforeach; ?></select></div>
    <div class="col-md-2"><label class="form-label small fw-semibold" for="v11Clase">Tipo</label><select class="form-select" name="clase" id="v11Clase"><option value="descuento">Descuento</option><?php if ($v11Cupo['disponibles'] > 0): ?><option value="beca">Beca 100% (te quedan <?= (int) $v11Cupo['disponibles'] ?>)</option><?php endif; ?></select></div>
    <div class="col-6 col-md-1"><label class="form-label small fw-semibold" for="v11Pct">%</label><input class="form-control" type="number" name="porcentaje" id="v11Pct" min="1" max="100" step="1" value="10"></div>
    <div class="col-6 col-md-1"><label class="form-label small fw-semibold" for="v11Usos">Usos</label><input class="form-control" type="number" name="usos" id="v11Usos" min="1" max="<?= (int) $cfg['descuento_promotor_usos_max'] ?>" value="1"></div>
    <div class="col-6 col-md-1"><label class="form-label small fw-semibold" for="v11Dias">Días</label><input class="form-control" type="number" name="dias" id="v11Dias" min="1" max="<?= (int) $cfg['descuento_promotor_dias_max'] ?>" value="7"></div>
    <div class="col-6 col-md-3"><label class="form-label small fw-semibold" for="v11Codigo">Código (opcional)</label><input class="form-control text-uppercase" name="codigo" id="v11Codigo" maxlength="40" placeholder="se genera solo"></div>
    <div class="col-md-9"><label class="form-label small fw-semibold" for="v11Motivo">Motivo / para quién <span class="text-muted fw-normal">(obligatorio en becas)</span></label><input class="form-control" name="motivo" id="v11Motivo" maxlength="255"></div>
    <div class="col-md-3 d-grid"><button class="btn btn-dark">Crear código</button></div>
  </form>
  <?php if ($v11Cupo['cupo'] > 0): ?><p class="small text-muted">Becas autorizadas: <?= (int) $v11Cupo['emitidas'] ?> de <?= (int) $v11Cupo['cupo'] ?> emitidas<?= $v11Cupo['vigencia_hasta'] ? ' · vigentes hasta el ' . $v11H(date('d/m/Y', strtotime((string) $v11Cupo['vigencia_hasta']))) : '' ?>.</p><?php endif; ?>
  <?php if ($v11Cupones): ?>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Código</th><th>Contenido</th><th>Descuento</th><th>Usos</th><th>Vence</th><th></th></tr></thead><tbody>
    <?php foreach ($v11Cupones as $c): $vivo = (int) $c['activo'] && (!$c['fecha_fin'] || strtotime((string) $c['fecha_fin']) > time()); ?>
      <tr><td><code><?= $v11H($c['codigo']) ?></code><?= $c['origen'] === 'beca' ? ' <span class="badge bg-info text-dark">Beca</span>' : '' ?></td><td class="small"><?= $v11H($c['contenido']) ?></td><td><?= $v11H(rtrim(rtrim(number_format((float) $c['valor'], 2), '0'), '.')) ?>%</td><td><?= (int) $c['usos'] ?> / <?= (int) $c['usos_totales'] ?></td><td class="small"><?= $c['fecha_fin'] ? $v11H(date('d/m/Y', strtotime((string) $c['fecha_fin']))) : '—' ?></td>
        <td class="text-end"><?php if ($vivo): ?><form method="post" data-ajax-form class="d-inline"><?= csrf_field() ?><input type="hidden" name="accion" value="red11_cupon_desactivar"><input type="hidden" name="cupon_id" value="<?= (int) $c['id'] ?>"><button class="btn btn-outline-secondary btn-sm">Desactivar</button></form><?php else: ?><span class="small text-muted">Inactivo</span><?php endif; ?></td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
</div></div>
<script>
(function(){const c=document.getElementById('v11Clase'),p=document.getElementById('v11Pct'),u=document.getElementById('v11Usos'),d=document.getElementById('v11Dias'),s=document.getElementById('v11Contenido');if(!c||!p)return;
function sync(){const beca=c.value==='beca';[p,u,d].forEach(e=>{e.disabled=beca});if(beca){p.value=100;u.value=1}else{const o=s.selectedOptions[0];const m=o&&o.dataset.max?parseFloat(o.dataset.max):100;p.max=m;if(parseFloat(p.value)>m)p.value=m}}
c.addEventListener('change',sync);s.addEventListener('change',sync);sync();})();
</script>
<?php endif; ?>
