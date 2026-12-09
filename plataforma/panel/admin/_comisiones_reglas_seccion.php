<?php
// Sección «Comisiones específicas por contenido» de panel/admin/comisiones.php:
// centro de control de TODOS los contenidos comisionables (no solo los que ya
// tienen regla). Es la única superficie para porcentaje y vigencia; en el
// formulario de cada curso/evento/producto solo queda el switch «Elegible
// para promotores» (_promocion_embebida.php). El estado de cada fila sale de
// comisiones_estado_item() — el mismo cálculo que usan el kit y los pagos.
// Las reglas de contenidos borrados se listan como «Contenido eliminado».
$crItems = $conn->query(
    "SELECT 'curso' tipo, id, titulo nombre, activo, precio FROM cursos
     UNION ALL SELECT 'evento', id, titulo, activo, precio FROM eventos
     UNION ALL SELECT 'producto', id, nombre, activo, precio FROM productos
     UNION ALL SELECT 'membresia', id, nombre, activo, precio FROM membresias
     ORDER BY activo DESC, nombre"
)->fetch_all(MYSQLI_ASSOC);
$crTipos = ['curso' => 'Curso', 'evento' => 'Evento', 'producto' => 'Producto', 'membresia' => 'Membresía'];
$crEditar = ['curso' => 'contenido_form.php?tipo=curso&id=', 'evento' => 'contenido_form.php?tipo=evento&id=', 'producto' => 'producto_form.php?id=', 'membresia' => 'membresia_form.php?id='];
$crEstados = [
    'general' => ['Usa comisión general', '#e6f4ea', '#1e7d3c'],
    'vigente' => ['Específica vigente', '#d1f0dd', '#146c43'],
    'plan' => ['Usa plan v1.1', '#e7f1ff', '#0a58ca'],
    'programada' => ['Específica programada', '#dbe7ff', '#0a58ca'],
    'vencida' => ['Vencida: usa la general', '#fff1d6', '#8a5300'],
    'sin_comision' => ['Sin comisión vigente', '#fff1d6', '#8a5300'],
    'excluido' => ['Excluido', '#f8d7da', '#b02a37'],
    'gratis' => ['Gratis / sin precio', '#ececec', '#555'],
    'eliminado' => ['Contenido eliminado', '#ececec', '#555'],
];
$crH = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$crFecha = static fn($v) => $v ? date('d/m/Y H:i', strtotime((string) $v)) : '';
$crPct = static fn($v) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 2), '0'), '.') . '%';

$crFilas = [];
$crVistos = [];
foreach ($crItems as $it) {
    $e = comisiones_estado_item($conn, $it['tipo'], (int) $it['id'], $cfg);
    $clave = $it['tipo'] . ':' . (int) $it['id'];
    $crVistos[$clave] = true;
    $crFilas[] = ['clave' => $clave, 'tipo' => $it['tipo'], 'id' => (int) $it['id'], 'nombre' => $it['nombre'], 'publicado' => (int) $it['activo']] + $e;
}
// Reglas huérfanas (el contenido ya no existe).
foreach ($conn->query('SELECT * FROM comision_reglas')->fetch_all(MYSQLI_ASSOC) as $r) {
    $clave = $r['tipo'] . ':' . (int) $r['item_id'];
    if (isset($crVistos[$clave])) continue;
    $crFilas[] = ['clave' => $clave, 'tipo' => $r['tipo'], 'id' => (int) $r['item_id'], 'nombre' => 'Contenido eliminado (#' . (int) $r['item_id'] . ')', 'publicado' => 0,
        'estado' => 'eliminado', 'pct' => null, 'pct_futuro' => null, 'regla' => $r, 'elegible' => false];
}
$crOrden = ['plan' => 0, 'vigente' => 0, 'programada' => 1, 'vencida' => 2, 'general' => 3, 'sin_comision' => 4, 'excluido' => 5, 'gratis' => 6, 'eliminado' => 7];
usort($crFilas, fn($a, $b) => [$crOrden[$a['estado']], -$a['publicado'], mb_strtolower($a['nombre'])] <=> [$crOrden[$b['estado']], -$b['publicado'], mb_strtolower($b['nombre'])]);
$crConEspecifica = count(array_filter($crFilas, fn($f) => in_array($f['estado'], ['vigente', 'programada'], true)));
$crHuerfanas = count(array_filter($crFilas, fn($f) => $f['estado'] === 'eliminado'));
$crPre = (string) ($_GET['regla'] ?? ($_POST['contenido'] ?? ''));
$crAbierta = true; // Abierta siempre, como en el wireframe del programa.
// Datos que el panel lateral necesita por contenido (se rellenan al pulsar «Editar regla»).
$crDatos = [];
foreach ($crFilas as $f) {
    $r = $f['regla'];
    $crDatos[$f['clave']] = [
        'nombre' => $f['nombre'], 'tipo' => $crTipos[$f['tipo']] ?? $f['tipo'], 'estado' => $crEstados[$f['estado']][0],
        'ahora' => $f['estado'] === 'programada' ? $crPct($f['pct']) . ' → ' . $crPct($f['pct_futuro']) : $crPct($f['pct']),
        'regla_id' => $r ? (int) $r['id'] : 0, 'activo' => $r ? (int) $r['activo'] : 0, 'excluir' => $r ? (int) $r['excluir'] : 0,
        'pct' => $r && $r['porcentaje'] !== null ? (string) (float) $r['porcentaje'] : '',
        'desde' => $r && $r['vigencia_desde'] ? str_replace(' ', 'T', substr($r['vigencia_desde'], 0, 16)) : '',
        'hasta' => $r && $r['vigencia_hasta'] ? str_replace(' ', 'T', substr($r['vigencia_hasta'], 0, 16)) : '',
        'bloqueado' => in_array($f['estado'], ['gratis', 'eliminado'], true),
    ];
}
?>
<div class="accordion-item" id="reglas"><h2 class="accordion-header"><button class="accordion-button<?= $crAbierta ? '' : ' collapsed' ?>" data-bs-toggle="collapse" data-bs-target="#reg">Comisiones específicas por contenido <span class="badge bg-warning text-dark ms-2">Todos los contenidos</span><?php if ($crConEspecifica): ?> <span class="badge bg-success ms-1"><?= $crConEspecifica ?> con específica</span><?php endif; ?><?php if ($crHuerfanas): ?> <span class="badge bg-secondary ms-1"><?= $crHuerfanas ?> de contenido eliminado</span><?php endif; ?></button></h2>
<div id="reg" class="accordion-collapse collapse<?= $crAbierta ? ' show' : '' ?>"><div class="accordion-body">
  <p class="small text-muted">La regla vive aquí: activar, porcentaje y vigencia. La participación de cada contenido se decide con «Elegible para promotores» (arriba, en «Contenidos para promotores», o en la edición de cada curso, evento o producto). La específica tiene prioridad sobre la general mientras esté vigente.</p>
  <div class="row g-3">
    <div class="col-xl-8">
      <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
        <input type="search" class="form-control form-control-sm" id="crBuscar" style="max-width:220px" placeholder="Buscar en la tabla…" autocomplete="off" aria-label="Buscar">
        <select class="form-select form-select-sm" id="crTipo" style="max-width:160px" aria-label="Tipo">
          <option value="">Todos los tipos</option>
          <?php foreach ($crTipos as $t => $tn): ?><option value="<?= $t ?>"><?= $t === 'membresia' ? 'Membresías' : $tn . 's' ?></option><?php endforeach; ?>
        </select>
        <select class="form-select form-select-sm" id="crEstado" style="max-width:200px" aria-label="Estado">
          <option value="">Todos los estados</option>
          <?php foreach ($crEstados as $k => [$et]): ?><option value="<?= $k ?>"><?= $et ?></option><?php endforeach; ?>
        </select>
        <div class="form-check form-switch mb-0 ms-1"><input class="form-check-input" type="checkbox" id="crPublicados" checked><label class="form-check-label small" for="crPublicados">Solo publicados</label></div>
        <span class="small text-muted ms-auto" id="crContador"></span>
      </div>
      <div class="table-responsive" style="max-height:640px;overflow:auto;"><table class="table table-sm align-middle small mb-0" data-sin-filtros>
        <thead class="sticky-top bg-white"><tr><th>Contenido</th><th>Estado</th><th>% ahora</th><th>Vigencia</th><th class="text-center" title="Activar o pausar la comisión específica">Activa</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($crFilas as $f): [$et, $ebg, $efg] = $crEstados[$f['estado']]; $r = $f['regla']; ?>
            <tr class="pf-cr-fila" data-clave="<?= $crH($f['clave']) ?>" data-tipo="<?= $f['tipo'] ?>" data-estado="<?= $f['estado'] ?>" data-publicado="<?= $f['estado'] === 'eliminado' ? 1 : $f['publicado'] ?>" data-buscar="<?= $crH(mb_strtolower($f['nombre'])) ?>">
              <td>
                <?php if ($f['estado'] === 'eliminado'): ?><span class="text-muted"><?= $crH($f['nombre']) ?></span>
                <?php else: ?><a href="<?= $crEditar[$f['tipo']] . $f['id'] ?>" class="fw-semibold text-decoration-none"><?= $crH($f['nombre']) ?></a><?php endif; ?>
                <div class="text-muted" style="font-size:.75rem;"><?= $crTipos[$f['tipo']] ?? $f['tipo'] ?><?= !$f['publicado'] && $f['estado'] !== 'eliminado' ? ' · no publicado' : '' ?></div>
              </td>
              <td><span class="badge" style="background:<?= $ebg ?>;color:<?= $efg ?>;"><?= $et ?></span></td>
              <td class="text-nowrap fw-semibold"><?= $f['estado'] === 'programada' ? $crPct($f['pct']) . ' → ' . $crPct($f['pct_futuro']) : $crPct($f['pct']) ?></td>
              <td style="min-width:110px;"><?php
                if ($r && ($r['vigencia_desde'] || $r['vigencia_hasta']) && !(int) $r['excluir']) echo $crH(($crFecha($r['vigencia_desde']) ?: 'Ya') . ' → ' . ($crFecha($r['vigencia_hasta']) ?: 'sin fin'));
                elseif (in_array($f['estado'], ['vigente'], true)) echo 'Sin fecha de término';
                elseif (in_array($f['estado'], ['general', 'vencida', 'sin_comision'], true)) echo '<span class="text-muted">Mientras esté activa la general</span>';
                else echo '—';
              ?></td>
              <td class="text-center">
                <?php if ($r && !(int) $r['excluir'] && !in_array($f['estado'], ['gratis', 'eliminado'], true) && ($r['porcentaje'] !== null || (int) $r['activo'])): ?>
                  <form method="post" class="m-0 d-inline-block"><?= csrf_field() ?><input type="hidden" name="accion" value="regla_switch"><input type="hidden" name="regla_id" value="<?= (int) $r['id'] ?>">
                    <div class="form-check form-switch mb-0"><input type="checkbox" class="form-check-input" role="switch" name="activo" <?= (int) $r['activo'] ? 'checked' : '' ?> onchange="this.form.submit()" aria-label="Activar la comisión específica"></div>
                  </form>
                <?php elseif ($f['estado'] === 'gratis'): ?><span class="text-muted" title="Lo gratuito nunca genera comisión"><i class="bi bi-lock"></i></span>
                <?php else: ?><span class="text-muted">—</span><?php endif; ?>
              </td>
              <td class="text-nowrap text-end">
                <?php if ($f['estado'] === 'eliminado'): ?>
                  <form method="post" class="d-inline" onsubmit="return confirm('¿Limpiar esta regla? Su contenido ya no existe.')"><?= csrf_field() ?><input type="hidden" name="accion" value="regla_quitar"><input type="hidden" name="regla_id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm btn-outline-secondary">Limpiar</button></form>
                <?php elseif ($f['estado'] !== 'gratis'): ?>
                  <button type="button" class="btn btn-sm btn-link p-0 pf-cr-editar">Editar regla</button>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
      <p class="small text-muted d-none mt-2 mb-0" id="crSinResultados">Nada coincide con los filtros.</p>
    </div>

    <div class="col-xl-4">
      <div class="border rounded-3 p-3" style="position:sticky;top:1rem;background:#fffdf7;">
        <h3 class="h6 fw-bold mb-1">Editar regla específica</h3>
        <p class="small text-muted mb-3" id="crAyuda">Elige «Editar regla» en cualquier fila. Aquí se concentran porcentaje y vigencia.</p>
        <form method="post" class="row g-2" id="formComisionEspecifica">
          <?= csrf_field() ?><input type="hidden" name="accion" value="regla">
          <div class="col-12">
            <label class="form-label small fw-semibold mb-1" for="crContenido">Contenido</label>
            <select class="form-select form-select-sm" name="contenido" id="crContenido" required>
              <option value="">— Elige un contenido —</option>
              <?php foreach ($crTipos as $t => $tn): ?>
                <optgroup label="<?= $t === 'membresia' ? 'Membresías' : $tn . 's' ?>">
                  <?php foreach ($crFilas as $f): if ($f['tipo'] !== $t || in_array($f['estado'], ['gratis', 'eliminado'], true)) continue; ?>
                    <option value="<?= $crH($f['clave']) ?>"><?= $crH($f['nombre']) ?><?= $f['publicado'] ? '' : ' (no publicado)' ?></option>
                  <?php endforeach; ?>
                </optgroup>
              <?php endforeach; ?>
            </select>
          </div>
          <?php $comRegla = null; $comCfg = $cfg; $comIdPrefijo = 'cr'; $comCompacto = true; include __DIR__ . '/_comision_especifica_campos.php'; ?>
          <div class="col-12 d-flex justify-content-between small border-top pt-2 mt-2"><span class="text-muted">Estado</span><strong id="crEstadoActual">—</strong></div>
          <div class="col-12 d-flex justify-content-between small"><span class="text-muted">Comisión aplicable ahora</span><strong id="crAhora">—</strong></div>
          <div class="col-12 d-flex gap-2 mt-2">
            <button class="btn btn-warning fw-semibold">Guardar regla</button>
            <button type="button" class="btn btn-outline-secondary" id="crQuitar" disabled>Quitar</button>
          </div>
        </form>
        <form method="post" id="crFormQuitar" class="d-none"><?= csrf_field() ?><input type="hidden" name="accion" value="regla_quitar"><input type="hidden" name="regla_id" id="crQuitarId"></form>
      </div>
    </div>
  </div>
</div></div></div>
<script>
(function () {
  var DATOS = <?= json_encode($crDatos, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
  var f = document.getElementById('formComisionEspecifica'); if (!f) return;
  var sel = document.getElementById('crContenido');
  var buscar = document.getElementById('crBuscar'), tipo = document.getElementById('crTipo'), estado = document.getElementById('crEstado'), pub = document.getElementById('crPublicados');
  var CLAVE = 'pfCrFiltros';
  function n(v) { return (v || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim(); }
  function filtrar() {
    var q = n(buscar.value), k = 0;
    document.querySelectorAll('.pf-cr-fila').forEach(function (tr) {
      var ok = (!q || n(tr.dataset.buscar).includes(q)) && (!tipo.value || tr.dataset.tipo === tipo.value)
        && (!estado.value || tr.dataset.estado === estado.value) && (!pub.checked || tr.dataset.publicado === '1');
      tr.classList.toggle('d-none', !ok); if (ok) k++;
    });
    document.getElementById('crContador').textContent = k + ' mostrados';
    document.getElementById('crSinResultados').classList.toggle('d-none', k > 0);
    try { sessionStorage.setItem(CLAVE, JSON.stringify({ q: buscar.value, t: tipo.value, e: estado.value, p: pub.checked })); } catch (e) {}
  }
  try { var g = JSON.parse(sessionStorage.getItem(CLAVE) || 'null'); if (g) { buscar.value = g.q || ''; tipo.value = g.t || ''; estado.value = g.e || ''; pub.checked = g.p !== false; } } catch (e) {}
  [buscar, tipo, estado, pub].forEach(function (el) { el.addEventListener(el === buscar ? 'input' : 'change', filtrar); });
  buscar.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });

  // Carga en el panel lateral la regla del contenido elegido.
  function cargar(clave, desplazar) {
    var d = DATOS[clave];
    sel.value = d ? clave : '';
    f.querySelector('[name=com_especifica]').checked = !!(d && d.activo);
    f.querySelector('[name=com_pct]').value = d ? d.pct : '';
    f.querySelector('[name=com_desde]').value = d ? d.desde : '';
    f.querySelector('[name=com_hasta]').value = d ? d.hasta : '';
    document.getElementById('crEstadoActual').textContent = d ? d.estado : '—';
    document.getElementById('crAhora').textContent = d ? d.ahora : '—';
    document.getElementById('crAyuda').textContent = d ? d.tipo + ' · ' + d.nombre : 'Elige «Editar regla» en cualquier fila. Aquí se concentran porcentaje y vigencia.';
    var q = document.getElementById('crQuitar'); q.disabled = !(d && d.regla_id && (d.pct !== '' || d.activo || d.desde || d.hasta));
    document.getElementById('crQuitarId').value = d ? d.regla_id : '';
    document.querySelectorAll('.pf-cr-fila').forEach(function (tr) { tr.classList.toggle('table-warning', tr.dataset.clave === clave); });
    if (desplazar && window.innerWidth < 1200) f.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
  document.querySelectorAll('.pf-cr-editar').forEach(function (b) {
    b.addEventListener('click', function () { cargar(b.closest('tr').dataset.clave, true); });
  });
  sel.addEventListener('change', function () { cargar(sel.value, false); });
  document.getElementById('crQuitar').addEventListener('click', function () {
    if (confirm('¿Quitar la regla específica? El contenido vuelve a la comisión general y su elegibilidad no cambia.')) document.getElementById('crFormQuitar').submit();
  });
  filtrar();
  var pre = <?= json_encode($crPre, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
  if (pre && DATOS[pre]) cargar(pre, false);
  function abrirSiHash() { if ((location.hash === '#reg' || location.hash === '#reglas') && window.bootstrap) bootstrap.Collapse.getOrCreateInstance(document.getElementById('reg'), { toggle: false }).show(); }
  window.addEventListener('load', abrirSiHash); window.addEventListener('hashchange', abrirSiHash);
})();
</script>
