<?php
// Sección «Contenidos para promotores» de panel/admin/comisiones.php: qué
// cursos, eventos y productos ven los promotores en el Kit (y pagan comisión).
// Excluir = «Sin comisión» (comision_reglas.excluir): se oculta Y no paga.
// Lo gratuito nunca es elegible (comisiones_item_gratuito()). Buscador +
// filtros por tipo, estado y publicación; acciones en lote sobre lo filtrado.
require_once __DIR__ . '/../../backend/kit_promotor.php';
kit_promotor_asegurar_esquema($conn);
$keTodos = kit_promotor_todos($conn);
$keH = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$keEstados = [
    'elegible' => ['Elegible', '#198754', 'Lo ven los promotores y paga comisión.'],
    'excluido' => ['Excluido', '#dc3545', 'Sin comisión: oculto para promotores y no paga.'],
    'gratis' => ['Gratis / sin precio', '#6c757d', 'Lo gratuito (o con precio $0) nunca genera comisión.'],
    'oculto' => ['No publicado', '#6c757d', 'Aparecerá cuando lo publiques.'],
    'terminado' => ['Terminado', '#6c757d', 'El evento ya pasó.'],
    'sin_comision' => ['Sin comisión vigente', '#b35c00', 'Comisión general apagada y sin específica vigente.'],
];
$keEditar = ['curso' => 'contenido_form.php?tipo=curso&id=', 'evento' => 'contenido_form.php?tipo=evento&id=', 'producto' => 'producto_form.php?id='];
$keConteo = array_count_values(array_column($keTodos, 'estado'));
usort($keTodos, fn($a, $b) => [$a['estado'] !== 'elegible', $a['_tipo'], mb_strtolower($a['titulo'])] <=> [$b['estado'] !== 'elegible', $b['_tipo'], mb_strtolower($b['titulo'])]);
$keAbierta = true; // Abierta siempre, como en el wireframe del programa.
?>
<div class="accordion-item" id="elegibles"><h2 class="accordion-header"><button class="accordion-button<?= $keAbierta ? '' : ' collapsed' ?>" data-bs-toggle="collapse" data-bs-target="#ele">Contenidos para promotores <span class="badge bg-success ms-2"><?= (int) ($keConteo['elegible'] ?? 0) ?> elegibles · <?= (int) ($keConteo['excluido'] ?? 0) ?> excluido<?= (int) ($keConteo['excluido'] ?? 0) === 1 ? '' : 's' ?></span></button></h2>
<div id="ele" class="accordion-collapse collapse<?= $keAbierta ? ' show' : '' ?>"><div class="accordion-body">
  <p class="small fw-semibold mb-1">Un solo switch maestro determina la presencia en el kit y en los enlaces para compartir.</p>
  <p class="small text-muted mb-2">Decide qué cursos, eventos y productos pueden promover los usuarios en <strong>Mi espacio → Promueve y gana → Kit de promotor</strong>. Excluir uno lo oculta para los promotores <strong>y</strong> hace que no pague comisión. Lo gratuito nunca es elegible.</p>
  <div class="d-flex flex-wrap gap-2 align-items-center mb-2" id="keFiltros">
    <input type="search" class="form-control form-control-sm" id="keBuscar" style="max-width:240px" placeholder="Buscar por nombre…" autocomplete="off" aria-label="Buscar">
    <select class="form-select form-select-sm" id="keTipo" style="max-width:150px" aria-label="Tipo">
      <option value="">Todos los tipos</option>
      <?php foreach (KIT_PROMOTOR_TIPOS as $t => $tn): ?><option value="<?= $t ?>"><?= $tn ?>s</option><?php endforeach; ?>
    </select>
    <select class="form-select form-select-sm" id="keEstado" style="max-width:200px" aria-label="Estado">
      <option value="">Todos los estados</option>
      <?php foreach ($keEstados as $e => [$et]): ?><option value="<?= $e ?>"><?= $et ?> (<?= (int) ($keConteo[$e] ?? 0) ?>)</option><?php endforeach; ?>
    </select>
    <div class="form-check form-switch mb-0 ms-1">
      <input class="form-check-input" type="checkbox" id="keSoloPublicados" checked>
      <label class="form-check-label small" for="keSoloPublicados">Solo publicados</label>
    </div>
    <span class="small text-muted ms-auto" id="keContador"></span>
  </div>
  <form method="post" id="keLote" class="d-flex flex-wrap gap-2 mb-2">
    <?= csrf_field() ?><input type="hidden" name="accion" value="elegible"><input type="hidden" name="valor" id="keLoteValor">
    <span id="keLoteItems"></span>
    <button type="button" class="btn btn-sm btn-outline-danger" data-ke-lote="0">Excluir los filtrados</button>
    <button type="button" class="btn btn-sm btn-outline-success" data-ke-lote="1">Hacer elegibles los filtrados</button>
  </form>
  <div class="table-responsive"><table class="table table-sm align-middle small mb-0" data-sin-filtros>
    <thead><tr><th>Contenido</th><th>Estado</th><th>Comisión aplicable</th><th class="text-center">Elegible</th><th></th></tr></thead>
    <tbody id="keFilas">
      <?php foreach ($keTodos as $f): $clave = $f['_tipo'] . ':' . (int) $f['id']; [$et, $ec, $ed] = $keEstados[$f['estado']]; $bloqueado = $f['estado'] === 'gratis'; $esExcluido = $f['estado'] === 'excluido'; ?>
        <tr class="pf-ke-fila" data-tipo="<?= $f['_tipo'] ?>" data-estado="<?= $f['estado'] ?>" data-publicado="<?= (int) $f['activo'] ?>" data-buscar="<?= $keH(mb_strtolower($f['titulo'])) ?>" data-clave="<?= $clave ?>" data-gratis="<?= $bloqueado ? 1 : 0 ?>">
          <td><a href="<?= $keEditar[$f['_tipo']] . (int) $f['id'] ?>" class="fw-semibold text-decoration-none"><?= $keH($f['titulo']) ?></a><div class="text-muted" style="font-size:.75rem;"><?= KIT_PROMOTOR_TIPOS[$f['_tipo']] ?><?= $bloqueado ? ' · <i class="bi bi-lock"></i> candado' : '' ?></div></td>
          <td><span class="badge" style="background:<?= $ec ?>;color:#fff;" title="<?= $keH($ed) ?>"><?= $et ?></span></td>
          <td><?= $f['comision_pct'] !== null ? rtrim(rtrim(number_format((float) $f['comision_pct'], 2), '0'), '.') . '%' : '—' ?></td>
          <td class="text-center">
            <?php if ($bloqueado): ?>
              <span class="text-muted" title="Lo gratuito nunca es elegible"><i class="bi bi-lock"></i></span>
            <?php else: ?>
              <form method="post" class="m-0 d-inline-block"><?= csrf_field() ?><input type="hidden" name="accion" value="elegible"><input type="hidden" name="items[]" value="<?= $clave ?>"><input type="hidden" name="valor" value="<?= $esExcluido ? 1 : 0 ?>">
                <div class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" role="switch" <?= $esExcluido ? '' : 'checked' ?> onchange="this.form.submit()" aria-label="Elegible para promotores"></div>
              </form>
            <?php endif; ?>
          </td>
          <td class="text-nowrap"><a class="btn btn-sm btn-outline-success" href="kit_promotor.php?tipo=<?= $f['_tipo'] ?>&amp;id=<?= (int) $f['id'] ?>">📣 Kit</a></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="small text-muted d-none mt-2 mb-0" id="keSinResultados">Nada coincide con los filtros.</p>
</div></div></div>
<script>
(function () {
  var buscar = document.getElementById('keBuscar'), tipo = document.getElementById('keTipo'), estado = document.getElementById('keEstado'), pub = document.getElementById('keSoloPublicados');
  var CLAVE = 'pfKeFiltros';
  function n(v) { return v.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim(); }
  function visibles() { return [].filter.call(document.querySelectorAll('.pf-ke-fila'), function (tr) { return !tr.classList.contains('d-none'); }); }
  function aplicar() {
    var q = n(buscar.value), k = 0;
    document.querySelectorAll('.pf-ke-fila').forEach(function (tr) {
      var ok = (!q || n(tr.dataset.buscar).includes(q)) && (!tipo.value || tr.dataset.tipo === tipo.value)
        && (!estado.value || tr.dataset.estado === estado.value) && (!pub.checked || tr.dataset.publicado === '1');
      tr.classList.toggle('d-none', !ok); if (ok) k++;
    });
    document.getElementById('keContador').textContent = k + ' mostrados';
    document.getElementById('keSinResultados').classList.toggle('d-none', k > 0);
    try { sessionStorage.setItem(CLAVE, JSON.stringify({ q: buscar.value, t: tipo.value, e: estado.value, p: pub.checked })); } catch (e) {}
  }
  try { var g = JSON.parse(sessionStorage.getItem(CLAVE) || 'null'); if (g) { buscar.value = g.q || ''; tipo.value = g.t || ''; estado.value = g.e || ''; pub.checked = g.p !== false; } } catch (e) {}
  [buscar, tipo, estado, pub].forEach(function (el) { el.addEventListener(el === buscar ? 'input' : 'change', aplicar); });
  buscar.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
  document.querySelectorAll('[data-ke-lote]').forEach(function (b) {
    b.addEventListener('click', function () {
      var filas = visibles().filter(function (tr) { return tr.dataset.gratis !== '1'; });
      var excluir = b.dataset.keLote === '0';
      if (!filas.length) return;
      if (!confirm((excluir ? '¿Excluir ' : '¿Hacer elegibles ') + filas.length + ' contenidos?' + (excluir ? ' Dejarán de verse para promotores y no pagarán comisión.' : ''))) return;
      var cont = document.getElementById('keLoteItems'); cont.innerHTML = '';
      filas.forEach(function (tr) { var i = document.createElement('input'); i.type = 'hidden'; i.name = 'items[]'; i.value = tr.dataset.clave; cont.appendChild(i); });
      document.getElementById('keLoteValor').value = b.dataset.keLote;
      document.getElementById('keLote').submit();
    });
  });
  aplicar();
  function abrirSiHash() { if (location.hash === '#elegibles' && window.bootstrap) bootstrap.Collapse.getOrCreateInstance(document.getElementById('ele'), { toggle: false }).show(); }
  window.addEventListener('load', abrirSiHash); window.addEventListener('hashchange', abrirSiHash);
})();
</script>
