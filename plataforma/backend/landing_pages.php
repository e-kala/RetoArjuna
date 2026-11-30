<?php
// Landing pages subidas por el admin como archivo .html — el admin sube lo
// que sea que le haya exportado su herramienta de diseño (Elementor,
// Webflow, Canva, etc.), y esto se queda solo con lo que de verdad importa
// (estilos + contenido de <body>) para envolverlo en el navbar/footer de
// siempre al servirlo (ver content/landing.php). No se sanitiza el HTML/JS
// subido — solo un admin puede llegar aquí, es contenido de confianza igual
// que ya lo es el HTML libre que un admin escribe en "contenido" de un curso
// o noticia.

/**
 * Procesa el campo de subida del archivo .html. Devuelve el contenido ya
 * extraído (ver landing_extraer_contenido()) si se subió un archivo válido,
 * o null si no se subió nada (el llamador conserva el contenido existente
 * al editar). Lanza una excepción con mensaje amigable si el archivo no es
 * válido.
 */
function procesar_subida_html_landing(string $campo): ?string
{
    if (empty($_FILES[$campo]) || $_FILES[$campo]['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $archivo = $_FILES[$campo];
    if ($archivo['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('No se pudo subir el archivo (código de error ' . $archivo['error'] . ').');
    }

    $maxBytes = 5 * 1024 * 1024;
    if ($archivo['size'] > $maxBytes) {
        throw new RuntimeException('El archivo no puede pesar más de 5 MB.');
    }

    $extension = strtolower((string) pathinfo((string) $archivo['name'], PATHINFO_EXTENSION));
    if (!in_array($extension, ['html', 'htm'], true)) {
        throw new RuntimeException('Sube un archivo .html o .htm.');
    }

    $contenido = file_get_contents($archivo['tmp_name']);
    if ($contenido === false || trim($contenido) === '') {
        throw new RuntimeException('El archivo está vacío o no se pudo leer.');
    }

    return landing_extraer_contenido($contenido);
}

/**
 * Se queda con lo que hace falta de un documento HTML completo (con
 * <html>/<head>/<body>) para insertarlo dentro del layout de la plataforma:
 * los <style>/<link rel=stylesheet> del <head> (ahí es donde casi siempre
 * vive el diseño de estas herramientas, no dentro de <body>) más el
 * contenido de <body> tal cual, y los <script> del <head> movidos al final
 * (para que corran después de que el contenido ya exista en el DOM). Si lo
 * subido ya viene como fragmento (sin <html>/<body>), se usa tal cual.
 */
function landing_extraer_contenido(string $htmlSubido): string
{
    $tieneEstructura = stripos($htmlSubido, '<html') !== false || stripos($htmlSubido, '<body') !== false;
    if (!$tieneEstructura) {
        return $htmlSubido;
    }

    $dom = new DOMDocument();
    libxml_use_internal_errors(true);
    // El truco de anteponer una declaración xml con el encoding es necesario
    // porque loadHTML() interpreta el string como Latin-1 por defecto si no
    // se le dice otra cosa — sin esto, acentos/ñ se corrompen. Ojo: no se
    // escribe aquí arriba tal cual (con los dos caracteres de cierre juntos)
    // porque dentro de un comentario "//" de PHP eso cierra el bloque de
    // código sin querer.
    $dom->loadHTML('<?xml encoding="utf-8" ?>' . $htmlSubido, LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors();

    $partes = [];
    $scriptsDelHead = [];

    $head = $dom->getElementsByTagName('head')->item(0);
    if ($head) {
        foreach ($head->childNodes as $nodo) {
            if ($nodo->nodeName === 'style') {
                $partes[] = $dom->saveHTML($nodo);
            } elseif ($nodo->nodeName === 'link' && $nodo instanceof DOMElement && strtolower($nodo->getAttribute('rel')) === 'stylesheet') {
                $partes[] = $dom->saveHTML($nodo);
            } elseif ($nodo->nodeName === 'script') {
                $scriptsDelHead[] = $dom->saveHTML($nodo);
            }
        }
    }

    $body = $dom->getElementsByTagName('body')->item(0);
    if ($body) {
        foreach ($body->childNodes as $nodo) {
            $partes[] = $dom->saveHTML($nodo);
        }
    }

    return implode("\n", array_merge($partes, $scriptsDelHead));
}

/** Agrega el esquema del editor al abrirlo en instalaciones aún no migradas. */
function landing_asegurar_esquema(mysqli $conn): void
{
    $columnas = [];
    $resultadoColumnas = $conn->query('SHOW COLUMNS FROM landing_pages');
    while ($columna = $resultadoColumnas->fetch_assoc()) {
        $columnas[$columna['Field']] = true;
    }
    $resultadoColumnas->free();

    $alters = [
        'titulo_interno' => "ALTER TABLE landing_pages ADD COLUMN titulo_interno VARCHAR(200) NULL AFTER titulo",
        'modo' => "ALTER TABLE landing_pages ADD COLUMN modo ENUM('html','dinamica') NOT NULL DEFAULT 'html' AFTER slug",
        'editor_version' => "ALTER TABLE landing_pages ADD COLUMN editor_version TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER modo",
        'item_tipo' => "ALTER TABLE landing_pages ADD COLUMN item_tipo ENUM('curso','evento','producto') NULL AFTER editor_version",
        'item_id' => "ALTER TABLE landing_pages ADD COLUMN item_id INT UNSIGNED NULL AFTER item_tipo",
        'contenido_json' => "ALTER TABLE landing_pages ADD COLUMN contenido_json MEDIUMTEXT NULL AFTER contenido_html",
        'contenido_secundario' => "ALTER TABLE landing_pages ADD COLUMN contenido_secundario MEDIUMTEXT NULL AFTER contenido_json",
        'secundario_condicion' => "ALTER TABLE landing_pages ADD COLUMN secundario_condicion ENUM('ninguna','fecha','inicio_evento','fin_evento','inicio_promocion','fin_promocion') NOT NULL DEFAULT 'ninguna' AFTER contenido_secundario",
        'secundario_fecha' => "ALTER TABLE landing_pages ADD COLUMN secundario_fecha DATETIME NULL AFTER secundario_condicion",
        'css_personalizado' => "ALTER TABLE landing_pages ADD COLUMN css_personalizado MEDIUMTEXT NULL AFTER contenido_json",
        'seo_titulo' => "ALTER TABLE landing_pages ADD COLUMN seo_titulo VARCHAR(200) NULL AFTER css_personalizado",
        'seo_descripcion' => "ALTER TABLE landing_pages ADD COLUMN seo_descripcion VARCHAR(320) NULL AFTER seo_titulo",
        'seo_imagen' => "ALTER TABLE landing_pages ADD COLUMN seo_imagen VARCHAR(500) NULL AFTER seo_descripcion",
    ];
    foreach ($alters as $nombre => $sql) {
        if (isset($columnas[$nombre])) continue;
        if (!$conn->query($sql)) {
            throw new RuntimeException('No se pudo preparar el editor de landings: ' . $conn->error);
        }
    }

    $indiceItem = $conn->query("SHOW INDEX FROM landing_pages WHERE Key_name = 'idx_landing_item'");
    $tieneIndiceItem = $indiceItem && $indiceItem->num_rows > 0;
    if ($indiceItem instanceof mysqli_result) $indiceItem->free();
    if (!$tieneIndiceItem && !$conn->query('ALTER TABLE landing_pages ADD KEY idx_landing_item (item_tipo, item_id)')) {
        throw new RuntimeException('No se pudo preparar el índice de landings: ' . $conn->error);
    }
}

/** Convierte los bloques de la primera versión al lienzo único editable. */
function landing_bloques_a_html_editor(array $bloques): string
{
    $salida=[];
    foreach($bloques as $b){
        if(!is_array($b))continue;
        $tipo=preg_replace('/[^a-z_]/','',(string)($b['tipo']??'texto'));
        $titulo=htmlspecialchars((string)($b['titulo']??''),ENT_QUOTES,'UTF-8');
        $contenido=(string)($b['contenido']??'');
        if(!preg_match('/<\w+\b/',$contenido))$contenido='<p>'.nl2br(htmlspecialchars($contenido,ENT_QUOTES,'UTF-8')).'</p>';
        $imagen=htmlspecialchars((string)($b['imagen']??''),ENT_QUOTES,'UTF-8');
        $etiqueta=htmlspecialchars((string)($b['etiqueta']??''),ENT_QUOTES,'UTF-8');
        $cuerpo=$titulo!==''?'<h2>'.$titulo.'</h2>':'';
        if($tipo==='hero'&&$titulo!=='')$cuerpo='<h1>'.$titulo.'</h1>';
        if($tipo==='oferta')$cuerpo.='<div class="landing-precio">[precio]</div>';
        if($contenido!=='<p></p>')$cuerpo.=$contenido;
        if($imagen!=='')$cuerpo.='<img src="'.$imagen.'" alt="" class="landing-imagen">';
        if($tipo==='cta')$cuerpo.='<p><a class="landing-cta" href="[cta_url]">'.($etiqueta?:'Continuar').' →</a></p>';
        if($tipo==='contador')$cuerpo.='<div class="landing-contador" data-hasta="'.htmlspecialchars((string)($b['hasta']??''),ENT_QUOTES,'UTF-8').'">Tiempo restante</div>';
        $salida[]='<section class="landing-editor-seccion landing-ancho-limitado landing-formato-'.$tipo.'" data-fondo="#fffaf0">'.$cuerpo.'</section>';
    }
    return implode("\n",$salida);
}

function landing_limpiar_css(string $css): string
{
    $css = trim($css);
    if ($css === '') return '';
    if (preg_match('/@import|javascript\s*:|expression\s*\(|<\/?style|<\/?script/i', $css)) {
        throw new RuntimeException('El CSS contiene una regla no permitida (@import, script, expression o etiquetas HTML).');
    }
    if (!str_contains($css, '.pf-landing-dinamica')) {
        throw new RuntimeException('El CSS debe estar encapsulado bajo .pf-landing-dinamica para no modificar el menú ni otras páginas.');
    }
    if (preg_match('/(^|[},])\s*(?:html|body|:root)\b/i', $css)) {
        throw new RuntimeException('No uses selectores globales html, body o :root; coloca las variables en .pf-landing-dinamica.');
    }
    return $css;
}

function landing_limpiar_html_editor(string $html): string
{
    $html=preg_replace('~<script\b[^>]*>.*?</script\s*>~is','',$html);
    $html=preg_replace('/\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i','',$html);
    $html=preg_replace('/\s(?:href|src)\s*=\s*(["\'])\s*(?:javascript|file):.*?\1/i','',$html);
    // Restos que no son contenido: atributos/variables que inyecta la extensión
    // Dark Reader del navegador del admin y la clase de selección del editor.
    $html=preg_replace('/\sdata-darkreader-[\w-]+\s*=\s*("[^"]*"|\'[^\']*\')/i','',$html);
    $html=preg_replace('/--darkreader-[\w-]+\s*:\s*[^;"\']*;?\s*/i','',$html);
    $html=preg_replace_callback('/\sclass\s*=\s*"([^"]*)"/i',static function($m){$c=trim(preg_replace('/\s+/',' ',preg_replace('/(^|\s)pf-seleccionado(?=\s|$)/','$1',$m[1])));return $c===''?'':' class="'.$c.'"';},$html);
    $html=preg_replace('/\sstyle\s*=\s*"\s*"/i','',$html);
    return trim((string)$html);
}

function landing_normalizar_bloques(string $json): array
{
    if (trim($json) === '') return [];
    $datos = json_decode($json, true);
    if (!is_array($datos)) throw new RuntimeException('No se pudo interpretar el contenido de la landing.');
    $tipos = ['hero', 'texto', 'beneficios', 'imagen', 'oferta', 'cta', 'contador', 'faq', 'html'];
    $condiciones = ['siempre', 'promocion', 'preventa', 'antes_evento', 'durante_evento', 'despues_evento', 'con_cupo', 'sin_cupo', 'miembros', 'sin_compra'];
    $salida = [];
    foreach (array_slice($datos, 0, 60) as $bloque) {
        if (!is_array($bloque) || !in_array($bloque['tipo'] ?? '', $tipos, true)) continue;
        $salida[] = [
            'tipo' => $bloque['tipo'],
            'titulo' => mb_substr(trim((string) ($bloque['titulo'] ?? '')), 0, 250),
            'contenido' => (string) ($bloque['contenido'] ?? ''),
            'imagen' => mb_substr(trim((string) ($bloque['imagen'] ?? '')), 0, 500),
            'etiqueta' => mb_substr(trim((string) ($bloque['etiqueta'] ?? '')), 0, 120),
            'condicion' => in_array($bloque['condicion'] ?? '', $condiciones, true) ? $bloque['condicion'] : 'siempre',
            'desde' => trim((string) ($bloque['desde'] ?? '')),
            'hasta' => trim((string) ($bloque['hasta'] ?? '')),
        ];
    }
    return $salida;
}
