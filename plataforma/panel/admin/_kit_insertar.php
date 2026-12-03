<?php
// Panel «Insertar del contenido» de los editores de PDF del Kit de promotor
// (volante y documentos, panel/admin/kit_promotor.php). Chips de variables
// ({titulo}, {temario}, {qr}…) y de fuentes (descripción, temario, landing…)
// que se insertan con un clic donde está el cursor: en el campo de texto
// activo del volante, o en el editor con formato del documento (como HTML).
// Espera $insVariables (clave => etiqueta), $insFuentes (kit_promotor_fuentes())
// y $insAmbito (id del contenedor cuyos campos reciben lo insertado).
$insH = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<div class="border rounded-3 p-2 small" style="background:#f8f9fb;" data-kit-insertar="<?= $insH($insAmbito) ?>">
  <div class="fw-semibold mb-1"><i class="bi bi-magic"></i> Insertar del contenido <span class="fw-normal text-muted">— pon el cursor en un campo y haz clic</span></div>
  <?php if ($insFuentes): ?>
    <div class="mb-2 d-flex flex-wrap gap-1">
      <?php foreach ($insFuentes as $f): ?>
        <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2" data-ins-texto="<?= $insH($f['texto']) ?>" data-ins-html="<?= $insH($f['html']) ?>" title="<?= $insH(mb_strimwidth($f['texto'], 0, 220, '…')) ?>"><?= $insH($f['etiqueta']) ?></button>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <div class="d-flex flex-wrap gap-1">
    <?php foreach ($insVariables as $k => $txt): ?>
      <button type="button" class="btn btn-sm py-0 px-2 <?= $k === '{qr}' ? 'btn-warning fw-semibold' : 'btn-light border' ?>" data-ins-texto="<?= $insH($k) ?>" data-ins-html="<?= $insH($k === '{qr}' ? '<p>{qr}</p>' : $k) ?>" title="<?= $insH($txt) ?>"><code class="text-dark"><?= $insH($k) ?></code></button>
    <?php endforeach; ?>
  </div>
  <div class="text-muted mt-1">Las variables se llenan solas al descargar, con los datos vigentes y los del promotor. <code>{qr}</code> dibuja su QR personal de referido.</div>
</div>
<?php if (empty($GLOBALS['kitInsertarJs'])): $GLOBALS['kitInsertarJs'] = true; ?>
<script>
(function () {
  // Último campo con foco dentro de cada ámbito (texto o editor con formato).
  var ultimo = {};
  document.addEventListener('focusin', function (e) {
    var amb = e.target.closest('[data-kit-ambito]'); if (!amb) return;
    if (e.target.matches('input[type=text], input:not([type]), textarea') || e.target.isContentEditable) ultimo[amb.dataset.kitAmbito] = e.target.isContentEditable ? e.target.closest('[contenteditable=true]') : e.target;
  });
  // mousedown sin perder el foco ni la selección del campo.
  document.addEventListener('mousedown', function (e) { if (e.target.closest('[data-ins-texto]')) e.preventDefault(); });
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-ins-texto]'); if (!b) return;
    var panel = b.closest('[data-kit-insertar]'), ambito = panel.dataset.kitInsertar;
    var campo = ultimo[ambito] || document.querySelector('[data-kit-ambito="' + ambito + '"] [data-ins-defecto]');
    if (!campo) return;
    if (campo.isContentEditable) {
      campo.focus();
      var sel = window.getSelection();
      if (!sel.rangeCount || !campo.contains(sel.anchorNode)) { var r = document.createRange(); r.selectNodeContents(campo); r.collapse(false); sel.removeAllRanges(); sel.addRange(r); }
      document.execCommand('insertHTML', false, b.dataset.insHtml);
      campo.dispatchEvent(new Event('input', { bubbles: true }));
    } else {
      campo.focus();
      var txt = b.dataset.insTexto, ini = campo.selectionStart ?? campo.value.length, fin = campo.selectionEnd ?? ini;
      if (campo.tagName === 'INPUT') txt = txt.replace(/\s*\n\s*/g, ' ');
      campo.setRangeText(txt, ini, fin, 'end');
      campo.dispatchEvent(new Event('input', { bubbles: true }));
    }
  });
})();
</script>
<?php endif; ?>
