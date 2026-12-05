<?php
// Catálogo del Kit de promotor dentro de Promueve y gana (content/comisiones.php):
// cursos, eventos y productos ELEGIBLES (kit_promotor_items(): publicados, de
// pago, vigentes y con comisión; el admin excluye con «Sin comisión» en
// Comisiones → Contenidos para promotores). Buscador + filtros por tipo y orden.
// «Abrir kit» → content/kit_promotor.php (?action=comisiones&kit_tipo=T&kit=ID).
require_once __DIR__ . '/../../backend/kit_promotor.php';
kit_promotor_asegurar_esquema($conn);
if ($promotor['estado'] !== 'activo' || !(int) $cfg['activo']) return;
$kitItems = kit_promotor_items($conn);
if (!$kitItems): ?>
<div class="card border-0 shadow-sm mb-4" id="kitPromotor"><div class="card-body">
  <h3 class="h5 mb-1">📣 Kit de promotor</h3>
  <p class="small text-muted mb-0">Por ahora no hay cursos, eventos ni productos con comisión para promover. Cuando se active alguno, aquí tendrás sus mensajes, imágenes y QR listos para compartir.</p>
</div></div>
<?php return; endif;
$kitCatH = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$kitPorTipo = array_count_values(array_column($kitItems, '_tipo'));
$kitIconos = ['evento' => 'bi-calendar-event', 'curso' => 'bi-book', 'producto' => 'bi-bag'];
?>
<style>
  .pf-kit-card{border:1px solid #e9e3d6;border-radius:14px;background:#fff;transition:border-color .15s,box-shadow .15s}
  .pf-kit-card:hover{border-color:#f0b429}
  .pf-kit-card.pf-kit-sel{border-color:#f59f00;box-shadow:0 0 0 2px rgba(245,159,0,.25)}
  .pf-kit-pct{background:#ffe8a3;color:#5c4400;font-weight:700}
  .pf-kit-filtro.active{background:#ffd43b;border-color:#ffd43b;color:#111}
  #kitDetalle{background:#2b2a26;border-radius:18px;color:#fff}
  #kitDetalle iframe{width:100%;border:0;border-radius:14px;background:#fff;display:block;min-height:320px}
</style>
<div class="row g-4 mb-4" id="kitPromotor">
  <div class="col-lg-7">
  <div class="card border-0 shadow-sm h-100"><div class="card-body">
  <div class="mb-3">
    <h3 class="h5 mb-1">📣 Kit de promotor <span class="badge rounded-pill bg-success-subtle text-success-emphasis align-middle" style="font-size:.7rem;"><?= count($kitItems) ?> contenido<?= count($kitItems) === 1 ? '' : 's' ?></span></h3>
    <p class="small text-muted mb-0">Solo se muestran contenidos publicados, elegibles y con comisión aplicable ahora. Cada kit trae mensajes para WhatsApp, imágenes, documentos y piezas con tu QR, con tu enlace ya puesto.</p>
  </div>
  <div id="kitFiltros"><div class="d-flex flex-wrap gap-2 align-items-center mb-2">
    <input type="search" class="form-control form-control-sm" id="kitBuscar" style="max-width:240px" placeholder="Buscar en tu kit…" autocomplete="off" aria-label="Buscar en tu kit">
    <select class="form-select form-select-sm" id="kitOrden" style="max-width:190px" aria-label="Ordenar">
      <option value="">Orden: recomendado</option>
      <option value="comision">Mayor comisión</option>
      <option value="nombre">Nombre (A–Z)</option>
    </select>
  </div>
  <div class="d-flex flex-wrap gap-2 mb-3" role="group" aria-label="Filtrar por tipo">
    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill pf-kit-filtro active" data-kit-tipo="">Todos <?= count($kitItems) ?></button>
    <?php foreach (KIT_PROMOTOR_TIPOS as $t => $tn): ?>
      <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill pf-kit-filtro" data-kit-tipo="<?= $t ?>"><?= $tn ?>s <?= (int) ($kitPorTipo[$t] ?? 0) ?></button>
    <?php endforeach; ?>
  </div></div>
  <div class="row g-3" id="kitLista">
    <?php foreach ($kitItems as $i => $it): $pct = rtrim(rtrim(number_format((float) $it['comision_pct'], 2), '0'), '.'); $img = (string) $it['imagen_portada'];
      $detalle = $it['_tipo'] === 'evento' ? kit_promotor_fechas($it) . ' · ' . ($it['tipo'] === 'presencial' ? 'Presencial' : 'Online') : ($it['_tipo'] === 'curso' ? 'Curso en línea' : (($it['formato'] ?? '') === 'digital' ? 'Producto digital' : 'Producto físico'));
      $precio = (float) ($it['precio'] ?? 0) > 0 ? '$' . number_format((float) $it['precio'], 0) . ' MXN' : '';
      $hrefKit = 'dashboard.php?action=comisiones&kit_tipo=' . $it['_tipo'] . '&kit=' . (int) $it['id']; ?>
      <div class="col-sm-6 pf-kit-item" data-tipo="<?= $it['_tipo'] ?>" data-id="<?= (int) $it['id'] ?>" data-buscar="<?= $kitCatH(mb_strtolower($it['titulo'])) ?>" data-comision="<?= (float) $it['comision_pct'] ?>" data-orden="<?= $i ?>">
        <div class="pf-kit-card p-3 h-100 d-flex flex-column">
          <div class="d-flex justify-content-between align-items-start mb-2">
            <img src="<?= $kitCatH($img === '' ? rtrim(BASE_URL, '/') . '/../banner.png' : (preg_match('#^https?://#', $img) ? $img : rtrim(BASE_URL, '/') . '/' . ltrim($img, '/'))) ?>" alt="" class="rounded-3" style="width:48px;height:48px;object-fit:cover;">
            <span class="badge rounded-pill pf-kit-pct"><?= $pct ?>%</span>
          </div>
          <strong class="d-block small"><?= $kitCatH($it['titulo']) ?></strong>
          <span class="small text-muted"><i class="bi <?= $kitIconos[$it['_tipo']] ?>"></i> <?= $kitCatH(KIT_PROMOTOR_TIPOS[$it['_tipo']] . ($precio !== '' ? ' · ' . $precio : '')) ?></span>
          <span class="small text-muted mb-2"><?= $kitCatH($detalle) ?></span>
          <div class="d-flex justify-content-between align-items-center border-top pt-2 mt-auto small">
            <strong style="color:#8a5a00;">Comisión <?= $pct ?>%</strong>
            <a href="<?= $kitCatH($hrefKit) ?>" class="fw-semibold text-decoration-none pf-kit-abrir">Abrir kit <i class="bi bi-box-arrow-up-right"></i></a>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <p class="small text-muted d-none mb-0 mt-2" id="kitSinResultados">No hay contenidos con los filtros actuales.</p>
  </div></div>
  </div>
  <div class="col-lg-5 d-none d-lg-block">
    <aside id="kitDetalle" class="p-3" aria-live="polite">
      <div class="d-flex justify-content-between align-items-center mb-2 gap-2">
        <span class="small text-white-50" id="kitDetalleTitulo">Elige un contenido para ver su kit</span>
        <a href="#" target="_top" class="small text-warning text-decoration-none flex-none" id="kitDetallePagina">Página completa <i class="bi bi-arrows-fullscreen"></i></a>
      </div>
      <iframe id="kitDetalleFrame" title="Kit del contenido seleccionado" loading="lazy"></iframe>
    </aside>
  </div>
  <script>
  (function () {
    var buscar = document.getElementById('kitBuscar'), orden = document.getElementById('kitOrden'), lista = document.getElementById('kitLista'), tipo = '';
    var frame = document.getElementById('kitDetalleFrame'), titulo = document.getElementById('kitDetalleTitulo'), pagina = document.getElementById('kitDetallePagina');
    var panel = window.matchMedia('(min-width: 992px)');
    function n(v) { return v.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim(); }
    function aplicar() {
      var q = n(buscar.value), k = 0, items = [].slice.call(lista.querySelectorAll('.pf-kit-item'));
      items.forEach(function (el) { var ok = (!tipo || el.dataset.tipo === tipo) && (!q || n(el.dataset.buscar).includes(q)); el.classList.toggle('d-none', !ok); if (ok) k++; });
      items.sort(function (a, b) {
        if (orden.value === 'comision') return b.dataset.comision - a.dataset.comision || a.dataset.orden - b.dataset.orden;
        if (orden.value === 'nombre') return a.dataset.buscar.localeCompare(b.dataset.buscar, 'es');
        return a.dataset.orden - b.dataset.orden;
      }).forEach(function (el) { lista.appendChild(el); });
      document.getElementById('kitSinResultados').classList.toggle('d-none', k > 0);
    }
    // Panel lateral (pantallas grandes): la ficha completa del kit en un iframe.
    function abrir(item) {
      if (!item) return;
      lista.querySelectorAll('.pf-kit-card').forEach(function (c) { c.classList.toggle('pf-kit-sel', c.parentNode === item); });
      var href = item.querySelector('.pf-kit-abrir').getAttribute('href');
      titulo.textContent = 'Kit de: ' + item.querySelector('strong').textContent;
      pagina.href = href;
      frame.style.height = '';
      frame.src = 'kit_ficha.php?kit_tipo=' + encodeURIComponent(item.dataset.tipo) + '&kit=' + encodeURIComponent(item.dataset.id);
    }
    lista.addEventListener('click', function (e) {
      var a = e.target.closest('.pf-kit-abrir, .pf-kit-card');
      if (!a || !panel.matches) return; // en celular, «Abrir kit» va a su página
      e.preventDefault(); e.stopPropagation();
      abrir(a.closest('.pf-kit-item'));
    });
    window.addEventListener('message', function (e) {
      if (e.origin === location.origin && e.data && e.data.pfKitAltura) frame.style.height = Math.max(320, e.data.pfKitAltura) + 'px';
    });
    buscar.addEventListener('input', aplicar);
    buscar.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
    orden.addEventListener('change', aplicar);
    document.querySelectorAll('[data-kit-tipo]').forEach(function (b) {
      b.addEventListener('click', function () {
        tipo = b.dataset.kitTipo;
        document.querySelectorAll('[data-kit-tipo]').forEach(function (x) { x.classList.toggle('active', x === b); });
        aplicar();
      });
    });
    if (panel.matches) abrir(lista.querySelector('.pf-kit-item'));
  })();
  </script>
</div>
