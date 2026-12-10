<?php
// «Mi red» dentro de Promueve y gana (panel/content/comisiones.php): rango y
// avance, patrocinador(a) o «Líder pionero», enlace para invitar, sumar por correo exacto y el
// árbol de 3 niveles. Lógica en backend/red_mercadeo.php.
if (!(int) ($cfg['red_activa'] ?? 0) || !(int) $cfg['activo']) return;
$redInfo = red_rango($conn, $usuarioPerfilId);
$redRango = $redInfo['rango'];
$redMes = $redInfo['mes'];
$redSig = $redInfo['siguiente'];
$redPatro = red_patrocinador_id($conn, $usuarioPerfilId);
$redArbol = red_arbol($conn, $usuarioPerfilId);
// v1.1 (relaciones_v11): el enlace para el equipo es una INVITACIÓN (token, 30 días) que la persona acepta;
// el enlace de referencia (?ref=) queda solo para clientes/origen comercial.
$redV11 = red11_flag($conn, 'relaciones_v11');
$redInvita = $redV11 ? red11_inv_enlace($conn, $usuarioPerfilId) : rtrim(SITE_URL, '/') . '/index.php?action=registro&ref=' . urlencode($promotor['codigo']);
$redEnviadas = $redV11 ? red11_inv_enviadas($conn, $usuarioPerfilId) : [];
$redPct = [1 => 'tu % de venta directa', 2 => rtrim(rtrim(number_format((float) $cfg['nivel2_pct'], 2), '0'), '.') . '%', 3 => rtrim(rtrim(number_format((float) $cfg['nivel3_pct'], 2), '0'), '.') . '%'];
$redOrigen = ['mes' => 'logrado este mes', 'mes_anterior' => 'logrado el mes pasado', 'asignado' => 'asignado por Arjuna', 'base' => 'rango inicial'];
$redBarra = static function (string $etiqueta, float $valor, float $meta, bool $dinero): string {
    if ($meta <= 0) return '';
    $pct = min(100, (int) round($valor / $meta * 100));
    $fmt = static fn($v) => $dinero ? '$' . number_format($v, 0) : (string) (int) $v;
    return '<div class="mb-2"><div class="d-flex justify-content-between small"><span>' . $etiqueta . '</span><span>' . $fmt($valor) . ' / ' . $fmt($meta) . '</span></div>'
        . '<div class="progress" style="height:8px" role="progressbar" aria-valuenow="' . $pct . '" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar ' . ($pct >= 100 ? 'bg-success' : 'bg-warning') . '" style="width:' . $pct . '%"></div></div></div>';
};
?>
<div class="card border-0 shadow-sm mb-4" id="comisionesRed"><div class="card-body">
  <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div><h3 class="h5 mb-1">Mi red</h3><p class="small text-muted mb-0">Ganas por tus ventas y por las de tu equipo hasta 3 niveles, según tu rango. <a href="#comisionesAyuda">¿Cómo funciona?</a></p></div>
    <div class="text-end"><?php $redLogo = red11_rango_logo_url($redRango, '48'); ?><span class="badge bg-dark fs-6 px-3 py-2 d-inline-flex align-items-center gap-2"><?php if ($redLogo): ?><img src="<?= htmlspecialchars($redLogo) ?>" alt="" width="24" height="24" style="border-radius:50%;background:#fff"><?php endif; ?><?= htmlspecialchars($redRango['nombre']) ?></span><div class="small text-muted mt-1"><?= htmlspecialchars($redOrigen[$redInfo['origen']] ?? '') ?> · cobras <?= (int) $redRango['niveles'] ?> nivel<?= (int) $redRango['niveles'] === 1 ? '' : 'es' ?></div></div>
  </div>
  <div class="row g-3">
    <div class="col-lg-6">
      <div class="border rounded-3 p-3 h-100">
        <div class="row text-center g-2 mb-3">
          <div class="col-4"><div class="small text-muted">Mis ventas del mes</div><div class="fw-bold">$<?= number_format($redMes['personales'], 2) ?></div></div>
          <div class="col-4"><div class="small text-muted">Ventas del grupo</div><div class="fw-bold">$<?= number_format($redMes['grupo'], 2) ?></div></div>
          <div class="col-4"><div class="small text-muted">Directos activos</div><div class="fw-bold"><?= (int) $redMes['directos_activos'] ?> / <?= (int) $redMes['directos'] ?></div></div>
        </div>
        <?php if ($redSig): ?>
          <div class="small fw-semibold mb-2">Para llegar a <?= htmlspecialchars($redSig['nombre']) ?> (cobras <?= (int) $redSig['niveles'] ?> nivel<?= (int) $redSig['niveles'] === 1 ? '' : 'es' ?>) este mes:</div>
          <?= $redBarra('Mis ventas', $redMes['personales'], (float) $redSig['min_ventas_personales'], true) ?>
          <?= $redBarra('Ventas del grupo', $redMes['grupo'], (float) $redSig['min_ventas_grupo'], true) ?>
          <?= $redBarra('Directos activos (con al menos una venta este mes)', (float) $redMes['directos_activos'], (float) $redSig['min_directos_activos'], false) ?>
        <?php else: ?>
          <div class="small text-success fw-semibold">Estás en el rango más alto. ✨</div>
        <?php endif; ?>
        <div class="small text-muted mt-2">Qué cobras: nivel 1 = <?= $redPct[1] ?> · nivel 2 = <?= $redPct[2] ?> · nivel 3 = <?= $redPct[3] ?> de cada venta real de tu red.</div>
      </div>
    </div>
    <div class="col-lg-6">
      <div class="border rounded-3 p-3 h-100">
        <?php if ($redPatro): ?>
          <div class="small text-muted">Tu patrocinador(a)</div>
          <div class="fw-semibold mb-3"><?= htmlspecialchars(red_nombre_usuario($conn, $redPatro)) ?></div>
        <?php else: ?>
          <div class="mb-3"><div class="h6 fw-bold mb-0">🌱 Líder pionero</div><div class="small text-muted">Iniciaste tu propia red: nadie te patrocina.</div></div>
        <?php endif; ?>
        <label class="form-label small fw-semibold" for="redInvita">Enlace para invitar a tu equipo</label>
        <div class="input-group mb-1" id="redInvitaGrupo"><input id="redInvita" class="form-control" readonly value="<?= htmlspecialchars($redInvita) ?>"><button class="btn btn-dark" type="button" data-copiar-enlace="<?= htmlspecialchars($redInvita) ?>">Copiar</button></div>
        <?php if ($redV11): ?>
        <div class="small text-muted mb-3">Quien abra este enlace verá tu invitación y decide si se une (vigente <?= (int) $cfg['invitacion_dias'] ?> días). <form method="post" data-ajax-form class="d-inline"><?= csrf_field() ?><input type="hidden" name="accion" value="red11_inv_enlace_renovar"><button class="btn btn-link btn-sm p-0 align-baseline">Generar uno nuevo</button></form></div>
        <?php else: ?>
        <p class="small text-muted">Quien se registre con este enlace entra directo a tu red.</p>
        <?php endif; ?>
        <form id="redSumarCorreo" method="post" class="mb-0"><?= csrf_field() ?><input type="hidden" name="accion" value="red_sumar_por_correo">
          <?php if ($redV11): ?>
          <label class="form-label small fw-semibold" for="redCorreo">Invitar por correo</label>
          <div class="input-group"><input type="email" class="form-control" id="redCorreo" name="correo" placeholder="correo exacto con el que se registró" required autocomplete="off"><button class="btn btn-outline-dark">Invitar</button></div>
          <div class="form-text">La persona recibe tu invitación y decide si acepta. Máximo <?= RED_SUMAS_POR_DIA ?> invitaciones en 24 horas.</div>
          <?php else: ?>
          <label class="form-label small fw-semibold" for="redCorreo">¿Se registró sin tu enlace? Súmala con su correo</label>
          <div class="input-group"><input type="email" class="form-control" id="redCorreo" name="correo" placeholder="correo exacto con el que se registró" required autocomplete="off"><button class="btn btn-outline-dark">Sumar</button></div>
          <div class="form-text">Solo funciona con el correo completo y si la persona aún no está en otro equipo. Le llegará un aviso.</div>
          <?php endif; ?>
          <div class="alert small py-2 mt-2 mb-0 d-none" id="redCorreoResultado" role="status" aria-live="polite"></div>
        </form>
        <script>
        // Resultado visible bajo el campo (antes era un aviso de 3 s, genérico): enviada,
        // no existe esa cuenta, ya tiene equipo… (pedido 2026-12-09).
        (function () {
          var f = document.getElementById('redSumarCorreo'), caja = document.getElementById('redCorreoResultado');
          if (!f) return;
          f.addEventListener('submit', function (e) {
            e.preventDefault();
            var boton = f.querySelector('button'), campo = f.querySelector('[name=correo]');
            if (!campo.value.trim()) { campo.focus(); return; }
            boton.disabled = true; var txt = boton.textContent; boton.textContent = 'Enviando…';
            caja.className = 'alert small py-2 mt-2 mb-0 d-none';
            fetch(location.href, { method: 'POST', body: new FormData(f), headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
              .then(function (r) { return r.json(); })
              .then(function (d) {
                caja.textContent = (d.success ? '✓ ' : '✗ ') + (d.mensaje || (d.success ? 'Listo.' : 'No se pudo enviar la invitación.'));
                caja.className = 'alert small py-2 mt-2 mb-0 ' + (d.success ? 'alert-success' : 'alert-danger');
                if (d.success) campo.value = '';
              })
              .catch(function () {
                caja.textContent = '✗ Error de conexión: no sabemos si se envió. Revisa «Invitaciones enviadas» o intenta de nuevo.';
                caja.className = 'alert small py-2 mt-2 mb-0 alert-danger';
              })
              .finally(function () { boton.disabled = false; boton.textContent = txt; });
          });
        })();
        </script>
      </div>
    </div>
  </div>
  <?php if ($redEnviadas): ?>
  <div class="mt-3" id="redInvitacionesEnviadas"><h4 class="h6 mb-2">Invitaciones enviadas</h4>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Persona</th><th>Enviada</th><th>Estado</th><th></th></tr></thead><tbody>
    <?php foreach ($redEnviadas as $inv): ?>
      <tr><td><?= htmlspecialchars((string) $inv['invitado_nombre']) ?></td><td class="small"><?= htmlspecialchars(date('d/m/Y', strtotime((string) $inv['created_at']))) ?></td><td><span class="badge <?= ['pendiente' => 'bg-warning text-dark', 'aceptada' => 'bg-success', 'rechazada' => 'bg-secondary', 'expirada' => 'bg-light text-dark border', 'cancelada' => 'bg-light text-dark border'][$inv['estado']] ?? 'bg-light' ?>"><?= RED11_INV_ESTADOS[$inv['estado']] ?? $inv['estado'] ?></span></td>
        <td class="text-end"><?php if ($inv['estado'] === 'pendiente'): ?><form method="post" data-ajax-form class="d-inline"><?= csrf_field() ?><input type="hidden" name="accion" value="red11_inv_cancelar"><input type="hidden" name="invitacion_id" value="<?= (int) $inv['id'] ?>"><button class="btn btn-outline-secondary btn-sm">Cancelar</button></form><?php endif; ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  </div>
  <?php endif; ?>
  <div id="redEquipo">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-4 mb-2">
    <h4 class="h6 mb-0">Tu equipo <span class="text-muted fw-normal">(<?= (int) $redMes['red_total'] ?> persona<?= (int) $redMes['red_total'] === 1 ? '' : 's' ?> en 3 niveles)</span></h4>
    <?php if ($redArbol): ?><button type="button" class="btn btn-sm btn-dark" data-red-ampliado><i class="bi bi-arrows-fullscreen"></i> Ver árbol ampliado</button><?php endif; ?>
  </div>
  <?php if ($redArbol): ?>
    <div class="small"><?= red_arbol_html($redArbol, true) ?></div>
    <?php include __DIR__ . '/_comisiones_red_detalle.php'; ?>
  <?php else: ?>
    <p class="text-muted small mb-0">Aún no tienes personas en tu red. Comparte tu enlace de invitación para empezar.</p>
  <?php endif; ?>
  </div>
</div></div>
