<?php
// Modal «Fusionar cuentas» (Admin → Usuarios → Opciones). Se abre con
// abrirFusionModal({usuarioId, usuarioLabel}); habla con usuario_fusionar.php.
// Sin recargar: al terminar quita la fila de la cuenta absorbida y re-pinta
// la que se queda.
?>
<div class="modal fade" id="fusionModal" tabindex="-1" aria-labelledby="fusionModalTitulo" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="fusionModalTitulo"><i class="bi bi-intersect"></i> Fusionar cuentas</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <div class="modal-body">
        <p class="small text-muted mb-3">Para cuando una misma persona tiene dos cuentas. Todo lo de una (cursos, eventos, pagos, membresías, avance, foro, regalos, red y comisiones) pasa a la otra, y la cuenta vacía se elimina.</p>
        <div class="mb-3">
          <div class="small fw-bold text-uppercase text-muted mb-1">Cuenta elegida</div>
          <div class="fw-semibold" data-fusion="label-a"></div>
        </div>
        <div class="mb-3">
          <label class="small fw-bold text-uppercase text-muted mb-1" for="fusionBuscar">La otra cuenta</label>
          <input type="search" id="fusionBuscar" class="form-control" placeholder="Busca por correo o usuario (mín. 2 letras)" autocomplete="off">
          <div class="list-group mt-1" data-fusion="resultados"></div>
        </div>
        <div class="d-none" data-fusion="paso2">
          <div class="small fw-bold text-uppercase text-muted mb-1">¿Cuál cuenta se queda?</div>
          <div class="d-flex flex-column gap-1 mb-3" data-fusion="direccion"></div>
          <div data-fusion="previa" class="border rounded-3 p-3 mb-3 bg-light"></div>
          <div class="form-check mb-2">
            <input class="form-check-input" type="checkbox" id="fusionConfirmo">
            <label class="form-check-label small" for="fusionConfirmo" data-fusion="confirmo-texto"></label>
          </div>
        </div>
        <div class="small" data-fusion="msg" role="status"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
        <button type="button" class="btn btn-danger" data-fusion="ejecutar" disabled><i class="bi bi-intersect"></i> Fusionar cuentas</button>
      </div>
    </div>
  </div>
</div>
<script>
window.abrirFusionModal = (function () {
  var el = document.getElementById('fusionModal');
  var $ = function (k) { return el.querySelector('[data-fusion="' + k + '"]'); };
  var csrf = <?= json_encode(csrf_token()) ?>;
  var a = null, b = null, quedaId = null, plan = null, temporizador = null, peticion = 0;
  function esc(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; }
  function etiqueta(c) { return c.usuario + ' — ' + c.correo; }
  function msg(texto, clase) { $('msg').className = 'small ' + (clase || ''); $('msg').textContent = texto || ''; }
  function actualizarBoton() {
    $('ejecutar').disabled = !(plan && !plan.bloqueos.length && document.getElementById('fusionConfirmo').checked);
  }
  function post(datos) {
    var fd = new FormData();
    Object.keys(datos).forEach(function (k) { fd.append(k, datos[k]); });
    fd.append('csrf_token', csrf);
    var u = new URLSearchParams(location.search);
    fd.append('q', u.get('q') || ''); fd.append('tipo', u.get('tipo') || 'todos');
    return fetch('usuario_fusionar.php', { method: 'POST', body: fd }).then(function (r) { return r.json(); });
  }
  function pintarDireccion() {
    $('direccion').innerHTML = [a, b].map(function (c) {
      var otra = c === a ? b : a;
      return '<label class="form-check border rounded-3 p-2 ps-5"><input class="form-check-input" type="radio" name="fusionQueda" value="' + c.id + '"' + (c.id === quedaId ? ' checked' : '') + '>'
        + '<b>' + esc(etiqueta(c)) + '</b><br><span class="small text-muted">se queda; «' + esc(otra.usuario) + '» se elimina' + (c.registrado ? ' · registrada el ' + esc(c.registrado) : '') + '</span></label>';
    }).join('');
  }
  function previsualizar() {
    var queda = quedaId === a.id ? a : b, sale = queda === a ? b : a, mia = ++peticion;
    plan = null; document.getElementById('fusionConfirmo').checked = false; actualizarBoton();
    $('previa').innerHTML = '<span class="text-muted small">Revisando qué se mueve…</span>';
    $('confirmo-texto').textContent = 'Entiendo que la cuenta «' + sale.usuario + '» (' + sale.correo + ') se eliminará y la persona entrará con ' + queda.correo + '. No se puede deshacer.';
    post({ accion: 'previsualizar', origen: sale.id, destino: queda.id }).then(function (d) {
      if (mia !== peticion) return;
      plan = d;
      var h = '';
      if (d.bloqueos.length) h += '<div class="alert alert-danger py-2 small mb-2"><b>No se puede fusionar así:</b><ul class="mb-0">' + d.bloqueos.map(function (t) { return '<li>' + esc(t) + '</li>'; }).join('') + '</ul></div>';
      if (d.avisos.length) h += '<div class="alert alert-warning py-2 small mb-2"><ul class="mb-0 ps-3">' + d.avisos.map(function (t) { return '<li>' + esc(t) + '</li>'; }).join('') + '</ul></div>';
      h += '<div class="small fw-bold mb-1">Pasa de «' + esc(sale.usuario) + '» a «' + esc(queda.usuario) + '»:</div>';
      if (!d.resumen.length && !d.otros) h += '<div class="small text-muted">Esta cuenta no tiene actividad; solo se elimina.</div>';
      else h += '<ul class="small mb-0">' + d.resumen.map(function (r) { return '<li>' + esc(r[0]) + ': <b>' + r[1] + '</b></li>'; }).join('') + (d.otros ? '<li>Otros registros (notificaciones, historial, preferencias): <b>' + d.otros + '</b></li>' : '') + '</ul>';
      h += '<div class="small text-muted mt-2">Si las dos tienen lo mismo (p. ej. inscritas al mismo curso) se conserva el de la cuenta que se queda; del avance de lecciones se guarda lo más avanzado. A la cuenta que se queda se le completan teléfono, foto, Google o contraseña si no los tiene.</div>';
      $('previa').innerHTML = h;
      actualizarBoton();
    }).catch(function () { if (mia === peticion) $('previa').innerHTML = '<span class="text-danger small">No se pudo revisar. Intenta de nuevo.</span>'; });
  }
  document.getElementById('fusionBuscar').addEventListener('input', function () {
    var texto = this.value.trim();
    clearTimeout(temporizador);
    temporizador = setTimeout(function () {
      if (texto.length < 2) { $('resultados').innerHTML = ''; return; }
      fetch('usuario_fusionar.php?buscar=' + encodeURIComponent(texto) + '&excluir=' + a.id).then(function (r) { return r.json(); }).then(function (d) {
        $('resultados').innerHTML = d.cuentas.length ? d.cuentas.map(function (c) {
          return '<button type="button" class="list-group-item list-group-item-action small" data-elegir="' + encodeURIComponent(JSON.stringify({ id: +c.id, usuario: c.username_cache, correo: c.email_cache, registrado: c.registrado })) + '">'
            + '<b>' + esc(c.username_cache) + '</b> — ' + esc(c.email_cache) + ' <span class="text-muted">· ' + esc(c.registrado) + (c.es_prueba == 1 ? ' · prueba' : '') + (c.rol === 'admin' ? ' · admin' : '') + '</span></button>';
        }).join('') : '<div class="list-group-item small text-muted">Sin resultados.</div>';
      }).catch(function () { $('resultados').innerHTML = '<div class="list-group-item small text-danger">No se pudo buscar.</div>'; });
    }, 250);
  });
  el.addEventListener('click', function (e) {
    var bt = e.target.closest('[data-elegir]');
    if (bt) {
      b = JSON.parse(decodeURIComponent(bt.getAttribute('data-elegir')));
      // Por defecto se queda la cuenta más antigua (id menor; suele ser la «original»).
      quedaId = Math.min(a.id, b.id);
      $('resultados').innerHTML = '';
      document.getElementById('fusionBuscar').value = etiqueta(b);
      $('paso2').classList.remove('d-none');
      pintarDireccion();
      previsualizar();
    }
  });
  el.addEventListener('change', function (e) {
    if (e.target.name === 'fusionQueda') { quedaId = +e.target.value; previsualizar(); }
    if (e.target.id === 'fusionConfirmo') actualizarBoton();
  });
  $('ejecutar').addEventListener('click', function () {
    var queda = quedaId === a.id ? a : b, sale = queda === a ? b : a, boton = this;
    boton.disabled = true; boton.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Fusionando…';
    post({ accion: 'fusionar', origen: sale.id, destino: queda.id }).then(function (d) {
      boton.innerHTML = '<i class="bi bi-intersect"></i> Fusionar cuentas';
      if (!d.success) { msg(d.mensaje, 'text-danger'); actualizarBoton(); return; }
      var filaSale = document.getElementById('usuarioFila' + sale.id);
      if (filaSale) filaSale.remove();
      var filaQueda = document.getElementById('usuarioFila' + queda.id);
      if (filaQueda && d.fila_html) filaQueda.outerHTML = d.fila_html;
      bootstrap.Modal.getOrCreateInstance(el).hide();
      if (window.jQuery && jQuery.notify) jQuery.notify(d.mensaje, { className: 'success', autoHide: false });
      else alert(d.mensaje);
    }).catch(function () { boton.innerHTML = '<i class="bi bi-intersect"></i> Fusionar cuentas'; msg('Error de conexión: no se fusionó nada.', 'text-danger'); actualizarBoton(); });
  });
  return function (opts) {
    a = { id: +opts.usuarioId, usuario: opts.usuario, correo: opts.correo, registrado: opts.registrado };
    b = null; plan = null; quedaId = a.id;
    $('label-a').textContent = etiqueta(a);
    document.getElementById('fusionBuscar').value = '';
    $('resultados').innerHTML = ''; $('previa').innerHTML = ''; msg('');
    $('paso2').classList.add('d-none');
    document.getElementById('fusionConfirmo').checked = false; actualizarBoton();
    bootstrap.Modal.getOrCreateInstance(el).show();
    setTimeout(function () { document.getElementById('fusionBuscar').focus(); }, 400);
  };
})();
</script>
