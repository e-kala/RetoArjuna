<?php
// «¿Te compraron sin tu enlace?» (pestaña Ganancias de Promueve y gana, 2026-12-09).
// El promotor(a) pide que se le asigne una compra hecha sin su enlace; un admin
// la revisa en Admin → Comisiones. Lógica en backend/red_ventas_sin_enlace.php.
$vseH = static fn($t) => htmlspecialchars((string) $t, ENT_QUOTES);
$vseLista = red3_vse_de_promotor($conn, $usuarioPerfilId);
$vseArticulos = red3_vse_articulos($conn);
$vseEstados = ['pendiente' => ['En revisión', 'bg-warning text-dark'], 'aprobada' => ['Aprobada', 'bg-success'], 'rechazada' => ['No aprobada', 'bg-secondary']];
?>
<div class="card border-0 shadow-sm mb-4" id="pygVentaSinEnlace"><div class="card-body">
  <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
    <div><h3 class="h5 mb-1">¿Te compraron sin tu enlace?</h3>
      <p class="small text-muted mb-0">Si compartiste tu enlace y la persona compró sin usarlo (desde otro celular, entrando directo a la página…), pide que te asignemos la venta. El equipo revisa la compra y, si procede, se te acredita la comisión.</p></div>
    <button class="btn btn-outline-dark btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#vseFormCaja" aria-expanded="false" aria-controls="vseFormCaja">Solicitar una venta</button>
  </div>
  <div class="collapse" id="vseFormCaja">
    <form method="post" class="row g-3 mt-1" id="vseForm" novalidate><?= csrf_field() ?><input type="hidden" name="accion" value="red3_vse_solicitar">
      <div class="col-md-6"><label class="form-label small fw-semibold" for="vseCorreo">Correo con el que compró *</label><input class="form-control" type="email" id="vseCorreo" name="correo" required maxlength="190" autocomplete="off"></div>
      <div class="col-md-6"><label class="form-label small fw-semibold" for="vseArticulo">¿Qué compró?</label><select class="form-select" id="vseArticulo" name="articulo"><option value="">No estoy seguro(a)</option><?php foreach ($vseArticulos as $v => $n): ?><option value="<?= $vseH($v) ?>"><?= $vseH($n) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-4"><label class="form-label small fw-semibold" for="vseFecha">¿Cuándo, más o menos?</label><input class="form-control" type="date" id="vseFecha" name="fecha" max="<?= date('Y-m-d') ?>"></div>
      <div class="col-md-8"><label class="form-label small fw-semibold" for="vseExplicacion">¿Cómo le compartiste tu enlace o cómo te contactó? *</label><textarea class="form-control" id="vseExplicacion" name="explicacion" rows="2" required minlength="15" maxlength="1000" placeholder="Ej.: le mandé mi enlace por WhatsApp el lunes y me dijo que pagó desde la compu de su hija"></textarea></div>
      <div class="col-12"><div class="alert alert-danger d-none mb-2" id="vseError" role="alert"></div><button class="btn btn-dark" id="vseEnviar">Enviar solicitud</button>
        <span class="small text-muted ms-2">Por privacidad no te mostramos las compras de la persona; el equipo las revisa.</span></div>
    </form>
  </div>
  <?php if ($vseLista): ?>
  <h4 class="h6 mt-4">Tus solicitudes</h4>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Persona</th><th>Compra</th><th>Enviada</th><th>Estado</th></tr></thead><tbody>
  <?php foreach ($vseLista as $r): [$vseTxt, $vseCls] = $vseEstados[$r['estado']] ?? [$r['estado'], 'bg-secondary']; ?>
    <tr><td class="small"><?= $vseH($r['cliente_correo']) ?></td>
      <td class="small"><?= $vseH(red3_vse_articulo_nombre($conn, $r['articulo']) ?? '—') ?></td>
      <td class="small text-nowrap"><?= $vseH(date('d/m/Y', strtotime((string) $r['created_at']))) ?></td>
      <td><span class="badge <?= $vseCls ?>"><?= $vseTxt ?></span>
        <?php if ($r['estado'] === 'aprobada' && $r['comision_monto'] !== null): ?><div class="small">Comisión: $<?= number_format((float) $r['comision_monto'], 2) ?></div><?php endif; ?>
        <?php if ($r['estado'] === 'rechazada' && $r['respuesta']): ?><div class="small text-muted"><?= $vseH($r['respuesta']) ?></div><?php endif; ?></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
</div></div>
<script>
(function (iniciar) {
  if (document.readyState !== 'loading') iniciar(); else document.addEventListener('DOMContentLoaded', iniciar);
})(function () {
  var form = document.getElementById('vseForm');
  if (!form) return;
  var caja = document.getElementById('vseError'), boton = document.getElementById('vseEnviar');
  function url() { return location.pathname + location.search.replace(/([?&])action=[^&]*/, '$1action=comisiones'); }
  function error(msg) { boton.disabled = false; caja.textContent = msg; caja.classList.remove('d-none'); caja.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    caja.classList.add('d-none');
    if (!form.checkValidity()) {
      form.classList.add('was-validated');
      var malo = form.querySelector(':invalid'); if (malo) malo.focus();
      error('Revisa los campos marcados: los que tienen * son obligatorios.');
      return;
    }
    boton.disabled = true;
    fetch(url(), { method: 'POST', body: new FormData(form), headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (j && j.success) { location.href = url() + '#pyg-ganancias'; location.reload(); return; }
        error((j && j.mensaje) || 'No se pudo enviar. Intenta de nuevo.');
      })
      .catch(function () { error('No se pudo enviar. Revisa tu conexión e intenta de nuevo.'); });
  });
});
</script>
