<?php
// Documento PDF del Kit de promotor, armado por el admin en
// panel/admin/kit_promotor.php (sección «Documentos PDF»). Contenido con
// formato + variables ({titulo}, {temario}, {promotor}…) y {qr}, que se
// dibuja con el ENLACE PERSONAL de comisiones de quien lo descarga.
// Página imprimible: «Guardar como PDF» del navegador (texto nítido, sin
// librerías en el servidor), igual que panel/kit_volante.php.
// ?doc=ID — o POST ?previa=1&tipo=&id= (solo admin + CSRF) para la vista previa sin guardar.
require_once __DIR__ . '/../backend/auth.php';
require_once __DIR__ . '/../backend/kit_promotor.php';
require_login();
kit_promotor_asegurar_esquema($conn);

$usuario = current_user();
$promotor = comisiones_obtener_o_crear_promotor($conn, (int) $_SESSION['usuario_perfil_id']);
$esPrevia = $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['previa']) && ($usuario['rol'] ?? '') === 'admin';
if ($esPrevia) {
    requerir_csrf_form();
    $tipo = array_key_exists($_GET['tipo'] ?? '', KIT_PROMOTOR_TIPOS) ? $_GET['tipo'] : 'evento';
    $item = kit_promotor_fila($conn, $tipo, (int) ($_GET['id'] ?? 0));
    if (!$item) { http_response_code(404); exit('Contenido no encontrado.'); }
    $doc = ['titulo' => trim((string) ($_POST['doc_titulo'] ?? '')) ?: 'Documento', 'html' => (string) ($_POST['doc_html'] ?? ''),
        'opciones' => json_encode(kit_promotor_doc_opciones_post($_POST, kit_promotor_volante_imagenes($conn, $item)))];
} else {
    $doc = kit_promotor_doc($conn, (int) ($_GET['doc'] ?? 0));
    $item = $doc && (int) $doc['activo'] ? kit_promotor_item($conn, $doc['tipo'], (int) $doc['item_id']) : null;
    if (($promotor['estado'] ?? '') !== 'activo' || !$item) {
        http_response_code(404);
        exit('Este documento ya no está disponible (el contenido terminó, se ocultó, ya no da comisión o tu cuenta de promotor está bloqueada).');
    }
}

$opc = kit_promotor_doc_opciones($doc['opciones'] ?? null);
$enlace = kit_promotor_enlace($item, (string) $promotor['codigo']);
$nombre = (string) ($usuario['username'] ?? '');
$vars = kit_promotor_variables_pdf($conn, $item, kit_promotor_variables($conn, $item, $enlace), $nombre, (string) $promotor['codigo']);
$h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$cuerpo = kit_promotor_reemplazar_html(kit_promotor_html_seguro((string) $doc['html']), $vars, 'kit-qr');
$titulo = kit_promotor_render((string) $doc['titulo'], $vars);
$subtitulo = kit_promotor_render((string) $opc['subtitulo'], $vars);
$urlImg = static fn(string $r) => $r === '' ? '' : (preg_match('#^https?://#', $r) ? $r : rtrim(BASE_URL, '/') . '/' . ltrim($r, '/'));
$imgRuta = $opc['imagen'] === 'ninguna' ? '' : ($opc['imagen'] !== '' ? $opc['imagen'] : (kit_promotor_landing($conn, $item, $vars)['imagen'] ?: (string) ($item['imagen_portada'] ?? '')));
$imagen = $urlImg($imgRuta);
$enlaceCorto = $vars['{enlace_corto}'];
$nombrePdf = kit_promotor_nombre_pdf($titulo . ' - Reto Arjuna');
?><!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= $h($nombrePdf) ?></title>
<script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.js"></script>
<style>
  @page { size: letter; margin: 0.6in 0.75in 0.5in; }
  <?php if ((int) $opc['portada']): ?>@page :first { margin: 0; }<?php endif; ?>
  * { box-sizing: border-box; }
  body { margin: 0; background: #e9e5dc; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: #1c1c1c; }
  .acciones { display: flex; flex-wrap: wrap; gap: 8px; justify-content: center; padding: 16px; }
  .acciones button, .acciones a { border: 0; border-radius: 999px; padding: 10px 18px; font-weight: 700; font-size: 15px; cursor: pointer; text-decoration: none; }
  .btn-pdf { background: #171717; color: #fff; }
  .btn-imprimir { background: #fff; color: #171717; border: 1px solid #171717 !important; }
  .btn-pdf:disabled { opacity: .7; cursor: progress; }
  .pdf-aviso { flex-basis: 100%; text-align: center; color: #9b1c1c; font-size: 14px; }
  .pdf-aviso:empty { display: none; }
  .btn-volver { background: #fff; color: #171717; border: 1px solid #ccc !important; }
  .hoja { width: 8.5in; margin: 0 auto 24px; background: #fff; box-shadow: 0 10px 30px rgba(0,0,0,.15); }
  .portada { min-height: 10.2in; display: flex; flex-direction: column; background: #171717; color: #fff; break-after: page; }
  .portada .foto { height: 5.2in; background: #171717 center/cover no-repeat; position: relative; }
  .portada .foto::after { content: ""; position: absolute; inset: 0; background: linear-gradient(180deg, rgba(23,23,23,0) 40%, #171717); }
  .portada .txt { padding: .3in .75in .5in; flex: 1; display: flex; flex-direction: column; }
  .portada h1 { font-size: 40px; line-height: 1.1; margin: 0 0 12px; }
  .portada .sub { font-size: 18px; color: #ddd; margin: 0 0 20px; line-height: 1.45; }
  .portada .marca { color: #f6c500; font-weight: 800; letter-spacing: .12em; text-transform: uppercase; font-size: 13px; margin-bottom: 10px; }
  .portada .qrbox { margin-top: auto; display: flex; gap: .3in; align-items: center; }
  .portada .qrbox .kit-qr { width: 1.7in; height: 1.7in; }
  .portada .qrbox strong { display: block; font-size: 20px; color: #f6c500; }
  .cuerpo { padding: .75in .75in .9in; font-size: 15px; line-height: 1.6; }
  .cuerpo h1 { font-size: 28px; line-height: 1.2; margin: 0 0 14px; }
  .cuerpo h2 { font-size: 22px; margin: 26px 0 8px; break-after: avoid; }
  .cuerpo h3 { font-size: 18px; margin: 20px 0 6px; break-after: avoid; }
  .cuerpo p { margin: 0 0 10px; }
  .cuerpo ul, .cuerpo ol { margin: 0 0 12px; padding-left: 22px; }
  .cuerpo li { margin-bottom: 4px; break-inside: avoid; }
  .cuerpo img { max-width: 100%; height: auto; border-radius: 8px; }
  .cuerpo blockquote { border-left: 4px solid #f6c500; margin: 12px 0; padding: 4px 14px; color: #444; background: #fffbea; }
  .cuerpo a { color: #8a5a00; }
  .cuerpo details > summary { font-weight: 700; }
  .cuerpo .kit-qr { width: 1.3in; height: 1.3in; vertical-align: middle; margin: 6px 0; }
  .kit-qr { display: inline-block; background: #fff; padding: 5px; border-radius: 8px; }
  .kit-qr svg { width: 100%; height: 100%; display: block; }
  .marco { width: 100%; border-collapse: collapse; }
  .marco td { padding: 0; vertical-align: top; }
  .pie { display: flex; align-items: center; gap: 12px; padding: 10px .75in; border-top: 2px solid #f6c500; font-size: 11px; color: #555; background: #fff; }
  .pie .kit-qr { width: .62in; height: .62in; padding: 0; }
  .pie b { color: #171717; }
  /* Solo en el clon que captura «Descargar PDF» (assets/kit_pdf.js): ancho
     carta; los márgenes de página y el pie repetido los pone el script. */
  .pdf-captura .hoja { width: 8.5in; margin: 0; box-shadow: none; }
  .pdf-captura .portada { min-height: 11in; }
  .pdf-captura .cuerpo { padding: 0 .75in; }
  @media print {
    body { background: #fff; }
    .acciones { display: none; }
    .hoja { margin: 0; box-shadow: none; width: auto; }
    .portada { min-height: 11in; }
    .cuerpo { padding: 0 0 .15in; }
    .pie { padding: 8px 0 0; }
    * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  }
  @media screen and (max-width: 860px) { .hoja { width: 100%; } .cuerpo, .portada .txt { padding-left: 20px; padding-right: 20px; } }
</style>
</head>
<body>
<?php if (!$esPrevia): ?><div class="acciones">
  <button type="button" class="btn-pdf" data-kit-pdf="documento" data-nombre="<?= $h($nombrePdf) ?>.pdf">⬇ Descargar PDF</button>
  <button type="button" class="btn-imprimir" onclick="window.print()">🖨 Imprimir</button>
  <a class="btn-volver" href="dashboard.php?action=comisiones&amp;kit_tipo=<?= $h($item['_tipo']) ?>&amp;kit=<?= (int) $item['id'] ?>">← Volver al kit</a>
  <div class="pdf-aviso" id="pdfAviso" role="status"></div>
</div><?php endif; ?>
<article class="hoja">
  <?php if ((int) $opc['portada']): ?>
    <section class="portada">
      <div class="foto" style="<?= $imagen ? 'background-image:url(\'' . $h($imagen) . '\')' : 'background:linear-gradient(135deg,#171717,#5a4300)' ?>"></div>
      <div class="txt">
        <div class="marca">Academia Arjuna · <?= $h(KIT_PROMOTOR_TIPOS[$item['_tipo']]) ?></div>
        <h1><?= $h($titulo) ?></h1>
        <?php if ($subtitulo !== ''): ?><p class="sub"><?= nl2br($h($subtitulo)) ?></p><?php endif; ?>
        <div class="qrbox">
          <span class="kit-qr"></span>
          <div><strong><?= $item['_tipo'] === 'producto' ? 'Escanea y pídelo' : 'Escanea e inscríbete' ?></strong>
            <?php if ((int) $opc['invita'] && $nombre !== ''): ?><div>Te invita: <b><?= $h($nombre) ?></b></div><?php endif; ?>
            <div style="font-size:12px;opacity:.75;margin-top:6px;word-break:break-all;"><?= $h($enlaceCorto) ?></div></div>
        </div>
      </div>
    </section>
  <?php endif; ?>
  <?php $pieHtml = '';
  if ((int) $opc['pie_qr']) $pieHtml = '<footer class="pie"><span class="kit-qr"></span><span><b>' . $h($vars['{titulo}']) . '</b><br>' . ((int) $opc['invita'] && $nombre !== '' ? 'Te invita ' . $h($nombre) . ' · ' : '') . $h($enlaceCorto) . '</span></footer>'; ?>
  <?php /* tfoot: Chromium lo repite al final de cada página impresa y reserva su espacio (position:fixed se enciman). */ ?>
  <table class="marco">
    <?php if ($pieHtml !== ''): ?><tfoot><tr><td><?= $pieHtml ?></td></tr></tfoot><?php endif; ?>
    <tbody><tr><td>
      <section class="cuerpo">
        <?php if (!(int) $opc['portada']): ?><h1><?= $h($titulo) ?></h1><?php if ($subtitulo !== ''): ?><p style="color:#555;"><?= nl2br($h($subtitulo)) ?></p><?php endif; ?><?php endif; ?>
        <?= $cuerpo ?>
      </section>
    </td></tr></tbody>
  </table>
</article>
<script>
(function () {
  var marcas = document.querySelectorAll('.kit-qr');
  if (typeof qrcode !== 'function') { marcas.forEach(function (m) { m.textContent = 'QR'; }); return; }
  var qr = qrcode(0, 'M'); qr.addData(<?= json_encode($enlace, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>); qr.make();
  var svg = qr.createSvgTag({ cellSize: 4, margin: 0, scalable: true });
  marcas.forEach(function (m) { m.innerHTML = svg; });
  // PNG del mismo QR para «Descargar PDF» (assets/kit_pdf.js): Safari en iPhone
  // dibuja en blanco un SVG metido como <img>, un PNG sale bien en todos.
  try {
    var n = qr.getModuleCount(), celda = Math.max(4, Math.ceil(720 / n)), lienzo = document.createElement('canvas');
    lienzo.width = lienzo.height = n * celda;
    var ctx = lienzo.getContext('2d'); ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, lienzo.width, lienzo.height); ctx.fillStyle = '#000';
    for (var f = 0; f < n; f++) for (var c = 0; c < n; c++) if (qr.isDark(f, c)) ctx.fillRect(c * celda, f * celda, celda, celda);
    window.KIT_QR_PNG = lienzo.toDataURL('image/png');
  } catch (e) {}
})();
</script>
<?php if (!$esPrevia): ?><script src="<?= $h(rtrim(BASE_URL, '/')) ?>/assets/kit_pdf.js?v=2"></script><?php endif; ?>
</body>
</html>
