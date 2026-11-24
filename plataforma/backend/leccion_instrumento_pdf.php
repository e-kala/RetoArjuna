<?php
// Versión imprimible del instrumento interactivo con las respuestas del
// estudiante, en estilo «cuaderno» (como el PDF original). El botón usa el
// diálogo de impresión del navegador → «Guardar como PDF»: texto nítido y
// seleccionable, sin librerías en el servidor.
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/leccion_instrumento.php';

$leccionId = (int) ($_GET['leccion_id'] ?? 0);
if (!is_logged_in() || empty($_SESSION['usuario_perfil_id'])) {
    http_response_code(401);
    exit('Inicia sesión para descargar tu instrumento.');
}
$usuarioSesion = current_user() ?? [];
$usuarioId = (int) $_SESSION['usuario_perfil_id'];
$usuario = ['id' => $usuarioId, 'rol' => (string) ($usuarioSesion['rol'] ?? '')];
if ($leccionId <= 0 || !leccion_instrumento_usuario_puede($conn, $leccionId, $usuario)) {
    http_response_code(403);
    exit('No tienes acceso a este instrumento.');
}
$instrumento = leccion_instrumento_obtener_por_leccion($conn, $leccionId);
if (!$instrumento || !$instrumento['activo']) {
    http_response_code(404);
    exit('Este instrumento no está disponible.');
}

$valores = leccion_instrumento_valores_usuario($conn, $instrumento['id'], $usuarioId);
// Cambio activo de Mi Proceso (variables mp_ y «para qué»), igual que en pantalla.
$mpContexto = leccion_instrumento_mp_contexto($conn, $instrumento, $usuarioId, leccion_instrumento_estado_usuario($conn, $instrumento['id'], $usuarioId));
[$documento, $valores] = leccion_instrumento_aplicar_mp($instrumento['documento'], $valores, $mpContexto);
$visibles = leccion_instrumento_paginas_visibles($documento, $valores);
$esCuaderno = ($documento['estilo'] ?? 'simple') === 'cuaderno';
$h = static fn($t) => htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8');
$texto = static fn($t) => nl2br(htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8'), false);

/** Bloque del formato anterior → HTML (mismas clases que la vista del estudiante). */
$pintarBloque = static function (array $b) use ($h, $texto): string {
    switch ($b['tipo'] ?? '') {
        case 'titulo': return '<h3 class="pf-instr-titulo">' . $h($b['texto']) . '</h3>';
        case 'subtitulo': return '<h4 class="pf-instr-subtitulo">' . $h($b['texto']) . '</h4>';
        case 'llamado': return '<p class="pf-instr-llamado">' . $h($b['texto']) . '</p>';
        case 'parrafo': return '<p' . (!empty($b['enfasis']) ? ' class="pf-instr-enfasis"' : '') . '>' . $texto($b['texto']) . '</p>';
        case 'cita':
            return '<figure class="mb-3">' . (!empty($b['etiqueta']) ? '<span class="pf-instr-cita-etiqueta mb-2">' . $h($b['etiqueta']) . '</span>' : '')
                . '<blockquote>' . $texto($b['texto']) . '</blockquote></figure>';
        case 'nota':
            return '<div class="pf-instr-nota' . (($b['color'] ?? '') === 'verde' ? ' pf-instr-nota-verde' : '') . '">'
                . (!empty($b['titulo']) ? '<strong>' . $h($b['titulo']) . '</strong><br>' : '')
                . $texto($b['texto'] ?? '') . '</div>';
        case 'lista':
            $tag = !empty($b['numerada']) ? 'ol' : 'ul';
            return "<$tag>" . implode('', array_map(static fn($i) => '<li>' . $h($i) . '</li>', $b['items'] ?? [])) . "</$tag>";
    }
    return '';
};

/** Pregunta con la respuesta del estudiante. */
$pintarCampo = static function (array $campo) use ($documento, $valores, $h, $texto): string {
    if (!leccion_instrumento_cumple($campo['condicion'] ?? null, $valores)) return '';
    $valor = $valores[$campo['key']] ?? null;
    $etiqueta = leccion_instrumento_resolver_texto($campo['etiqueta'], $documento, $valores);
    $html = '<div class="pf-pdf-campo">';
    if ($etiqueta !== '' && empty($campo['ocultar_etiqueta'])) $html .= '<div class="pf-pdf-etiqueta">' . $h($etiqueta) . '</div>';
    if (leccion_instrumento_valor_vacio($valor)) {
        $html .= '<div class="pf-pdf-respuesta pf-pdf-vacia">Sin respuesta</div>';
    } elseif ($campo['tipo'] === 'lista_textos') {
        $items = array_filter(array_map('strval', (array) $valor), static fn($v) => trim($v) !== '');
        $inicio = (int) ($campo['inicio'] ?? 1);
        $html .= '<ol class="pf-pdf-lista" start="' . max(1, $inicio) . '">';
        foreach ($items as $item) $html .= '<li>' . $texto($item) . '</li>';
        $html .= '</ol>';
    } elseif ($campo['tipo'] === 'opcion_unica') {
        $html .= '<ul class="pf-pdf-opciones">';
        foreach ($campo['opciones'] as $opcion) {
            $elegida = (string) $opcion['value'] === (string) $valor;
            $html .= '<li class="' . ($elegida ? 'elegida' : '') . '"><span class="pf-pdf-radio"></span>' . $h($opcion['label']) . '</li>';
        }
        $html .= '</ul>';
    } else {
        $html .= '<div class="pf-pdf-respuesta">' . $texto($valor) . '</div>';
    }
    return $html . '</div>';
};

$titulo = (string) $documento['titulo'];
?><!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $h($titulo) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.5/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="<?= $h(BASE_URL) ?>/assets/leccion_instrumento_html.css?v=2">
<style>
  :root { --instr-amarillo: #ffc400; --instr-negro: #050505; --instr-crema: #f6f4ef; --instr-texto: #222; --instr-gris: #66615b; }
  * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  body { background: #e9e7e2; }
  .pf-pdf-barra { position: sticky; top: 0; z-index: 5; background: #fff; border-bottom: 1px solid #ddd; padding: 10px 16px; }
  .pf-pdf-hoja { max-width: 800px; margin: 16px auto; background: var(--instr-crema); border-radius: 14px; overflow: hidden; box-shadow: 0 2px 10px rgba(0,0,0,.08); }
  .pf-pdf-hoja.simple { background: #fff; }
  .pf-pdf-cabecera { background: var(--instr-negro); color: #fff; font-weight: 700; font-size: .85rem; padding: 14px 20px; display: flex; justify-content: space-between; align-items: center; }
  .pf-pdf-cabecera img { height: 30px; width: auto; }
  .pf-pdf-cuerpo { padding: 20px 22px 8px; }
  .pf-pdf-pie { display: flex; justify-content: space-between; color: var(--instr-gris); font-size: .78rem; padding: 6px 22px 16px; }
  .pf-pdf-portada { background: var(--instr-negro); }
  .pf-pdf-hoja .pf-pdf-titulo-portada { color: #fff; font-weight: 800; font-size: 2.1rem; }
  .pf-pdf-portada .pf-pdf-pie { color: #9a958d; }
  .pf-cuaderno-portada-img { display: block; width: 100%; max-width: 560px; margin: 0 auto 1.4rem; height: auto; }
  .pf-pdf-imagen { display: block; width: 100%; height: auto; border-radius: 10px; margin-bottom: 1rem; }
  .pf-pdf-campo { margin: 0 0 1rem; break-inside: avoid; }
  .pf-pdf-etiqueta { font-weight: 700; color: var(--instr-texto); font-size: 1.05rem; margin-bottom: .35rem; }
  .pf-pdf-respuesta { background: #fff; border: 1px solid #cfd6dc; border-radius: 2px; padding: .55rem .75rem; min-height: 2.6rem; color: #111; }
  .pf-pdf-cambio { display: flex; gap: .8rem; align-items: center; background: #fff7dc; border: 1.5px solid #ebbd29; border-radius: 10px; padding: .8rem 1rem; font-weight: 700; color: #222; }
  .pf-pdf-cambio small { font-weight: 400; color: #66615b; }
  .pf-pdf-vacia { color: #999; font-style: italic; }
  .pf-pdf-lista { background: #fff; border: 1px solid #cfd6dc; border-radius: 2px; padding: .55rem .75rem .55rem 2.2rem; margin: 0; }
  .pf-pdf-lista li { margin-bottom: .25rem; }
  .pf-pdf-opciones { list-style: none; padding: 0; margin: 0; }
  .pf-pdf-opciones li { display: flex; align-items: center; gap: .55rem; margin-bottom: .35rem; color: var(--instr-gris); }
  .pf-pdf-opciones li.elegida { color: #111; font-weight: 700; }
  .pf-pdf-radio { flex: 0 0 1rem; width: 1rem; height: 1rem; border: 2px solid #888; border-radius: 50%; display: inline-block; }
  .elegida .pf-pdf-radio { border-color: #111; background: radial-gradient(circle, #111 45%, transparent 50%); }
  .pf-pdf-portada .pf-pdf-etiqueta, .pf-pdf-portada .pf-pdf-opciones li { color: #fff; }
  @page { size: letter; margin: 12mm; }
  @media print {
    body { background: #fff; }
    .pf-pdf-barra { display: none !important; }
    .pf-pdf-hoja { margin: 0 auto; box-shadow: none; border-radius: 0; break-after: page; max-width: none; }
    .pf-pdf-hoja:last-child { break-after: auto; }
  }
</style>
</head>
<body>
<div class="pf-pdf-barra d-flex flex-wrap gap-2 align-items-center justify-content-between">
  <div class="small text-muted">Para descargar elige <strong>«Guardar como PDF»</strong> como destino.</div>
  <div class="d-flex gap-2">
    <button type="button" class="btn btn-warning fw-semibold" id="pfPdfImprimir">Descargar PDF</button>
    <button type="button" class="btn btn-outline-secondary" id="pfPdfCerrar">Cerrar</button>
  </div>
</div>
<?php foreach ($visibles as $indice):
    $pagina = $documento['paginas'][$indice];
    $portada = ($pagina['variante'] ?? 'normal') === 'portada';
    $preguntas = implode('', array_map($pintarCampo, $pagina['campos']));
    if (!empty($pagina['cambio_activo']) && $mpContexto['activo']) {
        $preguntas = '<div class="pf-pdf-campo"><div class="pf-pdf-etiqueta">Este es el cambio con el que estás trabajando:</div>'
            . '<div class="pf-pdf-cambio"><strong>✓</strong> <span>' . $h($mpContexto['activo']['cambio']) . '<br><small>' . $h($mpContexto['activo']['area']) . '</small></span></div></div>' . $preguntas;
    }
    $imagen = $pagina['imagen'] ? '<img class="' . ($portada ? 'pf-cuaderno-portada-img' : 'pf-pdf-imagen') . '" src="' . $h(BASE_URL . '/' . $pagina['imagen']) . '" alt="">' : '';
    if (($pagina['html'] ?? '') !== '') {
        [$antes, $despues] = leccion_instrumento_html_partes(leccion_instrumento_resolver_texto($pagina['html'], $documento, $valores, 'html'));
        $contenido = '<div class="pf-instr-html">' . $antes . '</div>' . $preguntas
            . ($despues ? '<div class="pf-instr-html">' . $despues . '</div>' : '');
    } else {
        $contenido = '';
        $colocadas = false;
        foreach (leccion_instrumento_bloques_resueltos($pagina['bloques'] ?? [], $documento, $valores) as $bloque) {
            if (($bloque['tipo'] ?? '') === 'preguntas') { $contenido .= $preguntas; $colocadas = true; continue; }
            $contenido .= '<div class="pf-instr-html">' . $pintarBloque($bloque) . '</div>';
        }
        if (!$colocadas) $contenido .= $preguntas;
    }
    $tituloPagina = leccion_instrumento_resolver_texto((string) ($pagina['titulo'] ?? ''), $documento, $valores);
    $textoPagina = leccion_instrumento_resolver_texto((string) ($pagina['texto'] ?? ''), $documento, $valores, 'lineas');
?>
  <section class="pf-pdf-hoja <?= $esCuaderno ? '' : 'simple' ?> <?= $esCuaderno && $portada ? 'pf-pdf-portada pf-cuaderno-portada' : '' ?>">
    <?php if ($esCuaderno && !$portada): ?>
      <div class="pf-pdf-cabecera">
        <span><?= $h($documento['encabezado'] ?? '') ?></span>
        <img src="<?= $h(BASE_URL) ?>/assets/img/instrumento_logo_arjuna.png" alt="Arjuna">
      </div>
    <?php endif; ?>
    <div class="pf-pdf-cuerpo">
      <?= $imagen ?>
      <div class="pf-instr-html">
        <?php if ($tituloPagina !== ''): ?>
          <h3 class="<?= $portada ? 'pf-pdf-titulo-portada' : 'pf-instr-titulo' ?>"><?= $h($tituloPagina) ?></h3>
        <?php endif; ?>
        <?php if (trim($textoPagina) !== ''): ?><p><?= $texto($textoPagina) ?></p><?php endif; ?>
      </div>
      <?= $contenido ?>
    </div>
    <?php if ($esCuaderno): ?>
      <div class="pf-pdf-pie"><span><?= $portada ? '' : $h($documento['pie'] ?? '') ?></span><span><?= $portada ? '' : $indice + 1 ?></span></div>
    <?php endif; ?>
  </section>
<?php endforeach; ?>
<script>
  document.getElementById('pfPdfImprimir').addEventListener('click', function () { window.print(); });
  document.getElementById('pfPdfCerrar').addEventListener('click', function () {
    if (window.opener) window.close(); else history.back();
  });
</script>
</body>
</html>
