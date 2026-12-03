<?php
// Catálogo del Kit de promotor dentro de Promueve y gana (content/comisiones.php):
// eventos vigentes que dan comisión; «Abrir kit» lleva a la ficha
// (content/kit_promotor.php vía ?action=comisiones&kit=ID).
require_once __DIR__ . '/../../backend/kit_promotor.php';
kit_promotor_asegurar_esquema($conn);
if ($promotor['estado'] !== 'activo' || !(int) $cfg['activo']) return;
$kitEventos = kit_promotor_eventos($conn);
if (!$kitEventos) return;
$kitCatH = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<div class="card border-0 shadow-sm mb-4" id="kitPromotor"><div class="card-body">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
    <div><h3 class="h5 mb-0">📣 Kit de promotor</h3><p class="small text-muted mb-0">Mensajes listos para WhatsApp, imágenes y documentos de cada evento, con tu enlace ya puesto.</p></div>
    <?php if (count($kitEventos) > 3): ?><input type="search" class="form-control form-control-sm" id="kitBuscar" style="max-width:240px" placeholder="Buscar evento…" autocomplete="off"><?php endif; ?>
  </div>
  <div class="row g-3">
    <?php foreach ($kitEventos as $ev): $pct = rtrim(rtrim(number_format((float) $ev['comision_pct'], 2), '0'), '.'); $img = (string) $ev['imagen_portada']; ?>
      <div class="col-sm-6 col-lg-4 pf-kit-evento" data-buscar="<?= $kitCatH(mb_strtolower($ev['titulo'])) ?>">
        <a href="dashboard.php?action=comisiones&amp;kit=<?= (int) $ev['id'] ?>" class="text-decoration-none text-reset d-flex gap-2 align-items-center border rounded p-2 h-100">
          <img src="<?= $kitCatH($img === '' ? rtrim(BASE_URL, '/') . '/../banner.png' : (preg_match('#^https?://#', $img) ? $img : rtrim(BASE_URL, '/') . '/' . ltrim($img, '/'))) ?>" alt="" class="rounded" style="width:64px;height:64px;object-fit:cover;flex:none;">
          <span class="d-block small">
            <strong class="d-block"><?= $kitCatH($ev['titulo']) ?></strong>
            <span class="text-muted"><?= $kitCatH(kit_promotor_fechas($ev)) ?> · <?= $ev['tipo'] === 'presencial' ? 'Presencial' : 'Online' ?></span><br>
            <span style="color:#1e7a46;">Comisión <?= $pct ?>%</span> · <span class="text-decoration-underline">Abrir kit</span>
          </span>
        </a>
      </div>
    <?php endforeach; ?>
  </div>
  <p class="small text-muted d-none mb-0 mt-2" id="kitSinResultados">Ningún evento coincide.</p>
  <script>
  (function () {
    var b = document.getElementById('kitBuscar'); if (!b) return;
    function n(v) { return v.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim(); }
    b.addEventListener('input', function () {
      var q = n(b.value), k = 0;
      document.querySelectorAll('.pf-kit-evento').forEach(function (el) { var ok = !q || n(el.dataset.buscar).includes(q); el.classList.toggle('d-none', !ok); if (ok) k++; });
      document.getElementById('kitSinResultados').classList.toggle('d-none', k > 0);
    });
  })();
  </script>
</div></div>
