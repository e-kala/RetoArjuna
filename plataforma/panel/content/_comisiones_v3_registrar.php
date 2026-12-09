<?php
// «Registrar a una persona» (pestaña Mi red de Promueve y gana, 2026-12-09).
// El promotor(a) activo(a) crea la cuenta de alguien como consumidor(a) (queda
// en su cartera) o como promotor(a) (además entra a su equipo y acepta términos
// al entrar). Lógica en red3_registrar_persona (backend/red_v3.php).
$regH = static fn($t) => htmlspecialchars((string) $t, ENT_QUOTES);
$regLista = red3_registrados_por($conn, $usuarioPerfilId);
?>
<div class="card border-0 shadow-sm mb-4" id="pygRegistrar"><div class="card-body">
  <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
    <div><h3 class="h5 mb-1">Registrar a una persona</h3>
      <p class="small text-muted mb-0">Crea la Cuenta Arjuna de alguien que te pidió ayuda para registrarse. Le llegará un correo para crear su contraseña. Sus compras elegibles te generan comisión.</p></div>
    <button class="btn btn-dark btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#regFormCaja" aria-expanded="false" aria-controls="regFormCaja">+ Registrar persona</button>
  </div>
  <div class="collapse" id="regFormCaja">
    <form method="post" class="row g-3 mt-1" id="registrarForm" novalidate><?= csrf_field() ?><input type="hidden" name="accion" value="red3_registrar_persona">
      <div class="col-md-6"><label class="form-label small fw-semibold" for="regNombre">Nombre completo *</label><input class="form-control" id="regNombre" name="nombre" required minlength="3" maxlength="150" autocomplete="off"></div>
      <div class="col-md-6"><label class="form-label small fw-semibold" for="regCorreo">Correo *</label><input class="form-control" type="email" id="regCorreo" name="correo" required maxlength="190" autocomplete="off"><div class="form-text">Ahí le llega el enlace para crear su contraseña.</div></div>
      <div class="col-md-4"><label class="form-label small fw-semibold" for="regWa">WhatsApp *</label><div class="input-group"><span class="input-group-text">+52</span><input class="form-control" id="regWa" name="whatsapp" required inputmode="tel" maxlength="20" placeholder="10 dígitos" autocomplete="off"></div></div>
      <div class="col-md-4"><label class="form-label small fw-semibold" for="regCiudad">Ciudad</label><input class="form-control" id="regCiudad" name="ciudad" maxlength="100" autocomplete="off"></div>
      <div class="col-md-4"><label class="form-label small fw-semibold" for="regEstado">Estado</label><input class="form-control" id="regEstado" name="estado_region" maxlength="100" autocomplete="off"></div>
      <div class="col-12"><span class="form-label small fw-semibold d-block">¿Cómo la registras? *</span>
        <div class="row g-2">
          <div class="col-md-6"><label class="border rounded-3 p-3 d-flex gap-2 h-100" for="regTipoConsumidor" style="cursor:pointer"><input class="form-check-input mt-1" type="radio" name="tipo" value="consumidor" id="regTipoConsumidor" required>
            <span><strong class="d-block">Consumidor(a)</strong><span class="small text-muted">Queda en tu cartera: sus compras elegibles te generan comisión. Si después quiere ser promotor(a), su registro sale prellenado y se une a tu equipo.</span></span></label></div>
          <div class="col-md-6"><label class="border rounded-3 p-3 d-flex gap-2 h-100" for="regTipoPromotor" style="cursor:pointer"><input class="form-check-input mt-1" type="radio" name="tipo" value="promotor" id="regTipoPromotor" required>
            <span><strong class="d-block">Promotor(a)</strong><span class="small text-muted">Además entra de inmediato a tu equipo. Al abrir Promueve y gana verá su registro prellenado y solo tendrá que aceptar el compromiso y los términos para activarse.</span></span></label></div>
        </div></div>
      <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="autorizo" value="1" id="regAutorizo" required><label class="form-check-label small" for="regAutorizo">La persona me pidió o autorizó registrarla con estos datos. *</label></div></div>
      <div class="col-12"><div class="alert alert-danger d-none mb-2" id="regError" role="alert"></div><button class="btn btn-dark" id="regEnviar">Registrar y enviarle el correo</button></div>
    </form>
  </div>
  <?php if ($regLista): ?>
  <h4 class="h6 mt-4">Personas que registraste</h4>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Persona</th><th>Como</th><th>Desde</th><th>Estado</th><th></th></tr></thead><tbody>
  <?php foreach ($regLista as $r):
      $activo = $r['tipo'] === 'promotor' && $r['estado_promotor'] === 'activo' && $r['terminos_version'] !== null;
      $estado = !(int) $r['entro'] ? '<span class="badge bg-warning text-dark">Aún no crea su contraseña</span>'
          : ($r['tipo'] === 'promotor' ? ($activo ? '<span class="badge bg-success">Promotor(a) activo(a)</span>' : '<span class="badge bg-light text-dark border">Falta aceptar términos</span>') : '<span class="badge bg-success">Ya entró</span>'); ?>
    <tr><td><?= $regH($r['nombre']) ?><div class="small text-muted"><?= $regH($r['correo']) ?></div></td>
      <td class="small"><?= $r['tipo'] === 'promotor' ? 'Promotor(a)' : 'Consumidor(a)' ?></td>
      <td class="small text-nowrap"><?= $regH(date('d/m/Y', strtotime((string) $r['created_at']))) ?></td>
      <td><?= $estado ?></td>
      <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-success" href="https://wa.me/<?= $regH($r['whatsapp']) ?>" target="_blank" rel="noopener">WhatsApp</a>
        <?php if (!(int) $r['entro']): ?><form method="post" class="d-inline" data-reg-reenviar><?= csrf_field() ?><input type="hidden" name="accion" value="red3_registro_reenviar"><input type="hidden" name="registro_id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm btn-outline-secondary">Reenviar correo</button></form><?php endif; ?></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
</div></div>
<script>
(function (iniciar) {
  if (document.readyState !== 'loading') iniciar(); else document.addEventListener('DOMContentLoaded', iniciar);
})(function () {
  var form = document.getElementById('registrarForm');
  if (!form) return;
  var caja = document.getElementById('regError'), boton = document.getElementById('regEnviar');
  function url() { return location.pathname + location.search.replace(/([?&])action=[^&]*/, '$1action=comisiones'); }
  function enviar(f, alFallar) {
    return fetch(url(), { method: 'POST', body: new FormData(f), headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (j && j.success) { location.href = url() + '#pyg-red'; location.reload(); return; }
        alFallar((j && j.mensaje) || 'No se pudo completar. Intenta de nuevo.');
      })
      .catch(function () { alFallar('No se pudo completar. Revisa tu conexión e intenta de nuevo.'); });
  }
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
    enviar(form, error);
  });
  document.querySelectorAll('[data-reg-reenviar]').forEach(function (f) {
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      var b = f.querySelector('button'); b.disabled = true;
      enviar(f, function (msg) { b.disabled = false; alert(msg); });
    });
  });
});
</script>
