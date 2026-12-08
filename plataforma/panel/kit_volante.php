<?php
// Volante del Kit de promotor: automático desde la landing (kit_promotor_landing())
// o con la edición del admin (kit_promotor_volante()), y un QR del ENLACE PERSONAL
// de comisiones de quien lo descarga. Página imprimible: el botón abre el
// diálogo del navegador → «Guardar como PDF» (mismo criterio que
// backend/leccion_instrumento_pdf.php: texto nítido, sin librerías en el servidor).
require_once __DIR__ . '/../backend/auth.php';
require_once __DIR__ . '/../backend/kit_promotor.php';
require_login();
kit_promotor_asegurar_esquema($conn);

$usuarioId = (int) $_SESSION['usuario_perfil_id'];
$promotor = comisiones_obtener_o_crear_promotor($conn, $usuarioId);
if (isset($_GET['evento'])) { $tipo = 'evento'; $eventoId = (int) $_GET['evento']; } // enlaces viejos
else { $tipo = array_key_exists($_GET['tipo'] ?? '', KIT_PROMOTOR_TIPOS) ? $_GET['tipo'] : 'evento'; $eventoId = (int) ($_GET['id'] ?? 0); }
// Vista previa del editor del admin (panel/admin/kit_promotor.php): POST con los
// campos sin guardar; se pinta aunque el contenido no sea elegible todavía.
$esPrevia = $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['previa']) && (current_user()['rol'] ?? '') === 'admin';
if ($esPrevia) {
    requerir_csrf_form();
    $evento = kit_promotor_fila($conn, $tipo, $eventoId);
    if (!$evento) { http_response_code(404); exit('Contenido no encontrado.'); }
} else {
    $evento = kit_promotor_item($conn, $tipo, $eventoId); // el contenido, sea curso, evento o producto
    if (($promotor['estado'] ?? '') !== 'activo' || !$evento) {
        http_response_code(404);
        exit('Este volante ya no está disponible (el contenido terminó, se ocultó, ya no da comisión o tu cuenta de promotor está bloqueada).');
    }
}

$enlace = kit_promotor_enlace($evento, (string) $promotor['codigo']);
$vars = kit_promotor_variables_pdf($conn, $evento, kit_promotor_variables($conn, $evento, $enlace), (string) (current_user()['username'] ?? ''), (string) $promotor['codigo']);
$edicion = $esPrevia ? kit_promotor_volante_desde_post($_POST, kit_promotor_volante_imagenes($conn, $evento)) : null;
$vol = kit_promotor_volante($conn, $evento, $vars, $edicion);
$h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
// Texto del volante: escapado, con saltos de línea y {qr} → QR personal en línea.
$t = static fn($v) => str_replace('{qr}', '<span class="qr-inline" aria-label="Código QR personal"></span>', nl2br(htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'), false));
$qrLado = ['chico' => '1.4in', 'mediano' => '1.9in', 'grande' => '2.5in'][$vol['qr_tam'] ?? 'mediano'] ?? '1.9in';
$urlImg = static fn(string $r) => $r === '' ? '' : (preg_match('#^https?://#', $r) ? $r : rtrim(BASE_URL, '/') . '/' . ltrim($r, '/'));
$imagen = $urlImg($vol['imagen']);
$nombrePromotor = $vol['invita'] ? (string) (current_user()['username'] ?? '') : '';
$enlaceCorto = preg_replace('#^https?://(www\.)?#', '', $enlace);
$info = ['titular' => $vol['titular'], 'subtitulo' => $vol['subtitulo'], 'puntos' => $vol['puntos'], 'secciones' => $vol['secciones']];
$textos = ['chip' => $vol['chip']];
$datos = $vol['datos'];
$llamado = $vol['llamado'];
$nombrePdf = kit_promotor_nombre_pdf('Volante Reto Arjuna - ' . $evento['titulo']);
?><!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $h($nombrePdf) ?></title>
<script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.js"></script>
<style>
  @page { size: letter; margin: 0; }
  * { box-sizing: border-box; }
  body { margin: 0; background: #e9e5dc; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: #171717; }
  .acciones { display: flex; flex-wrap: wrap; gap: 8px; justify-content: center; padding: 16px; }
  .acciones button, .acciones a { border: 0; border-radius: 999px; padding: 10px 18px; font-weight: 700; font-size: 15px; cursor: pointer; text-decoration: none; }
  .btn-pdf { background: #171717; color: #fff; }
  .btn-imprimir { background: #fff; color: #171717; border: 1px solid #171717 !important; }
  .btn-pdf:disabled { opacity: .7; cursor: progress; }
  .pdf-aviso { flex-basis: 100%; text-align: center; color: #9b1c1c; font-size: 14px; }
  .pdf-aviso:empty { display: none; }
  .btn-volver { background: #fff; color: #171717; border: 1px solid #ccc !important; }
  .hoja { width: 8.5in; min-height: 11in; margin: 0 auto 24px; background: #fffaf0; display: flex; flex-direction: column; box-shadow: 0 10px 30px rgba(0,0,0,.15); overflow: hidden; }
  .portada { height: 3.6in; background: #171717 center/cover no-repeat; position: relative; }
  .portada::after { content: ""; position: absolute; inset: 0; background: linear-gradient(180deg, rgba(0,0,0,0) 45%, rgba(0,0,0,.55)); }
  .chip { position: absolute; left: .5in; bottom: .3in; z-index: 1; background: #f6c500; color: #171717; font-weight: 800; padding: 6px 14px; border-radius: 999px; font-size: 13px; letter-spacing: .03em; text-transform: uppercase; }
  .cuerpo { padding: .4in .5in .2in; flex: 1; }
  h1 { font-size: 34px; line-height: 1.1; margin: 0 0 10px; }
  .sub { font-size: 16px; line-height: 1.45; color: #444; margin: 0 0 16px; }
  .datos { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 18px; }
  .datos span { background: #fff; border: 1px solid #e4d9c3; border-radius: 8px; padding: 6px 10px; font-size: 14px; font-weight: 600; }
  .puntos { list-style: none; padding: 0; margin: 0 0 16px; columns: 2; column-gap: .35in; }
  .puntos li { break-inside: avoid; padding: 0 0 8px 22px; position: relative; font-size: 14px; line-height: 1.35; }
  .puntos li::before { content: "✦"; position: absolute; left: 0; color: #d59b22; }
  .secciones { display: grid; grid-template-columns: 1fr 1fr; gap: 12px .35in; }
  .secciones h2 { font-size: 15px; margin: 0 0 4px; }
  .secciones p { font-size: 13px; line-height: 1.4; margin: 0; color: #444; }
  .pie { display: flex; align-items: center; gap: .3in; padding: .25in .5in; background: #171717; color: #fff; }
  .qr { background: #fff; padding: 10px; border-radius: 12px; width: <?= $qrLado ?>; height: <?= $qrLado ?>; flex: none; }
  .qr-inline { display: inline-block; vertical-align: middle; width: 1.1in; height: 1.1in; background: #fff; padding: 4px; border-radius: 6px; margin: 4px 0; }
  .qr-inline svg { width: 100%; height: 100%; display: block; }
  .qr svg { width: 100%; height: 100%; display: block; }
  .pie strong { display: block; font-size: 22px; margin-bottom: 4px; color: #f6c500; }
  .pie .enlace { font-size: 11px; word-break: break-all; opacity: .8; margin-top: 8px; }
  .pie .invita { font-size: 14px; margin-top: 6px; }
  /* Solo en el clon que captura «Descargar PDF» (assets/kit_pdf.js). */
  .pdf-captura .hoja { width: 8.5in; min-height: 11in; margin: 0; box-shadow: none; }
  @media print {
    body { background: #fff; }
    .acciones { display: none; }
    .hoja { margin: 0; box-shadow: none; width: 100%; min-height: 100vh; }
    * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  }
  @media screen and (max-width: 860px) { .hoja { width: 100%; min-height: 0; } .puntos, .secciones { columns: 1; grid-template-columns: 1fr; } .pie { flex-direction: column; text-align: center; } }
</style>
</head>
<body>
<?php if (!$esPrevia): ?><div class="acciones">
  <button type="button" class="btn-pdf" data-kit-pdf="volante" data-nombre="<?= $h($nombrePdf) ?>.pdf">⬇ Descargar PDF</button>
  <button type="button" class="btn-imprimir" onclick="window.print()">🖨 Imprimir</button>
  <a class="btn-volver" href="dashboard.php?action=comisiones&amp;kit_tipo=<?= $tipo ?>&amp;kit=<?= $eventoId ?>">← Volver al kit</a>
  <div class="pdf-aviso" id="pdfAviso" role="status"></div>
</div><?php endif; ?>
<article class="hoja">
  <div class="portada" style="<?= $imagen ? 'background-image:url(\'' . $h($imagen) . '\')' : 'background:linear-gradient(135deg,#171717,#5a4300)' ?>"><span class="chip"><?= $t($textos['chip']) ?></span></div>
  <div class="cuerpo">
    <h1><?= $t($info['titular']) ?></h1>
    <?php if ($info['subtitulo'] !== ''): ?><p class="sub"><?= $t($info['subtitulo']) ?></p><?php endif; ?>
    <div class="datos">
      <?php foreach ($datos as $d): ?><span><?= $t($d) ?></span><?php endforeach; ?>
    </div>
    <?php if ($info['puntos']): ?>
      <ul class="puntos"><?php foreach ($info['puntos'] as $p): ?><li><?= $t($p) ?></li><?php endforeach; ?></ul>
    <?php endif; ?>
    <?php if ($info['secciones']): ?>
      <div class="secciones"><?php foreach ($info['secciones'] as $s): ?><div><h2><?= $t($s['titulo']) ?></h2><p><?= $t($s['texto']) ?></p></div><?php endforeach; ?></div>
    <?php endif; ?>
  </div>
  <footer class="pie">
    <div class="qr" id="qr" aria-label="Código QR de inscripción"></div>
    <div>
      <strong><?= $t($llamado) ?></strong>
      <div>Apunta la cámara de tu celular al código para ver todos los detalles.</div>
      <?php if ($nombrePromotor !== ''): ?><div class="invita">Te invita: <b><?= $h($nombrePromotor) ?></b></div><?php endif; ?>
      <div class="enlace"><?= $h($enlaceCorto) ?></div>
    </div>
  </footer>
</article>
<script>
(function () {
  var cont = document.getElementById('qr');
  if (typeof qrcode !== 'function') { cont.textContent = 'No se pudo generar el QR; usa el enlace de abajo.'; return; }
  var qr = qrcode(0, 'M'); qr.addData(<?= json_encode($enlace, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>); qr.make();
  var svg = qr.createSvgTag({ cellSize: 4, margin: 0, scalable: true });
  cont.innerHTML = svg;
  document.querySelectorAll('.qr-inline').forEach(function (el) { el.innerHTML = svg; }); // {qr} dentro de los textos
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
