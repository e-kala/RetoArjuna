<?php
// Modal «Comprobantes de la compra» (pagos en partes), compartido por pagos.php y pagos_usuario.php.
// Lo abre cualquier [data-pago-comprobantes="ID"] (ver _pagos_fila.php); habla con pago_comprobantes.php.
?>
<div class="modal fade" id="pagoComprobantesModal" tabindex="-1" aria-labelledby="pagoComprobantesTitulo" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="pagoComprobantesTitulo"><i class="bi bi-receipt"></i> Comprobantes de la compra</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
  <div class="modal-body">
    <p class="small text-muted mb-2" data-pcm="resumen"></p>
    <div data-pcm="lista" class="mb-3"></div>
    <form class="border rounded-3 p-3 bg-body-tertiary" data-pcm="form">
      <?= csrf_field() ?><input type="hidden" name="accion" value="subir"><input type="hidden" name="pago_id">
      <div class="fw-semibold small mb-2"><i class="bi bi-plus-circle"></i> Agregar comprobante (por ejemplo, otra parte del pago)</div>
      <div class="row g-2">
        <div class="col-12"><input type="file" class="form-control form-control-sm" name="comprobante" accept="image/jpeg,image/png,image/webp,application/pdf" required></div>
        <div class="col-sm-4"><div class="input-group input-group-sm"><span class="input-group-text">$</span><input type="number" step=".01" min="0" class="form-control" name="monto" placeholder="Monto de esta parte"></div></div>
        <div class="col-sm-8"><input type="text" class="form-control form-control-sm" name="nota" maxlength="255" placeholder="Nota (opcional): ej. segundo pago, 15 de diciembre"></div>
      </div>
      <div class="d-flex align-items-center gap-2 mt-2"><button class="btn btn-sm btn-primary" data-pcm="subir"><i class="bi bi-upload"></i> Agregar</button><span class="small" data-pcm="msg" role="status"></span></div>
      <div class="form-text">JPG, PNG, WEBP o PDF de hasta 8 MB. El monto es opcional; si lo pones, se suma para ver cuánto lleva pagado.</div>
    </form>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button></div>
</div></div></div>
<script>
(function () {
  var modal = document.getElementById('pagoComprobantesModal'); if (!modal) return;
  document.body.appendChild(modal);
  var form = modal.querySelector('[data-pcm="form"]'), pagoId = 0, cambio = false;
  function $(k) { return modal.querySelector('[data-pcm="' + k + '"]'); }
  function dinero(n) { return '$' + Number(n).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
  var esc = function (t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML.replace(/"/g, '&quot;'); };
  function msg(t, cls) { $('msg').className = 'small ' + (cls || ''); $('msg').textContent = t || ''; }
  function pintar(d) {
    var p = d.pago, l = d.comprobantes || [];
    $('resumen').innerHTML = 'Compra #' + p.id + ' de <strong>' + esc(p.usuario) + '</strong>: «' + esc(p.articulo) + '», ' + dinero(p.monto) + ' (' + esc(p.estado) + ').';
    if (!l.length) { $('lista').innerHTML = '<div class="text-muted small">Todavía no hay comprobantes en esta compra.</div>'; return; }
    var conMonto = l.filter(function (c) { return c.monto !== null; }).length;
    var html = '<div class="list-group">';
    l.forEach(function (c, i) {
      html += '<div class="list-group-item d-flex gap-3 align-items-center">'
        + (c.es_pdf ? '<i class="bi bi-file-earmark-pdf fs-2 text-danger"></i>' : '<a href="' + esc(c.url) + '" target="_blank" rel="noopener" data-comprobante-zoom><img src="' + esc(c.url) + '" alt="" style="width:64px;height:64px;object-fit:cover" class="rounded border"></a>')
        + '<div class="flex-grow-1 small"><div class="fw-semibold">Parte ' + (i + 1) + (c.monto !== null ? ' · ' + dinero(c.monto) : '') + '</div>'
        + '<div class="text-muted">' + esc(c.fecha) + ' · ' + (c.origen === 'admin' ? 'lo agregó ' + esc(c.subido_por_nombre || 'un admin') : 'lo subió la persona') + '</div>'
        + (c.nota ? '<div>' + esc(c.nota) + '</div>' : '') + '</div>'
        + '<div class="d-flex flex-column gap-1"><a class="btn btn-sm btn-outline-secondary" href="' + esc(c.url) + '" target="_blank" rel="noopener"' + (c.es_pdf ? '' : ' data-comprobante-zoom') + '>Ver</a>'
        + '<button type="button" class="btn btn-sm btn-outline-danger" data-pcm-quitar="' + c.id + '">Quitar</button></div></div>';
    });
    html += '</div>';
    if (conMonto) {
      var ok = d.suma + 0.005 >= p.monto;
      html += '<div class="mt-2 small fw-semibold ' + (ok ? 'text-success' : 'text-warning-emphasis') + '">' + (ok ? '<i class="bi bi-check-circle"></i> ' : '<i class="bi bi-hourglass-split"></i> ')
        + 'Suman ' + dinero(d.suma) + ' de ' + dinero(p.monto) + (ok ? '' : ' · faltan ' + dinero(p.monto - d.suma)) + (conMonto < l.length ? ' (hay comprobantes sin monto)' : '') + '</div>';
    }
    $('lista').innerHTML = html;
  }
  function cargar() {
    $('lista').innerHTML = '<div class="text-muted small">Cargando…</div>';
    fetch('pago_comprobantes.php?pago_id=' + pagoId, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
      if (!d.success) { $('lista').innerHTML = '<div class="text-danger small">' + esc(d.mensaje) + '</div>'; return; }
      pintar(d);
    }).catch(function () { $('lista').innerHTML = '<div class="text-danger small">No se pudo cargar. Revisa tu conexión.</div>'; });
  }
  function enviar(fd, boton) {
    if (boton) boton.disabled = true;
    return fetch('pago_comprobantes.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
      if (boton) boton.disabled = false;
      if (!d.success) { msg(d.mensaje, 'text-danger'); return false; }
      cambio = true; pintar(d); msg(d.mensaje, 'text-success'); return true;
    }).catch(function () { if (boton) boton.disabled = false; msg('Error de conexión: no se guardó nada.', 'text-danger'); return false; });
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-pago-comprobantes]'); if (!b) return;
    pagoId = +b.getAttribute('data-pago-comprobantes'); cambio = false;
    form.reset(); form.elements.pago_id.value = pagoId; msg('');
    cargar();
    bootstrap.Modal.getOrCreateInstance(modal).show();
  });
  form.addEventListener('submit', function (e) {
    e.preventDefault(); msg('Subiendo…');
    enviar(new FormData(form), $('subir')).then(function (ok) { if (ok) { form.reset(); form.elements.pago_id.value = pagoId; } });
  });
  modal.addEventListener('click', function (e) {
    var q = e.target.closest('[data-pcm-quitar]'); if (!q) return;
    if (!confirm('¿Quitar este comprobante de la compra? (El archivo se conserva en el servidor.)')) return;
    var fd = new FormData(); fd.append('accion', 'quitar'); fd.append('id', q.getAttribute('data-pcm-quitar')); fd.append('csrf_token', form.elements.csrf_token.value);
    enviar(fd, q);
  });
  // Escape con el zoom del comprobante abierto encima: que se cierre solo el zoom, no esta lista.
  // (en document: el modal del zoom se crea en _footer.php, después de este.)
  var zoomAbierto = false;
  document.addEventListener('show.bs.modal', function (e) { if (e.target.id === 'comprobanteZoomModal') zoomAbierto = true; });
  document.addEventListener('hidden.bs.modal', function (e) {
    if (e.target.id !== 'comprobanteZoomModal') return;
    setTimeout(function () { zoomAbierto = false; }, 50);
    if (modal.classList.contains('show')) document.body.classList.add('modal-open');
  });
  modal.addEventListener('hide.bs.modal', function (e) { if (zoomAbierto) e.preventDefault(); });
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape' || !zoomAbierto) return;
    var z = window.bootstrap && bootstrap.Modal.getInstance(document.getElementById('comprobanteZoomModal'));
    if (z) { e.stopPropagation(); e.preventDefault(); z.hide(); }
  }, true);
  modal.addEventListener('hidden.bs.modal', function () { if (cambio) location.reload(); });
})();
</script>
