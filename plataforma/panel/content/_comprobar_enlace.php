<?php
// Tarjeta «Comprobar un enlace» (Promueve y gana y Admin → Promueve y gana).
// Antes de incluir: $ceAdmin = true en el admin (ve de quién es cualquier código).
// Backend: backend/comisiones_enlace_api.php → backend/comisiones_enlace.php.
$ceAdmin = !empty($ceAdmin);
?>
<div class="card border-0 shadow-sm mb-4" id="comprobarEnlace">
  <div class="card-body">
    <h3 class="h6 mb-1"><i class="bi bi-patch-check"></i> Comprobar un enlace</h3>
    <p class="small text-muted mb-2"><?= $ceAdmin
      ? 'Pega el enlace que te mandó un(a) promotor(a), o solo su código, para ver de quién es, si funciona y a qué página lleva.'
      : '¿Dudas si un enlace es el tuyo o si funciona? Pégalo aquí (o solo el código) y te decimos de quién es, a qué página lleva y si deja comisión.' ?></p>
    <form class="input-group" data-ce-form>
      <input type="text" class="form-control" name="texto" maxlength="2000" autocomplete="off" required
        placeholder="https://arjuna.mx/plataforma/index.php?action=evento&amp;slug=…&amp;ref=ARJ…">
      <button class="btn btn-dark" type="submit"><i class="bi bi-search"></i> Comprobar</button>
    </form>
    <div class="mt-3 d-none" data-ce-resultado aria-live="polite"></div>
  </div>
</div>
<script>
(function () {
  var caja = document.getElementById('comprobarEnlace');
  if (!caja || caja.dataset.listo) return;
  caja.dataset.listo = '1';
  var form = caja.querySelector('[data-ce-form]');
  var out = caja.querySelector('[data-ce-resultado]');
  var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
  var iconos = { ok: 'bi-check-circle-fill text-success', aviso: 'bi-exclamation-triangle-fill text-warning', error: 'bi-x-circle-fill text-danger', info: 'bi-info-circle text-secondary' };
  var alertas = { ok: 'alert-success', aviso: 'alert-warning', error: 'alert-danger' };
  function copiar(btn, texto) {
    var listo = function () { var t = btn.innerHTML; btn.innerHTML = '<i class="bi bi-check2"></i> Copiado'; setTimeout(function () { btn.innerHTML = t; }, 1800); };
    if (navigator.clipboard) navigator.clipboard.writeText(texto).then(listo).catch(function () { window.prompt('Copia el enlace:', texto); });
    else window.prompt('Copia el enlace:', texto);
  }
  function enlaceBloque(titulo, url) {
    return '<div class="mt-2"><div class="small fw-semibold mb-1">' + esc(titulo) + '</div><div class="input-group input-group-sm">'
      + '<input class="form-control" readonly value="' + esc(url) + '">'
      + '<button type="button" class="btn btn-outline-dark" data-ce-copiar="' + esc(url) + '"><i class="bi bi-clipboard"></i> Copiar</button></div></div>';
  }
  function pintar(r) {
    var html = '<div class="alert ' + (alertas[r.veredicto] || 'alert-secondary') + ' py-2 mb-2 fw-semibold"><i class="bi ' + (iconos[r.veredicto] || '') + ' me-1"></i>' + esc(r.titulo) + '</div>';
    html += '<ul class="list-unstyled small mb-0">';
    (r.checks || []).forEach(function (c) {
      // El texto viene del servidor ya escapado (solo <strong>/<code> propios).
      html += '<li class="d-flex gap-2 mb-1"><i class="bi ' + (iconos[c.nivel] || '') + ' flex-shrink-0 mt-1"></i><span>' + c.texto + '</span></li>';
    });
    html += '</ul>';
    if (r.promotor && r.promotor.perfil_url) {
      html += '<a class="btn btn-sm btn-outline-secondary mt-2" href="' + esc(r.promotor.perfil_url) + '" target="_blank" rel="noopener"><i class="bi bi-person"></i> Ver perfil de ' + esc(r.promotor.nombre) + '</a>';
    }
    if (r.tu_enlace) html += enlaceBloque('Tu enlace para esa misma página:', r.tu_enlace);
    else if (r.enlace_limpio && r.veredicto !== 'error') html += enlaceBloque('Enlace limpio (sin datos de más):', r.enlace_limpio);
    out.innerHTML = html;
    out.classList.remove('d-none');
  }
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var btn = form.querySelector('button[type=submit]');
    var fd = new FormData(form);
    fd.append('csrf_token', <?= json_encode(csrf_token()) ?>);
    <?php if ($ceAdmin): ?>fd.append('admin', '1');<?php endif; ?>
    btn.disabled = true;
    fetch(<?= json_encode(BASE_URL . '/backend/comisiones_enlace_api.php') ?>, { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (res) { return res.json(); })
      .then(function (r) {
        if (!r.success) { out.innerHTML = '<div class="alert alert-danger py-2 mb-0">' + esc(r.message || 'No se pudo comprobar.') + '</div>'; out.classList.remove('d-none'); return; }
        pintar(r);
      })
      .catch(function () { out.innerHTML = '<div class="alert alert-danger py-2 mb-0">No se pudo comprobar. Revisa tu conexión e intenta de nuevo.</div>'; out.classList.remove('d-none'); })
      .finally(function () { btn.disabled = false; });
  });
  out.addEventListener('click', function (e) {
    var b = e.target.closest('[data-ce-copiar]');
    if (b) copiar(b, b.getAttribute('data-ce-copiar'));
  });
})();
</script>
