<?php
// Modal «Editar compra», compartido por pagos.php y pagos_usuario.php. Lo abre
// cualquier botón [data-pago-editar] (ver _pagos_fila.php); habla con pago_editar.php.
require_once __DIR__ . '/../../backend/pagos_edicion.php';
$peArticulos = pagos_edicion_articulos($conn);
$peTipos = ['curso' => 'Cursos', 'evento' => 'Eventos', 'producto' => 'Productos'];
?>
<div class="modal fade" id="pagoEditarModal" tabindex="-1" aria-labelledby="pagoEditarTitulo" aria-hidden="true"><div class="modal-dialog"><form class="modal-content" id="pagoEditarForm">
  <div class="modal-header"><h5 class="modal-title" id="pagoEditarTitulo"><i class="bi bi-pencil-square"></i> Editar compra</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
  <div class="modal-body">
    <?= csrf_field() ?><input type="hidden" name="pago_id">
    <p class="small text-muted mb-3">Para corregir a qué corresponde un pago (por ejemplo, una transferencia registrada con el producto equivocado). <span data-pe="resumen"></span></p>
    <label class="form-label small fw-semibold" for="peArticulo">Corresponde a</label>
    <select class="form-select mb-1" id="peArticulo" required>
      <?php foreach ($peTipos as $t => $tt): ?><optgroup label="<?= htmlspecialchars($tt) ?>"><?php foreach ($peArticulos[$t] as $id => $a): ?><option value="<?= $t . ':' . (int) $id ?>" data-precio="<?= htmlspecialchars((string) $a['precio']) ?>" data-ofertas="<?= htmlspecialchars(json_encode($a['ofertas'], JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>"><?= htmlspecialchars($a['nombre']) ?> — $<?= number_format($a['precio'], 2) ?><?= $a['ofertas'] ? ' · con oferta' : '' ?><?= $a['activo'] ? '' : ' (inactivo)' ?></option><?php endforeach; ?></optgroup><?php endforeach; ?>
    </select>
    <div class="small text-muted mb-3" data-pe="precio"></div>
    <div class="row g-2 mb-3">
      <div class="col-7"><label class="form-label small fw-semibold" for="peMonto">Monto pagado</label><div class="input-group"><span class="input-group-text">$</span><input type="number" step=".01" min="0" class="form-control" id="peMonto" name="monto" required></div><div class="form-text">Lo que de verdad pagó (no cambia el cobro).</div></div>
      <div class="col-5" data-pe="cantidad-box"><label class="form-label small fw-semibold" for="peCantidad">Cantidad</label><input type="number" min="1" class="form-control" id="peCantidad" name="cantidad" value="1"></div>
    </div>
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
  var f = document.getElementById('pagoEditarForm'), sel = document.getElementById('peArticulo'), actual = null;
  function $(k) { return modal.querySelector('[data-pe="' + k + '"]'); }
  function dinero(n) { return '$' + Number(n).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
  function pintar() {
    var o = sel.selectedOptions[0], tipo = sel.value.split(':')[0];
    $('cantidad-box').hidden = tipo !== 'producto';
    var ofertas = []; try { ofertas = JSON.parse((o && o.dataset.ofertas) || '[]'); } catch (e) {}
    var esc = function (t) { var d = document.createElement('div'); d.textContent = t; return d.innerHTML; };
    $('precio').innerHTML = o ? 'Precio de lista: ' + dinero(o.dataset.precio) + ' · <a href="#" data-pe="usar-precio" data-monto="' + o.dataset.precio + '">usar este monto</a>'
      + (ofertas.length ? '<div class="mt-1 fw-semibold">Ofertas vigentes:</div><ul class="mb-0 ps-3">' + ofertas.map(function (x) {
          return '<li>' + esc(x.nombre) + ': <strong>' + dinero(x.precio) + '</strong>' + (x.hasta ? ' (hasta el ' + esc(x.hasta) + ')' : '') + ' · <a href="#" data-pe="usar-precio" data-monto="' + x.precio + '">usar este monto</a></li>';
        }).join('') + '</ul>' : '<div class="mt-1">Sin ofertas vigentes para este artículo.</div>') : '';
    var cambia = actual && sel.value !== actual.tipo + ':' + actual.item_id;
    $('avisar-box').hidden = !(actual && actual.estado === 'confirmado' && cambia);
    $('efecto').textContent = !actual ? '' : actual.estado === 'confirmado'
      ? (cambia ? 'El pago está confirmado: pierde el acceso a «' + actual.articulo + '» (si no lo tiene por otra vía) y obtiene el de lo que elijas. Las comisiones se recalculan con el mismo promotor.' : 'Solo cambia el monto; las comisiones se recalculan.')
      : 'El pago aún no está confirmado: al confirmarlo dará acceso a lo que elijas.';
  }
  sel.addEventListener('change', pintar);
  modal.addEventListener('click', function (e) { var u = e.target.closest('[data-pe="usar-precio"]'); if (u) { e.preventDefault(); document.getElementById('peMonto').value = u.dataset.monto; } });
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-pago-editar]'); if (!b) return;
    actual = JSON.parse(b.getAttribute('data-pago-editar'));
    f.reset(); $('msg').textContent = '';
    f.elements.pago_id.value = actual.id;
    sel.value = actual.tipo + ':' + actual.item_id;
    document.getElementById('peMonto').value = actual.monto;
    document.getElementById('peCantidad').value = actual.cantidad || 1;
    $('resumen').textContent = 'Pago #' + actual.id + ' de ' + actual.usuario + ': «' + actual.articulo + '», ' + dinero(actual.monto) + ' (' + actual.estado + ').';
    pintar();
    bootstrap.Modal.getOrCreateInstance(modal).show();
  });
  f.addEventListener('submit', function (e) {
    e.preventDefault();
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
