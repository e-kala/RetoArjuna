<?php
// Modal «Editar compra», compartido por pagos.php y pagos_usuario.php. Lo abre
// cualquier botón [data-pago-editar] (ver _pagos_fila.php); habla con pago_editar.php.
// «Corresponde a» es un buscador asíncrono (pago_articulos_buscar.php).
?>
<div class="modal fade" id="pagoEditarModal" tabindex="-1" aria-labelledby="pagoEditarTitulo" aria-hidden="true"><div class="modal-dialog"><form class="modal-content" id="pagoEditarForm">
  <div class="modal-header"><h5 class="modal-title" id="pagoEditarTitulo"><i class="bi bi-pencil-square"></i> Editar compra</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
  <div class="modal-body">
    <?= csrf_field() ?><input type="hidden" name="pago_id">
    <p class="small text-muted mb-3">Para corregir a qué corresponde un pago (por ejemplo, una transferencia registrada con el producto equivocado). <span data-pe="resumen"></span></p>
    <label class="form-label small fw-semibold" for="peArticulo">Corresponde a</label>
    <input type="hidden" id="peArticulo" value="">
    <div class="border rounded-2 px-2 py-1 mb-2 small bg-body-tertiary" data-pe="elegido">—</div>
    <div class="position-relative mb-1">
      <input type="search" class="form-control form-control-sm" id="peBuscar" placeholder="Buscar otro curso, evento o producto…" autocomplete="off" aria-describedby="peBuscarAyuda">
      <div class="list-group position-absolute w-100 shadow-sm overflow-auto" style="z-index:1060;max-height:16rem" data-pe="resultados" role="listbox"></div>
    </div>
    <div class="form-text mt-0 mb-1" id="peBuscarAyuda">Escribe al menos 2 letras del nombre (o el número de ID).</div>
    <div class="small text-muted mb-3" data-pe="precio"></div>
    <div class="row g-2 mb-3">
      <div class="col-7"><label class="form-label small fw-semibold" for="peMonto">Monto pagado</label><div class="input-group"><span class="input-group-text">$</span><input type="number" step=".01" min="0" class="form-control" id="peMonto" name="monto" required></div><div class="form-text">Lo que de verdad pagó (no cambia el cobro).</div><div class="small mt-1" data-pe="prueba"></div></div>
      <div class="col-5" data-pe="cantidad-box"><label class="form-label small fw-semibold" for="peCantidad">Cantidad</label><input type="number" min="1" class="form-control" id="peCantidad" name="cantidad" value="1"></div>
    </div>
    <label class="form-label small fw-semibold" for="peMetodo">Cómo pagó</label>
    <select class="form-select mb-1" id="peMetodo" name="metodo"><option value="stripe">Tarjeta (Stripe)</option><option value="transferencia">Transferencia</option></select>
    <div class="form-text mt-0 mb-3" data-pe="metodo-ayuda"></div>
    <label class="form-label small fw-semibold" for="peMotivo">Motivo</label>
    <input class="form-control mb-3" id="peMotivo" name="motivo" maxlength="500" required placeholder="Ej.: pagó $250 del Reto, se registró como el kit de $900">
    <div class="form-check mb-2" data-pe="avisar-box"><input class="form-check-input" type="checkbox" id="peAvisar" name="avisar" value="1" checked><label class="form-check-label small" for="peAvisar">Avisar al usuario (campanita) que ya tiene acceso a lo correcto</label></div>
    <div class="small text-muted" data-pe="efecto"></div>
    <div class="small mt-2" data-pe="msg" role="status"></div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-primary" data-pe="guardar">Guardar cambios</button></div>
</form></div></div>
<script>
(function () {
  var modal = document.getElementById('pagoEditarModal'); if (!modal) return;
  document.body.appendChild(modal);
  var f = document.getElementById('pagoEditarForm'), sel = document.getElementById('peArticulo'), buscar = document.getElementById('peBuscar'), actual = null, elegido = null, temporizador = null, pedido = 0;
  function $(k) { return modal.querySelector('[data-pe="' + k + '"]'); }
  function dinero(n) { return '$' + Number(n).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
  var esc = function (t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML.replace(/"/g, '&quot;'); };
  function pintar() {
    var o = elegido, tipo = sel.value.split(':')[0], ofertas = (o && o.ofertas) || [];
    $('cantidad-box').hidden = tipo !== 'producto';
    $('elegido').innerHTML = o ? '<span class="badge text-bg-light border me-1">' + esc(o.tipo_texto) + '</span><strong>' + esc(o.nombre) + '</strong>' + (o.activo ? '' : ' <span class="text-muted">(inactivo)</span>') : (sel.value ? 'Cargando…' : '—');
    $('precio').innerHTML = o ? 'Precio de lista: ' + dinero(o.precio) + ' · <a href="#" data-pe="usar-precio" data-monto="' + o.precio + '">usar este monto</a>'
      + (ofertas.length ? '<div class="mt-1 fw-semibold">Ofertas vigentes:</div><ul class="mb-0 ps-3">' + ofertas.map(function (x) {
          return '<li>' + esc(x.nombre) + ': <strong>' + dinero(x.precio) + '</strong>' + (x.hasta ? ' (hasta el ' + esc(x.hasta) + ')' : '') + ' · <a href="#" data-pe="usar-precio" data-monto="' + x.precio + '">usar este monto</a></li>';
        }).join('') + '</ul>' : '<div class="mt-1">Sin ofertas vigentes para este artículo.</div>') : '';
    var cambia = actual && sel.value !== actual.tipo + ':' + actual.item_id;
    $('avisar-box').hidden = !(actual && actual.estado === 'confirmado' && cambia);
    var met = document.getElementById('peMetodo').value;
    $('metodo-ayuda').textContent = !actual || met === actual.metodo ? '' : (met === 'transferencia'
      ? 'Antes de guardar se revisa en Stripe: si la tarjeta sí se cobró, no se permite el cambio.'
      : 'Quedará como pago con tarjeta, pero sin enlace a Stripe (no hay operación de Stripe ligada).');
    $('efecto').textContent = !actual ? '' : actual.estado === 'confirmado'
      ? (cambia ? 'El pago está confirmado: pierde el acceso a «' + actual.articulo + '» (si no lo tiene por otra vía) y obtiene el de lo que elijas. Las comisiones se recalculan con el mismo promotor.' : 'Solo cambia el monto; las comisiones se recalculan.')
      : 'El pago aún no está confirmado: al confirmarlo dará acceso a lo que elijas.';
  }
  document.getElementById('peMetodo').addEventListener('change', pintar);
  function cerrarResultados() { $('resultados').innerHTML = ''; }
  function consultar(qs, alLlegar) {
    var n = ++pedido;
    fetch('pago_articulos_buscar.php?' + qs, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
      if (n === pedido) alLlegar((d && d.resultados) || [], (d && d.total) || 0);
    }).catch(function () { if (n === pedido) $('resultados').innerHTML = '<div class="list-group-item small text-danger">No se pudo buscar. Revisa tu conexión.</div>'; });
  }
  function elegir(o) { elegido = o; sel.value = o.valor; buscar.value = ''; cerrarResultados(); pintar(); }
  buscar.addEventListener('input', function () {
    clearTimeout(temporizador);
    var q = buscar.value.trim();
    if (q.length < 2) { pedido++; cerrarResultados(); return; }
    temporizador = setTimeout(function () {
      $('resultados').innerHTML = '<div class="list-group-item small text-muted">Buscando…</div>';
      consultar('q=' + encodeURIComponent(q), function (lista, total) {
        var caja = $('resultados');
        if (!lista.length) { caja.innerHTML = '<div class="list-group-item small text-muted">Sin resultados para «' + esc(q) + '».</div>'; return; }
        caja.innerHTML = '';
        lista.forEach(function (o) {
          var b = document.createElement('button'); b.type = 'button'; b.className = 'list-group-item list-group-item-action small py-1'; b.setAttribute('role', 'option');
          b.innerHTML = '<span class="badge text-bg-light border me-1">' + esc(o.tipo_texto) + '</span>' + esc(o.nombre) + ' — ' + dinero(o.precio) + (o.ofertas.length ? ' · <span class="text-success">con oferta</span>' : '') + (o.activo ? '' : ' <span class="text-muted">(inactivo)</span>');
          b.addEventListener('click', function () { elegir(o); });
          caja.appendChild(b);
        });
        if (total > lista.length) caja.insertAdjacentHTML('beforeend', '<div class="list-group-item small text-muted">Hay ' + total + ' coincidencias; escribe más para afinar.</div>');
      });
    }, 250);
  });
  buscar.addEventListener('keydown', function (e) {
    if (e.key === 'Enter') { e.preventDefault(); var b = $('resultados').querySelector('button'); if (b) b.click(); }
    if (e.key === 'Escape' && $('resultados').innerHTML) { e.stopPropagation(); e.preventDefault(); cerrarResultados(); }
  });
  modal.addEventListener('hidden.bs.modal', function () { pedido++; cerrarResultados(); });
  modal.addEventListener('click', function (e) { var u = e.target.closest('[data-pe="usar-precio"]'); if (u) { e.preventDefault(); document.getElementById('peMonto').value = u.dataset.monto; }
    if (!e.target.closest('[data-pe="resultados"]') && e.target !== buscar) cerrarResultados(); });
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-pago-editar]'); if (!b) return;
    actual = JSON.parse(b.getAttribute('data-pago-editar'));
    f.reset(); $('msg').textContent = '';
    f.elements.pago_id.value = actual.id;
    sel.value = actual.tipo + ':' + actual.item_id; elegido = null; buscar.value = ''; cerrarResultados();
    consultar('tipo=' + encodeURIComponent(actual.tipo) + '&id=' + encodeURIComponent(actual.item_id), function (lista) {
      elegido = lista[0] || { valor: sel.value, tipo: actual.tipo, tipo_texto: actual.tipo, nombre: actual.articulo, precio: actual.monto, activo: true, ofertas: [] }; pintar();
    });
    var enlaces = [];
    if (actual.stripe_url) enlaces.push('<a href="' + esc(actual.stripe_url) + '" target="_blank" rel="noopener noreferrer"><i class="bi bi-credit-card"></i> Ver el cobro en Stripe <i class="bi bi-box-arrow-up-right"></i></a>');
    if (actual.comprobante_url) enlaces.push('<a href="' + esc(actual.comprobante_url) + '" target="_blank" rel="noopener"><i class="bi bi-receipt"></i> Ver comprobante <i class="bi bi-box-arrow-up-right"></i></a>');
    $('prueba').innerHTML = enlaces.length ? enlaces.join('<br>') : '<span class="text-muted">Sin enlace de Stripe ni comprobante para verificarlo.</span>';
    document.getElementById('peMonto').value = actual.monto;
    document.getElementById('peCantidad').value = actual.cantidad || 1;
    document.getElementById('peMetodo').value = actual.metodo || 'stripe';
    $('resumen').textContent = 'Pago #' + actual.id + ' de ' + actual.usuario + ': «' + actual.articulo + '», ' + dinero(actual.monto) + ' (' + actual.estado + ').';
    pintar();
    bootstrap.Modal.getOrCreateInstance(modal).show();
  });
  f.addEventListener('submit', function (e) {
    e.preventDefault();
    if (!sel.value) { $('msg').className = 'small mt-2 text-danger'; $('msg').textContent = 'Elige a qué corresponde el pago.'; return; }
    var fd = new FormData(f), partes = sel.value.split(':'), boton = $('guardar');
    fd.append('tipo', partes[0]); fd.append('item_id', partes[1]);
    if ($('avisar-box').hidden) fd.delete('avisar');
    boton.disabled = true; $('msg').className = 'small mt-2'; $('msg').textContent = 'Guardando…';
    fetch('pago_editar.php', { method: 'POST', body: fd }).then(function (r) { return r.json(); }).then(function (d) {
      boton.disabled = false;
      if (!d.success) { $('msg').className = 'small mt-2 text-danger'; $('msg').textContent = d.mensaje; return; }
      bootstrap.Modal.getOrCreateInstance(modal).hide();
      var texto = d.mensaje + (d.aviso ? ' ' + d.aviso : '');
      if (window.jQuery && jQuery.notify) jQuery.notify(texto, { className: 'success', autoHide: false }); else alert(texto);
      if (window.pfNav) pfNav.recargar(); else location.reload();
    }).catch(function () { boton.disabled = false; $('msg').className = 'small mt-2 text-danger'; $('msg').textContent = 'Error de conexión: no se guardó nada.'; });
  });
})();
</script>
