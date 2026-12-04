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
<div class="card border-0 shadow-sm mb-4" id="kitPromotor"><div class="card-body">
  <div class="mb-2"><h3 class="h5 mb-0">📣 Kit de promotor</h3><p class="small text-muted mb-0">Mensajes listos para WhatsApp, imágenes, documentos y piezas con tu QR para cada contenido, con tu enlace ya puesto.</p></div>
  <div class="d-flex flex-wrap gap-2 align-items-center mb-3" id="kitFiltros">
    <input type="search" class="form-control form-control-sm" id="kitBuscar" style="max-width:240px" placeholder="Buscar…" autocomplete="off" aria-label="Buscar contenido">
    <div class="btn-group btn-group-sm" role="group" aria-label="Tipo">
      <button type="button" class="btn btn-dark" data-kit-tipo="">Todos <span class="badge bg-light text-dark"><?= count($kitItems) ?></span></button>
      <?php foreach (KIT_PROMOTOR_TIPOS as $t => $tn): if (empty($kitPorTipo[$t])) continue; ?>
        <button type="button" class="btn btn-outline-secondary" data-kit-tipo="<?= $t ?>"><?= $tn ?>s <span class="badge bg-secondary"><?= $kitPorTipo[$t] ?></span></button>
      <?php endforeach; ?>
    </div>
    <select class="form-select form-select-sm" id="kitOrden" style="max-width:190px" aria-label="Ordenar">
      <option value="">Orden: recomendado</option>
      <option value="comision">Mayor comisión</option>
      <option value="nombre">Nombre (A–Z)</option>
    </select>
  </div>
  <div class="row g-3" id="kitLista">
    <?php foreach ($kitItems as $i => $it): $pct = rtrim(rtrim(number_format((float) $it['comision_pct'], 2), '0'), '.'); $img = (string) $it['imagen_portada'];
      $detalle = $it['_tipo'] === 'evento' ? kit_promotor_fechas($it) . ' · ' . ($it['tipo'] === 'presencial' ? 'Presencial' : 'Online') : ($it['_tipo'] === 'curso' ? 'Curso en línea' : (($it['formato'] ?? '') === 'digital' ? 'Producto digital' : 'Producto físico')); ?>
      <div class="col-sm-6 col-lg-4 pf-kit-item" data-tipo="<?= $it['_tipo'] ?>" data-buscar="<?= $kitCatH(mb_strtolower($it['titulo'])) ?>" data-comision="<?= (float) $it['comision_pct'] ?>" data-orden="<?= $i ?>">
        <a href="dashboard.php?action=comisiones&amp;kit_tipo=<?= $it['_tipo'] ?>&amp;kit=<?= (int) $it['id'] ?>" class="text-decoration-none text-reset d-flex gap-2 align-items-center border rounded p-2 h-100">
          <img src="<?= $kitCatH($img === '' ? rtrim(BASE_URL, '/') . '/../banner.png' : (preg_match('#^https?://#', $img) ? $img : rtrim(BASE_URL, '/') . '/' . ltrim($img, '/'))) ?>" alt="" class="rounded" style="width:64px;height:64px;object-fit:cover;flex:none;">
          <span class="d-block small">
            <strong class="d-block"><?= $kitCatH($it['titulo']) ?></strong>
            <span class="text-muted"><i class="bi <?= $kitIconos[$it['_tipo']] ?>"></i> <?= $kitCatH($detalle) ?></span><br>
            <span style="color:#1e7a46;">Comisión <?= $pct ?>%</span> · <span class="text-decoration-underline">Abrir kit</span>
          </span>
        </a>
      </div>
    <?php endforeach; ?>
  </div>
  <p class="small text-muted d-none mb-0 mt-2" id="kitSinResultados">Nada coincide con tu búsqueda.</p>
  <script>
  (function () {
    var buscar = document.getElementById('kitBuscar'), orden = document.getElementById('kitOrden'), lista = document.getElementById('kitLista'), tipo = '';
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
    buscar.addEventListener('input', aplicar);
    buscar.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
    orden.addEventListener('change', aplicar);
    document.querySelectorAll('[data-kit-tipo]').forEach(function (b) {
      b.addEventListener('click', function () {
        tipo = b.dataset.kitTipo;
        document.querySelectorAll('[data-kit-tipo]').forEach(function (x) { x.className = 'btn ' + (x === b ? 'btn-dark' : 'btn-outline-secondary'); });
        aplicar();
      });
    });
  })();
  </script>
</div></div>
