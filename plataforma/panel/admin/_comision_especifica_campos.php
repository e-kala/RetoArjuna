<?php
// Campos de «Comisión específica» (porcentaje, vigencia, «Sin comisión»).
// Solo se usan en el panel «Editar regla» de panel/admin/comisiones.php
// (_comisiones_reglas_seccion.php): el formulario de cada contenido ya solo
// muestra el switch «Elegible para promotores». Se guardan con
// comisiones_regla_guardar_post() y se validan con comisiones_regla_validar_post()
// (backend/comisiones.php). Espera $comRegla (?array) y $comCfg (comision_config);
// $comIdPrefijo opcional para ids únicos en la página.
$comR = $comRegla ?? null;
$comP = $comIdPrefijo ?? 'com';
$comActiva = $comR && (int) $comR['activo'] === 1;
$comFecha = static fn($v) => $v ? htmlspecialchars(str_replace(' ', 'T', substr((string) $v, 0, 16))) : '';
$comCol = !empty($comCompacto) ? 'col-12' : 'col-md-4';
$comGeneral = rtrim(rtrim(number_format((float) $comCfg['porcentaje_default'], 2), '0'), '.');
?>
<input type="hidden" name="com_presente" value="1">
<div class="col-12 form-check form-switch ms-2">
  <input type="checkbox" class="form-check-input" role="switch" name="com_especifica" id="<?= $comP ?>Especifica" <?= $comActiva ? 'checked' : '' ?> data-com-switch>
  <label class="form-check-label" for="<?= $comP ?>Especifica">Usar comisión específica <span class="text-muted small">(tiene prioridad sobre la general de <?= $comGeneral ?>%)</span></label>
</div>
<div class="<?= $comCol ?>">
  <label class="form-label" for="<?= $comP ?>Pct">Porcentaje</label>
  <div class="input-group"><input type="number" step="0.01" min="0" max="100" class="form-control" name="com_pct" id="<?= $comP ?>Pct" value="<?= $comR && $comR['porcentaje'] !== null ? htmlspecialchars((string) (float) $comR['porcentaje']) : '' ?>" placeholder="<?= $comGeneral ?>" data-com-campo><span class="input-group-text">%</span></div>
</div>
<div class="<?= $comCol ?>">
  <label class="form-label" for="<?= $comP ?>Desde">Vigente desde <span class="text-muted small">(opcional)</span></label>
  <input type="datetime-local" class="form-control" name="com_desde" id="<?= $comP ?>Desde" value="<?= $comFecha($comR['vigencia_desde'] ?? null) ?>" data-com-campo>
</div>
<div class="<?= $comCol ?>">
  <label class="form-label" for="<?= $comP ?>Hasta">Vigente hasta <span class="text-muted small">(opcional)</span></label>
  <input type="datetime-local" class="form-control" name="com_hasta" id="<?= $comP ?>Hasta" value="<?= $comFecha($comR['vigencia_hasta'] ?? null) ?>" data-com-campo>
</div>
<div class="col-12 form-check ms-2">
  <input type="checkbox" class="form-check-input" name="com_excluir" id="<?= $comP ?>Excluir" <?= $comR && (int) $comR['excluir'] === 1 ? 'checked' : '' ?>>
  <label class="form-check-label small" for="<?= $comP ?>Excluir">Sin comisión: este contenido no genera comisión para nadie (ignora la general y la específica)</label>
</div>
<div class="col-12 form-text mt-0">Fuera de la vigencia, o con el switch apagado, se aplica la comisión general (si está activa en Comisiones).</div>
