<?php
// Bloque reutilizable dentro de curso/evento/producto. Espera:
// $promocionEmbebida (array), $promocionTipoItem (string).
// Incluye también la «Comisión específica para promotores» (campos en
// _comision_especifica_campos.php; se guarda desde promocion_embebida_guardar()).
require_once __DIR__ . '/../../backend/comisiones.php';
$comCfg = comisiones_config($conn);
$comRegla = !empty($id) ? comisiones_regla($conn, $promocionTipoItem, (int) $id) : null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['com_presente'])) { // volvió con error: conservar lo escrito
    $comRegla = ['activo' => isset($_POST['com_especifica']) ? 1 : 0, 'excluir' => isset($_POST['com_excluir']) ? 1 : 0,
        'porcentaje' => trim((string) ($_POST['com_pct'] ?? '')) === '' ? null : (float) $_POST['com_pct'],
        'vigencia_desde' => str_replace('T', ' ', (string) ($_POST['com_desde'] ?? '')) ?: null, 'vigencia_hasta' => str_replace('T', ' ', (string) ($_POST['com_hasta'] ?? '')) ?: null];
}
$comEstado = comisiones_regla_estado($comRegla);
$pe = $promocionEmbebida;
$promoCamposDeshabilitados = empty($pe['activo']);
$precioRegularOferta = (float) ($promocionPrecioRegular ?? 0);
$precioActualOferta = '';
if (!empty($pe['id']) || !empty($pe['valor'])) {
    $precioActualOferta = ($pe['tipo_descuento'] ?? '') === 'precio_fijo'
        ? (float) $pe['valor']
        : round($precioRegularOferta * (1 - ((float) $pe['valor'] / 100)), 2);
}
?>
<details class="col-12 pf-editor-collapsible" <?= !empty($pe['activo']) || $comEstado !== 'apagada' ? 'open' : '' ?>>
  <summary><strong>🏷️ Promoción pública o preventa</strong><span>Descuento visible para todo el público</span></summary>
  <div class="row g-3 p-3 pt-2">
    <div class="col-12 form-check form-switch ms-2">
      <input type="checkbox" class="form-check-input" role="switch" name="promo_activa" id="promo_activa" <?= !empty($pe['activo']) ? 'checked' : '' ?>>
      <label class="form-check-label" for="promo_activa">Activar oferta pública</label>
    </div>
    <div class="col-md-4"><label class="form-label">Modalidad</label><select class="form-select" name="promo_modalidad" data-promo-field <?= $promoCamposDeshabilitados ? 'disabled' : '' ?>>
      <option value="promocion" <?= ($pe['modalidad'] ?? '') === 'promocion' ? 'selected' : '' ?>>Promoción</option>
      <?php if ($promocionTipoItem === 'curso'): ?><option value="preventa" <?= ($pe['modalidad'] ?? '') === 'preventa' ? 'selected' : '' ?>>Preventa</option><?php endif; ?>
    </select></div>
    <div class="col-md-8"><label class="form-label">Nombre visible</label><input class="form-control" name="promo_nombre" value="<?= htmlspecialchars((string) ($pe['nombre'] ?? '')) ?>" placeholder="Ej. Preventa fundadores" data-promo-field <?= $promoCamposDeshabilitados ? 'disabled' : '' ?>></div>
    <input type="hidden" name="promo_tipo_descuento" value="precio_fijo" data-promo-field <?= $promoCamposDeshabilitados ? 'disabled' : '' ?>>
    <div class="col-md-4">
      <label class="form-label" for="promo_precio_regular">Precio regular (tachado)</label>
      <div class="input-group"><span class="input-group-text">$</span><input type="number" step="0.01" min="0.01" class="form-control" name="promo_precio_regular" id="promo_precio_regular" value="<?= $precioRegularOferta > 0 ? htmlspecialchars(number_format($precioRegularOferta, 2, '.', '')) : '' ?>" data-promo-field <?= $promoCamposDeshabilitados ? 'disabled' : '' ?>></div>
    </div>
    <div class="col-md-4">
      <label class="form-label" for="promo_valor">Precio actual de la oferta</label>
      <div class="input-group"><span class="input-group-text">$</span><input type="number" step="0.01" min="0" class="form-control" name="promo_valor" id="promo_valor" value="<?= $precioActualOferta === '' ? '' : htmlspecialchars(number_format((float) $precioActualOferta, 2, '.', '')) ?>" data-promo-field <?= $promoCamposDeshabilitados ? 'disabled' : '' ?>></div>
    </div>
    <div class="col-md-4 form-check form-switch mt-5 ps-5">
      <input type="checkbox" class="form-check-input" role="switch" name="promo_combinable" id="promo_combinable" <?= !empty($pe['combinable']) ? 'checked' : '' ?> data-promo-field <?= $promoCamposDeshabilitados ? 'disabled' : '' ?>>
      <label class="form-check-label" for="promo_combinable">Acumular con membresía/cupón</label>
    </div>
    <div class="col-md-6"><label class="form-label">Inicio (opcional)</label><input type="datetime-local" class="form-control" name="promo_fecha_inicio" value="<?= htmlspecialchars(str_replace(' ', 'T', substr((string) ($pe['fecha_inicio'] ?? ''), 0, 16))) ?>" data-promo-field <?= $promoCamposDeshabilitados ? 'disabled' : '' ?>></div>
    <div class="col-md-6"><label class="form-label">Fin (opcional)</label><input type="datetime-local" class="form-control" name="promo_fecha_fin" value="<?= htmlspecialchars(str_replace(' ', 'T', substr((string) ($pe['fecha_fin'] ?? ''), 0, 16))) ?>" data-promo-field <?= $promoCamposDeshabilitados ? 'disabled' : '' ?>></div>
    <div class="col-12">
      <div class="rounded border bg-light p-3" aria-live="polite">
        <span class="text-muted text-decoration-line-through me-2" id="promo_vista_regular"></span>
        <strong class="fs-5" id="promo_vista_actual"></strong>
        <span class="badge ms-2 pf-badge-promocion" id="promo_vista_badge"></span>
      </div>
      <div class="form-text mt-2">Así se verá el precio en detalle, landing y checkout. En preventa, quienes compren reciben automáticamente los módulos conforme se publiquen.</div>
    </div>
  </div>
  <div class="row g-3 p-3 pt-3 mx-0 border-top" id="comisionEspecifica">
    <div class="col-12 d-flex flex-wrap align-items-center gap-2">
      <strong>💸 Comisión específica para promotores</strong>
      <?php $comEtiquetas = ['apagada' => ['Usa la general', '#6c757d'], 'vigente' => ['Específica vigente', '#198754'], 'programada' => ['Específica programada', '#0d6efd'], 'vencida' => ['Específica vencida: usa la general', '#b35c00'], 'excluido' => ['Sin comisión', '#dc3545']]; ?>
      <span class="badge" style="background:<?= $comEtiquetas[$comEstado][1] ?>;color:#fff;"><?= $comEtiquetas[$comEstado][0] ?></span>
      <a href="comisiones.php#reg" class="small ms-auto" target="_blank">Ver todas en Comisiones</a>
    </div>
    <?php $comIdPrefijo = 'comForm'; include __DIR__ . '/_comision_especifica_campos.php'; ?>
  </div>
</details>
<script>
(function () {
  const regular = document.getElementById('promo_precio_regular');
  const actual = document.getElementById('promo_valor');
  const activa = document.getElementById('promo_activa');
  const precioPrincipal = document.querySelector('input[name="precio"]');
  const modalidad = document.querySelector('select[name="promo_modalidad"]');
  const salidaRegular = document.getElementById('promo_vista_regular');
  const salidaActual = document.getElementById('promo_vista_actual');
  const salidaBadge = document.getElementById('promo_vista_badge');
  const moneda = (valor) => Number(valor || 0).toLocaleString('es-MX', { style: 'currency', currency: 'MXN' });
  function actualizarVista() {
    salidaRegular.textContent = moneda(regular.value);
    salidaActual.textContent = moneda(actual.value);
    salidaBadge.textContent = modalidad && modalidad.value === 'preventa' ? 'Preventa' : '🏷️ Promoción';
  }
  regular.addEventListener('input', function () {
    if (precioPrincipal) precioPrincipal.value = regular.value;
    actualizarVista();
  });
  if (precioPrincipal) precioPrincipal.addEventListener('input', function () {
    regular.value = precioPrincipal.value;
    actualizarVista();
  });
  actual.addEventListener('input', actualizarVista);
  if (modalidad) modalidad.addEventListener('change', actualizarVista);
  activa.addEventListener('change', function () {
    document.querySelectorAll('[data-promo-field]').forEach(function (campo) {
      campo.disabled = !activa.checked;
    });
    if (activa.checked && !regular.value && precioPrincipal) regular.value = precioPrincipal.value;
    actualizarVista();
  });
  actualizarVista();
})();
</script>
