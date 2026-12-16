<?php
// Bloque reutilizable dentro de curso/evento/producto. Espera:
// $promocionEmbebida (array), $promocionTipoItem (string).
// Incluye también el switch «Elegible para promotores»: el ÚNICO control de
// comisiones en el formulario del contenido. Escribe comision_reglas.excluir
// (el mismo campo que Admin → Comisiones → «Contenidos para promotores»).
// Porcentaje, vigencia y reglas específicas viven solo en Admin → Comisiones.
require_once __DIR__ . '/../../backend/comisiones.php';
$comCfg = comisiones_config($conn);
$comItemId = !empty($id) ? (int) $id : 0;
$comInfo = $comItemId ? comisiones_estado_item($conn, $promocionTipoItem, $comItemId, $comCfg) : null;
$comElegible = $comInfo ? $comInfo['elegible'] : true;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['com_elegible_presente'])) $comElegible = isset($_POST['com_elegible']); // volvió con error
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
<details class="col-12 pf-editor-collapsible" <?= !empty($pe['activo']) || ($comInfo && in_array($comInfo['estado'], ['vigente', 'programada', 'excluido'], true)) ? 'open' : '' ?>>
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
  <div class="p-3 pt-0" id="comisionEspecifica">
    <?php $comGratis = $comInfo && $comInfo['estado'] === 'gratis'; ?>
    <div class="border rounded-3 p-3 d-flex flex-wrap align-items-center gap-3" style="background:#fffbf0;border-color:#f3dca8 !important;">
      <div class="flex-grow-1" style="min-width:240px;">
        <label class="fw-semibold mb-0" for="comElegible">Elegible para promotores</label>
        <div class="small text-muted">Si está activo, este contenido aparece en Promueve y gana y puede generar comisión según la configuración de Programa de comisiones.</div>
        <?php if ($comInfo):
          // Misma lectura que la tabla central (comisiones_estado_item()).
          $comFmt = static fn($v) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, 2), '0'), '.') . '%';
          $comAhora = [
              'vigente' => $comFmt($comInfo['pct']) . ' · Específica',
              'general' => $comFmt($comInfo['pct']) . ' · General',
              'vencida' => $comFmt($comInfo['pct']) . ' · General (la específica venció)',
              'programada' => ($comInfo['pct'] === null ? 'Sin comisión' : $comFmt($comInfo['pct']) . ' · General') . ' → ' . $comFmt($comInfo['pct_futuro']) . ' desde ' . date('d/m/Y H:i', strtotime((string) ($comInfo['regla']['vigencia_desde'] ?? ''))),
              'sin_comision' => 'Sin comisión (la general está apagada)',
              'excluido' => 'Ninguna: excluido del programa',
              'gratis' => 'Ninguna: gratis o sin precio',
          ][$comInfo['estado']] ?? '—'; ?>
          <div class="small mt-1">Comisión aplicable ahora: <strong id="comAhora"><?= htmlspecialchars($comAhora) ?></strong></div>
        <?php endif; ?>
      </div>
      <?php if ($comGratis): ?>
        <div class="d-flex align-items-center gap-2 text-muted small">
          <i class="bi bi-lock-fill"></i> Gratis / sin precio
          <div class="form-check form-switch mb-0 fs-4"><input class="form-check-input" type="checkbox" role="switch" id="comElegible" disabled aria-label="Elegible para promotores (bloqueado: gratis o sin precio)"></div>
        </div>
      <?php else: ?>
        <div class="form-check form-switch mb-0 fs-4">
          <input type="hidden" name="com_elegible_presente" value="1">
          <input class="form-check-input" type="checkbox" role="switch" name="com_elegible" id="comElegible" <?= $comElegible ? 'checked' : '' ?> aria-label="Elegible para promotores">
        </div>
      <?php endif; ?>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
      <span class="form-text m-0"><i class="bi bi-info-circle"></i> El porcentaje y sus fechas se administran solo en Programa de comisiones.</span>
      <a class="btn btn-sm btn-outline-secondary" href="<?= htmlspecialchars('comisiones.php' . ($comItemId ? '?regla=' . urlencode($promocionTipoItem . ':' . $comItemId) : '') . '#reg') ?>" target="_blank">Gestionar porcentaje en Comisiones <i class="bi bi-box-arrow-up-right"></i></a>
    </div>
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
