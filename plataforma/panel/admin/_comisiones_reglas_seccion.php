<?php
// Sección «Comisiones específicas» de panel/admin/comisiones.php: alta/edición
// con selector de contenido (mismos campos que el formulario de cada
// contenido: _comision_especifica_campos.php), lista con switch, editar y quitar.
$crItems = $conn->query(
    "SELECT 'curso' tipo, id, titulo nombre, activo FROM cursos WHERE gratuito = 0
     UNION ALL SELECT 'evento', id, titulo, activo FROM eventos WHERE gratuito = 0
     UNION ALL SELECT 'producto', id, nombre, activo FROM productos WHERE precio > 0
     UNION ALL SELECT 'membresia', id, nombre, activo FROM membresias WHERE precio > 0
     ORDER BY activo DESC, nombre"
)->fetch_all(MYSQLI_ASSOC);
$crNombres = [];
foreach ($crItems as $it) $crNombres[$it['tipo'] . ':' . $it['id']] = $it['nombre'];
$crReglas = $conn->query('SELECT * FROM comision_reglas ORDER BY updated_at DESC, id DESC')->fetch_all(MYSQLI_ASSOC);
$crTipos = ['curso' => 'Curso', 'evento' => 'Evento', 'producto' => 'Producto', 'membresia' => 'Membresía'];
$crEditar = ['curso' => 'contenido_form.php?tipo=curso&id=', 'evento' => 'contenido_form.php?tipo=evento&id=', 'producto' => 'producto_form.php?id=', 'membresia' => 'membresia_form.php?id='];
$crEstados = ['apagada' => ['Apagada (usa la general)', '#6c757d'], 'vigente' => ['Vigente', '#198754'], 'programada' => ['Programada', '#0d6efd'], 'vencida' => ['Vencida (usa la general)', '#b35c00'], 'excluido' => ['Sin comisión', '#dc3545']];
$crH = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$crFecha = static fn($v) => $v ? date('d/m/Y H:i', strtotime((string) $v)) : '';
?>
<div class="accordion-item"><h2 class="accordion-header"><button class="accordion-button collapsed" data-bs-toggle="collapse" data-bs-target="#reg">Comisiones específicas por contenido <span class="badge bg-secondary ms-2"><?= count($crReglas) ?></span></button></h2>
<div id="reg" class="accordion-collapse collapse<?= in_array($_POST['accion'] ?? '', ['regla', 'regla_switch', 'regla_quitar'], true) ? ' show' : '' ?>"><div class="accordion-body">
  <p class="small text-muted">La específica tiene prioridad sobre la general mientras esté activa y dentro de su vigencia. También se configura desde el formulario de cada curso, evento o producto (sección «Promoción pública o preventa»).</p>
  <form method="post" class="row g-3 border rounded p-2 mx-0 mb-3" id="formComisionEspecifica">
    <?= csrf_field() ?><input type="hidden" name="accion" value="regla">
    <div class="col-12">
      <label class="form-label" for="crContenido">Contenido</label>
      <input type="search" class="form-control form-control-sm mb-1" id="crBuscar" placeholder="Filtrar la lista…" autocomplete="off">
      <select class="form-select" name="contenido" id="crContenido" required>
        <option value="">— Elige curso, evento, producto o membresía —</option>
        <?php foreach ($crTipos as $t => $tn): ?>
          <optgroup label="<?= $tn ?>s">
            <?php foreach ($crItems as $it): if ($it['tipo'] !== $t) continue; ?>
              <option value="<?= $t . ':' . (int) $it['id'] ?>"><?= $crH($it['nombre']) ?><?= (int) $it['activo'] ? '' : ' (oculto)' ?></option>
            <?php endforeach; ?>
          </optgroup>
        <?php endforeach; ?>
      </select>
    </div>
    <?php $comRegla = null; $comCfg = $cfg; $comIdPrefijo = 'cr'; include __DIR__ . '/_comision_especifica_campos.php'; ?>
    <div class="col-12 d-flex gap-2"><button class="btn btn-primary">Guardar comisión específica</button><button type="reset" class="btn btn-outline-secondary" id="crLimpiar">Limpiar</button></div>
  </form>
  <div class="table-responsive"><table class="table align-middle small">
    <thead><tr><th>Contenido</th><th>Estado</th><th>%</th><th>Vigencia</th><th>Activa</th><th></th></tr></thead>
    <tbody>
      <?php foreach ($crReglas as $r): $clave = $r['tipo'] . ':' . $r['item_id']; $est = comisiones_regla_estado($r); ?>
        <tr>
          <td><span class="badge bg-light text-dark border"><?= $crTipos[$r['tipo']] ?? $r['tipo'] ?></span> <a href="<?= $crEditar[$r['tipo']] . (int) $r['item_id'] ?>#comisionEspecifica"><?= $crH($crNombres[$clave] ?? ('#' . $r['item_id'] . ' (gratis o eliminado)')) ?></a></td>
          <td><span class="badge" style="background:<?= $crEstados[$est][1] ?>;color:#fff;"><?= $crEstados[$est][0] ?></span></td>
          <td><?= (int) $r['excluir'] ? '—' : ($r['porcentaje'] === null ? 'General (' . (float) $cfg['porcentaje_default'] . ')' : (float) $r['porcentaje']) . '%' ?></td>
          <td class="text-nowrap"><?= $r['vigencia_desde'] || $r['vigencia_hasta'] ? $crH(($crFecha($r['vigencia_desde']) ?: 'Siempre') . ' → ' . ($crFecha($r['vigencia_hasta']) ?: 'sin fin')) : 'Siempre' ?></td>
          <td>
            <?php if (!(int) $r['excluir']): ?>
              <form method="post" class="m-0"><?= csrf_field() ?><input type="hidden" name="accion" value="regla_switch"><input type="hidden" name="regla_id" value="<?= (int) $r['id'] ?>">
                <div class="form-check form-switch mb-0"><input type="checkbox" class="form-check-input" role="switch" name="activo" <?= (int) $r['activo'] ? 'checked' : '' ?> onchange="this.form.submit()" aria-label="Activar comisión específica"></div>
              </form>
            <?php endif; ?>
          </td>
          <td class="text-nowrap">
            <button type="button" class="btn btn-sm btn-outline-primary pf-cr-editar" data-regla="<?= $crH(json_encode(['contenido' => $clave, 'activo' => (int) $r['activo'], 'excluir' => (int) $r['excluir'], 'pct' => $r['porcentaje'] === null ? '' : (string) (float) $r['porcentaje'], 'desde' => $r['vigencia_desde'] ? str_replace(' ', 'T', substr($r['vigencia_desde'], 0, 16)) : '', 'hasta' => $r['vigencia_hasta'] ? str_replace(' ', 'T', substr($r['vigencia_hasta'], 0, 16)) : ''])) ?>">Editar</button>
            <form method="post" class="d-inline" onsubmit="return confirm('¿Quitar esta regla? El contenido volverá a usar la comisión general.')"><?= csrf_field() ?><input type="hidden" name="accion" value="regla_quitar"><input type="hidden" name="regla_id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm btn-outline-danger">Quitar</button></form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$crReglas): ?><tr><td colspan="6" class="text-muted text-center">Todos los contenidos usan la comisión general.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div></div></div>
<script>
(function () {
  var f = document.getElementById('formComisionEspecifica'); if (!f) return;
  var sel = document.getElementById('crContenido'), buscar = document.getElementById('crBuscar');
  function n(v) { return v.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); }
  buscar.addEventListener('input', function () {
    var q = n(buscar.value.trim());
    sel.querySelectorAll('option[value]:not([value=""])').forEach(function (o) { o.hidden = q && !n(o.textContent).includes(q); });
  });
  buscar.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
  document.querySelectorAll('.pf-cr-editar').forEach(function (b) {
    b.addEventListener('click', function () {
      var d = JSON.parse(b.dataset.regla);
      sel.value = d.contenido;
      f.querySelector('[name=com_especifica]').checked = !!d.activo;
      f.querySelector('[name=com_excluir]').checked = !!d.excluir;
      f.querySelector('[name=com_pct]').value = d.pct;
      f.querySelector('[name=com_desde]').value = d.desde;
      f.querySelector('[name=com_hasta]').value = d.hasta;
      f.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  });
  // Si llegan con #reg, abrir la sección.
  function abrirSiHash() { if (location.hash === '#reg' && window.bootstrap) bootstrap.Collapse.getOrCreateInstance(document.getElementById('reg'), { toggle: false }).show(); }
  window.addEventListener('load', abrirSiHash);
  window.addEventListener('hashchange', abrirSiHash);
})();
</script>
