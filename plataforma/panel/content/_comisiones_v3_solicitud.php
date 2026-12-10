<?php
// «Solicitar unirme al programa» (paso 2 de Promueve y gana con roles v3,
// decisión del 2026-12-09). Lo incluye _comisiones_v3_pagina.php para quien
// aún no es promotor(a) activo(a). Activación inmediata al enviarlo
// (red3_solicitud_enviar en backend/red_v3.php). Datos bancarios opcionales.
$solH = static fn($t) => htmlspecialchars((string) $t, ENT_QUOTES);
$s = $conn->prepare('SELECT telefono, username_cache FROM usuarios_perfil WHERE id=?');
$s->bind_param('i', $usuarioPerfilId);
$s->execute();
$solPerfil = $s->get_result()->fetch_assoc() ?: [];
$s->close();
$solTel = preg_replace('/\D+/', '', (string) ($solPerfil['telefono'] ?? ''));
if (strlen($solTel) === 12 && str_starts_with($solTel, '52')) $solTel = substr($solTel, 2);
// Si un(a) promotor(a) lo registró desde su cuenta: datos prellenados y se une a su equipo.
$solReg = red3_registro_de($conn, $usuarioPerfilId);
$solRegNombre = $solReg ? red_nombre_usuario($conn, (int) $solReg['promotor_usuario_id']) : '';
$solRegProm = $solReg ? red11_promotor_por_usuario($conn, (int) $solReg['promotor_usuario_id']) : null;
$solEnEquipo = red_patrocinador_id($conn, $usuarioPerfilId, true) !== null;
$solInvitoFijo = ($solReg && !$solEnEquipo && red3_promotor_activo($solRegProm)) ? (string) $solRegProm['codigo'] : '';
// Ya aceptó una invitación (o lo sumaron a un equipo): no tiene que «solicitar»
// unirse; el formulario se muestra directo (sin los beneficios), sin el
// botón «Solicitar unirme al programa» ni «Volver a beneficios» (pedido 2026-12-09).
$solDirecto = $solEnEquipo;
// Botón final: «Enviar y unirme al equipo de [nombre]» si ya sabemos de qué equipo es (pedido 2026-12-09).
$solEquipoDe = $solEnEquipo ? red_nombre_usuario($conn, (int) red_patrocinador_id($conn, $usuarioPerfilId, true)) : ($solInvitoFijo !== '' ? $solRegNombre : '');
?>
<div class="card border-0 shadow-sm mb-4<?= $solDirecto ? '' : ' d-none' ?>" id="comisionesSolicitud"<?= $solDirecto ? ' data-directo="1"' : (($solReg && $solReg['tipo'] === 'promotor') ? ' data-auto="1"' : '') ?>><div class="card-body">
  <?php if ($solReg): ?><div class="alert alert-info small" id="solRegistradoPor"><?= $solReg['tipo'] === 'promotor'
      ? '<strong>' . $solH($solRegNombre) . '</strong> te sumó a su equipo como promotor(a). Revisa tus datos, acepta el compromiso y los términos, y quedas activo(a).'
      : 'Tu cuenta la creó <strong>' . $solH($solRegNombre) . '</strong>. Ya llenamos los datos que nos diste; al unirte, formarás parte de su equipo.' ?></div><?php endif; ?>
  <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
    <div><h3 class="h5 mb-1"><?= $solDirecto ? 'Completa tu registro como promotor(a)' : 'Solicitar unirme al programa' ?></h3>
      <p class="small text-muted mb-0"><?= $solDirecto ? 'Ya formas parte de un equipo, así que no necesitas solicitarlo: llena tus datos y acepta los términos.' : 'Completa tu registro.' ?> Tu cuenta de promotor(a) se activa en cuanto lo envíes. Los campos con * son obligatorios.</p></div>
    <?php if (!$solDirecto): ?><button type="button" class="btn btn-sm btn-outline-secondary" data-pyg-beneficios>← Volver a beneficios</button><?php endif; ?>
  </div>
  <form method="post" class="row g-3 mt-1" id="solicitudForm" novalidate><?= csrf_field() ?><input type="hidden" name="accion" value="red3_solicitud">
    <h4 class="h6 mb-0 col-12">Tus datos</h4>
    <div class="col-md-6"><label class="form-label small fw-semibold" for="solNombre">Nombre completo *</label><input class="form-control" id="solNombre" name="nombre" required minlength="3" maxlength="150" autocomplete="name" value="<?= $solH($solReg['nombre'] ?? '') ?>"></div>
    <div class="col-md-6"><label class="form-label small fw-semibold" for="solWa">WhatsApp *</label><div class="input-group"><span class="input-group-text">+52</span><input class="form-control" id="solWa" name="whatsapp" required inputmode="tel" maxlength="20" placeholder="10 dígitos" value="<?= $solH($solTel) ?>" autocomplete="tel-national"></div><div class="form-text">Si no es de México, escríbelo con su lada internacional.</div></div>
    <div class="col-md-6"><label class="form-label small fw-semibold" for="solCiudad">Ciudad *</label><input class="form-control" id="solCiudad" name="ciudad" required maxlength="100" autocomplete="address-level2" value="<?= $solH($solReg['ciudad'] ?? '') ?>"></div>
    <div class="col-md-6"><label class="form-label small fw-semibold" for="solEstado">Estado *</label><input class="form-control" id="solEstado" name="estado_region" required maxlength="100" autocomplete="address-level1" value="<?= $solH($solReg['estado_region'] ?? '') ?>"></div>
    <div class="col-12"><label class="form-label small fw-semibold" for="solMotivo">¿Por qué quieres unirte a Promueve y gana? *</label><textarea class="form-control" id="solMotivo" name="motivo" rows="3" required minlength="20" maxlength="2000" placeholder="Cuéntanos qué te motiva a compartir Arjuna y cómo piensas hacerlo."></textarea></div>
    <?php if ($solEnEquipo): ?>
    <div class="col-12 small text-muted">Ya formas parte del equipo de <?= $solH(red_nombre_usuario($conn, (int) red_patrocinador_id($conn, $usuarioPerfilId, true))) ?>.</div>
    <?php elseif ($solInvitoFijo !== ''): ?>
    <div class="col-12"><label class="form-label small fw-semibold" for="solInvito">¿Quién te invitó?</label><input class="form-control" id="solInvito" name="invito" value="<?= $solH($solInvitoFijo) ?>" readonly><div class="form-text">Te registró <?= $solH($solRegNombre) ?>: te unirás a su equipo.</div></div>
    <?php else: ?>
    <div class="col-12"><label class="form-label small fw-semibold" for="solInvito">¿Quién te invitó? <span class="text-muted fw-normal">(opcional)</span></label><input class="form-control" id="solInvito" name="invito" maxlength="190" placeholder="Correo, usuario o código del promotor(a)"><div class="form-text">Si alguien te invitó, te unirás a su equipo (si no tenías ya su invitación, esa persona deberá aceptarte).<?php if ($solDef = red3_equipo_default($conn)): ?> Si lo dejas vacío, te unirás al equipo de <?= $solH(red_nombre_usuario($conn, $solDef)) ?>.<?php endif; ?></div></div>
    <?php endif; ?>

    <div class="col-12"><button class="btn btn-link p-0 small text-decoration-none" type="button" data-bs-toggle="collapse" data-bs-target="#solBanco" aria-expanded="false">+ Datos bancarios para recibir tus pagos (opcional, puedes agregarlos después)</button></div>
    <div class="collapse col-12" id="solBanco"><div class="row g-3">
      <div class="col-md-4"><label class="form-label small fw-semibold" for="solTitular">Titular de la cuenta</label><input class="form-control" id="solTitular" name="titular" maxlength="180"></div>
      <div class="col-md-4"><label class="form-label small fw-semibold" for="solBancoNombre">Banco</label><input class="form-control" id="solBancoNombre" name="banco" maxlength="120"></div>
      <div class="col-md-4"><label class="form-label small fw-semibold" for="solClabe">CLABE de 18 dígitos</label><input class="form-control" id="solClabe" name="clabe" inputmode="numeric" maxlength="23"></div>
      <div class="col-12 form-text mt-1">Se guardan cifrados. Solo son obligatorios cuando solicites tu primer pago.</div>
    </div></div>

    <h4 class="h6 mb-0 col-12 mt-4">Compromiso y condiciones</h4>
    <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="compromiso" value="1" id="solCompromiso" required><label class="form-check-label small" for="solCompromiso"><?= $solH(RED3_COMPROMISO) ?> *</label></div></div>
    <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="mayor_edad" value="1" id="solEdad" required><label class="form-check-label small" for="solEdad">Declaro ser mayor de 18 años. *</label></div></div>
    <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="contacto_whatsapp" value="1" id="solContacto" checked><label class="form-check-label small" for="solContacto">Autorizo que Academia Arjuna y los promotores certificados me contacten por WhatsApp para mi orientación y acompañamiento.</label></div></div>
    <div class="col-12">
      <div class="border rounded-3 p-3 small bg-light mb-2" style="white-space:pre-line;max-height:220px;overflow:auto" tabindex="0" aria-label="Términos y condiciones del programa"><?= $solH(red11_terminos_texto($cfg)) ?></div>
      <div class="form-check"><input class="form-check-input" type="checkbox" name="acepto" value="1" id="solAcepto" required><label class="form-check-label small" for="solAcepto">Leí y acepto los términos y condiciones del programa de promotores (versión <?= $solH($cfg['terminos_version'] ?? '') ?>). *</label></div>
    </div>
    <div class="col-12"><div class="alert alert-danger d-none mb-2" id="solError" role="alert"></div><button class="btn btn-dark" id="solEnviar"><?= $solEquipoDe !== '' ? 'Enviar y unirme al equipo de ' . $solH($solEquipoDe) : 'Enviar y unirme al programa' ?></button></div>
  </form>
</div></div>
<script>
(function (iniciar) {
  if (document.readyState !== 'loading') iniciar(); else document.addEventListener('DOMContentLoaded', iniciar);
})(function () {
  var ben = document.getElementById('comisionesConoce'), sol = document.getElementById('comisionesSolicitud');
  if (!sol) return;
  var directo = sol.dataset.directo === '1';
  if (directo) {
    // Sin botón «Solicitar»: el formulario ya está a la vista bajo los beneficios.
    document.querySelectorAll('#comisionesConoce [data-pyg-solicitar]').forEach(function (b) { b.remove(); });
  }
  function verSolicitud(desplazar) {
    if (ben && !directo) ben.classList.add('d-none');
    sol.classList.remove('d-none');
    history.replaceState(history.state, '', '#pyg-solicitud');
    if (desplazar) sol.scrollIntoView({ behavior: 'smooth', block: 'start' });
    var n = document.getElementById('solNombre'); if (n) n.focus({ preventScroll: true });
  }
  function verBeneficios() {
    sol.classList.add('d-none');
    if (ben) ben.classList.remove('d-none');
    history.replaceState(history.state, '', location.pathname + location.search);
  }
  document.querySelectorAll('[data-pyg-solicitar]').forEach(function (b) { b.addEventListener('click', function () { verSolicitud(true); }); });
  document.querySelectorAll('[data-pyg-beneficios]').forEach(function (b) { b.addEventListener('click', verBeneficios); });
  if (location.hash === '#pyg-solicitud' || sol.dataset.auto === '1') verSolicitud(directo);

  // Envío sin recargar: si falta algo, el mensaje aparece aquí y no se pierde lo escrito.
  var form = document.getElementById('solicitudForm'), caja = document.getElementById('solError'), boton = document.getElementById('solEnviar');
  function error(msg) { caja.textContent = msg; caja.classList.remove('d-none'); caja.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    caja.classList.add('d-none');
    if (!form.checkValidity()) {
      var malo = form.querySelector(':invalid');
      form.classList.add('was-validated');
      if (malo) malo.focus();
      error('Revisa los campos marcados: los que tienen * son obligatorios.');
      return;
    }
    boton.disabled = true;
    fetch(form.getAttribute('action') || location.pathname + location.search, { method: 'POST', body: new FormData(form), headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        // A «Mi formación», donde arranca el primer tutorial pendiente (pedido 2026-12-09).
        if (j && j.success) { var u = new URL(location.href); u.searchParams.set('action', 'comisiones'); u.searchParams.set('formacion', 'iniciar'); u.hash = 'pyg-formacion'; location.href = u.toString(); return; }
        boton.disabled = false;
        error((j && j.mensaje) || 'No se pudo enviar tu registro. Intenta de nuevo.');
      })
      .catch(function () { boton.disabled = false; error('No se pudo enviar tu registro. Revisa tu conexión e intenta de nuevo.'); });
  });
});
</script>
