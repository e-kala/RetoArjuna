<?php
// Instrumento interactivo de lección: un recorrido por páginas (texto, campos,
// listas, imagen con panel superpuesto) definido como documento JSON por el
// admin dentro del editor de la lección. El contenido del documento es SOLO
// datos (nunca HTML ni JS): el servidor valida y normaliza todo al guardar, y
// vuelve a validar cada respuesta del estudiante.
//
// Tablas:
//   leccion_instrumentos             — documento JSON (1 por lección)
//   leccion_instrumento_respuestas   — valor por campo y usuario (JSON)
//   leccion_instrumento_estado       — página actual, completado, Mi proceso

require_once __DIR__ . '/wizard_procesos.php';

const LECCION_INSTRUMENTO_TIPOS = ['texto_corto', 'texto_largo', 'opcion_unica', 'lista_textos'];
const LECCION_INSTRUMENTO_ANCLAS = ['arriba-izquierda', 'arriba-centro', 'arriba-derecha', 'centro-izquierda', 'centro', 'centro-derecha', 'abajo-izquierda', 'abajo-centro', 'abajo-derecha'];
const LECCION_INSTRUMENTO_OPERADORES = ['igual', 'distinto', 'no_vacio'];
const LECCION_INSTRUMENTO_BLOQUES = ['parrafo', 'titulo', 'subtitulo', 'cita', 'nota', 'lista', 'llamado', 'preguntas'];
const LECCION_INSTRUMENTO_CARPETA_IMAGENES = 'uploads/leccion_instrumento/';
// Variables de Mi Proceso: siempre disponibles, leen el «cambio activo» del
// estudiante (el último que editó, o el que eligió en el instrumento).
const LECCION_INSTRUMENTO_VARIABLES_MP = [
    'mp_area' => 'texto_corto', 'mp_cambio' => 'texto_largo', 'mp_para_que' => 'texto_largo',
    'mp_acciones' => 'lista_textos', 'mp_avance' => 'texto_corto', 'mp_conveniencia' => 'texto_corto',
    // (2026-11-27) más datos del cambio activo
    'mp_estado' => 'texto_corto', 'mp_satisfaccion_area' => 'texto_corto', 'mp_proxima_accion' => 'texto_corto',
    'mp_fecha_proxima_accion' => 'texto_corto', 'mp_accion_elegida' => 'texto_corto',
];

function leccion_instrumento_asegurar_esquema(mysqli $conn): void
{
    static $preparado = false;
    if ($preparado) return;

    $sentencias = [
        "CREATE TABLE IF NOT EXISTS leccion_instrumentos (
          id INT UNSIGNED NOT NULL AUTO_INCREMENT,
          leccion_id INT UNSIGNED NOT NULL,
          activo TINYINT(1) NOT NULL DEFAULT 1,
          documento_json LONGTEXT NOT NULL,
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (id),
          UNIQUE KEY uq_li_leccion (leccion_id),
          CONSTRAINT fk_li_leccion FOREIGN KEY (leccion_id) REFERENCES lecciones (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS leccion_instrumento_respuestas (
          instrumento_id INT UNSIGNED NOT NULL,
          usuario_id INT UNSIGNED NOT NULL,
          campo_key VARCHAR(64) NOT NULL,
          valor_json MEDIUMTEXT NOT NULL,
          updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (instrumento_id, usuario_id, campo_key),
          CONSTRAINT fk_lir_instrumento FOREIGN KEY (instrumento_id) REFERENCES leccion_instrumentos (id) ON DELETE CASCADE,
          CONSTRAINT fk_lir_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS leccion_instrumento_estado (
          instrumento_id INT UNSIGNED NOT NULL,
          usuario_id INT UNSIGNED NOT NULL,
          pagina_key VARCHAR(64) NOT NULL,
          completado_at DATETIME DEFAULT NULL,
          mi_proceso_at DATETIME DEFAULT NULL,
          mi_proceso_proceso_id INT UNSIGNED DEFAULT NULL,
          updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (instrumento_id, usuario_id),
          CONSTRAINT fk_lie_instrumento FOREIGN KEY (instrumento_id) REFERENCES leccion_instrumentos (id) ON DELETE CASCADE,
          CONSTRAINT fk_lie_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ];
    foreach ($sentencias as $sql) {
        if (!$conn->query($sql)) {
            throw new RuntimeException('No se pudo preparar el instrumento: ' . $conn->error);
        }
    }
    // Cambio de Mi Proceso con el que trabaja el estudiante en este instrumento (NULL = el último editado).
    $existe = $conn->query("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'leccion_instrumento_estado' AND COLUMN_NAME = 'proceso_activo_id'")->fetch_row();
    if (!$existe && !$conn->query('ALTER TABLE leccion_instrumento_estado ADD COLUMN proceso_activo_id INT UNSIGNED DEFAULT NULL')) {
        throw new RuntimeException('No se pudo preparar el instrumento: ' . $conn->error);
    }
    // Acción del cambio activo que el estudiante eligió en el componente «Acciones».
    $existe = $conn->query("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'leccion_instrumento_estado' AND COLUMN_NAME = 'accion_elegida_id'")->fetch_row();
    if (!$existe && !$conn->query('ALTER TABLE leccion_instrumento_estado ADD COLUMN accion_elegida_id INT UNSIGNED DEFAULT NULL')) {
        throw new RuntimeException('No se pudo preparar el instrumento: ' . $conn->error);
    }
    // 3a Actualización: versión con instantánea inmutable, objetivo, criterio y método.
    foreach ([
        'version' => 'INT UNSIGNED NOT NULL DEFAULT 1',
        'objetivo_pedagogico' => 'TEXT DEFAULT NULL',
        'criterio_observable' => 'TEXT DEFAULT NULL',
        'metodo_validacion' => "VARCHAR(20) NOT NULL DEFAULT 'pendiente'",
    ] as $col => $def) {
        if (!$conn->query("SHOW COLUMNS FROM leccion_instrumentos LIKE '$col'")->fetch_row()) {
            $conn->query("ALTER TABLE leccion_instrumentos ADD COLUMN $col $def");
        }
    }
    $conn->query("CREATE TABLE IF NOT EXISTS leccion_instrumento_versiones (
        instrumento_id INT UNSIGNED NOT NULL,
        version INT UNSIGNED NOT NULL,
        documento_json LONGTEXT NOT NULL,
        objetivo_pedagogico TEXT DEFAULT NULL,
        criterio_observable TEXT DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (instrumento_id, version),
        CONSTRAINT fk_liv_instrumento FOREIGN KEY (instrumento_id) REFERENCES leccion_instrumentos (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $conn->query("INSERT IGNORE INTO leccion_instrumento_versiones (instrumento_id, version, documento_json, objetivo_pedagogico, criterio_observable)
        SELECT id, version, documento_json, objetivo_pedagogico, criterio_observable FROM leccion_instrumentos");
    $existe = $conn->query("SHOW COLUMNS FROM leccion_instrumento_estado LIKE 'borrador_para_que'")->fetch_row();
    if (!$existe && !$conn->query('ALTER TABLE leccion_instrumento_estado ADD COLUMN borrador_para_que TEXT DEFAULT NULL, ADD COLUMN borrador_para_que_proceso_id INT UNSIGNED DEFAULT NULL')) {
        throw new RuntimeException('No se pudo preparar el borrador del para qué: ' . $conn->error);
    }
    $preparado = true;
}

/* ---------------------------------------------------------------------------
 * Normalización y validación del documento (lado admin, al guardar)
 * ------------------------------------------------------------------------- */

function leccion_instrumento_clave($valor, string $contexto): string
{
    $clave = is_string($valor) ? trim($valor) : '';
    if (!preg_match('/^[a-z][a-z0-9_]{1,40}$/', $clave)) {
        throw new RuntimeException("La clave interna de $contexto no es válida.");
    }
    return $clave;
}

function leccion_instrumento_texto($valor, int $max, bool $multilinea = false): string
{
    $texto = is_scalar($valor) ? (string) $valor : '';
    $texto = strip_tags($texto);
    $texto = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $texto) ?? '';
    $texto = $multilinea ? str_replace("\r\n", "\n", trim($texto)) : trim(preg_replace('/\s+/u', ' ', $texto) ?? '');
    return mb_substr($texto, 0, $max);
}

/*
 * Contenido enriquecido de una página (editor tipo lecciones: formato e
 * imágenes). Se guarda como HTML pasado por una lista blanca: etiquetas de
 * texto, listas, citas, enlaces e imágenes; estilos solo tipográficos y
 * clases solo del instrumento. Todo lo demás se quita (y lo peligroso, con
 * su contenido). Las respuestas del estudiante se insertan escapadas.
 */
const LECCION_INSTRUMENTO_HTML_MAX = 40000;
const LECCION_INSTRUMENTO_MARCA_PREGUNTAS = '[preguntas]';

function leccion_instrumento_html_limpio($valor): string
{
    $html = is_string($valor) ? trim($valor) : '';
    if ($html === '' || trim(strip_tags($html, '<img>')) === '') return '';

    $permitidas = [
        'p' => [], 'br' => [], 'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 's' => [], 'strike' => [],
        'sub' => [], 'sup' => [], 'span' => [], 'div' => [], 'font' => ['color'],
        'h1' => [], 'h2' => [], 'h3' => [], 'h4' => [], 'h5' => [], 'h6' => [],
        'ul' => [], 'ol' => [], 'li' => [], 'blockquote' => [],
        'a' => ['href', 'target'], 'img' => ['src', 'alt'],
    ];
    $eliminarConContenido = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'textarea', 'select',
        'svg', 'math', 'template', 'link', 'meta', 'noscript', 'video', 'audio', 'canvas', 'frame', 'frameset', 'base', 'title', 'head'];
    $estilosPermitidos = ['color', 'background-color', 'font-size', 'font-family', 'font-weight', 'font-style', 'text-align', 'text-decoration', 'text-decoration-line'];

    $dom = new DOMDocument('1.0', 'UTF-8');
    $previo = libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8"?><div id="pf-instr-raiz">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($previo);
    $raiz = $dom->getElementById('pf-instr-raiz');
    if (!$raiz) return '';

    $limpiar = static function (DOMNode $nodo) use (&$limpiar, $permitidas, $eliminarConContenido, $estilosPermitidos): void {
        foreach (iterator_to_array($nodo->childNodes) as $hijo) {
            if ($hijo instanceof DOMText) continue;
            if (!$hijo instanceof DOMElement) { $nodo->removeChild($hijo); continue; }
            $tag = strtolower($hijo->tagName);
            if (in_array($tag, $eliminarConContenido, true)) { $nodo->removeChild($hijo); continue; }
            $limpiar($hijo);
            if (!isset($permitidas[$tag])) {
                // Etiqueta desconocida: se conserva su contenido, sin la etiqueta.
                while ($hijo->firstChild) $nodo->insertBefore($hijo->firstChild, $hijo);
                $nodo->removeChild($hijo);
                continue;
            }
            foreach (iterator_to_array($hijo->attributes) as $atributo) {
                $nombre = strtolower($atributo->name);
                $valor = trim($atributo->value);
                $conservar = false;
                if ($nombre === 'class') {
                    $clases = array_filter(preg_split('/\s+/', $valor) ?: [], static fn($c) => (bool) preg_match('/^(pf-instr-[a-z0-9-]{1,40}|ql-align-(center|right|justify))$/', $c));
                    if ($clases) { $hijo->setAttribute('class', implode(' ', $clases)); $conservar = true; }
                } elseif ($nombre === 'style') {
                    $limpias = [];
                    foreach (explode(';', $valor) as $declaracion) {
                        [$prop, $val] = array_pad(array_map('trim', explode(':', $declaracion, 2)), 2, '');
                        $prop = strtolower($prop);
                        if (in_array($prop, $estilosPermitidos, true) && $val !== '' && preg_match('/^[#\w\s,.\'"%()-]{1,120}$/u', $val) && !preg_match('/url\s*\(|expression|javascript/i', $val)) {
                            $limpias[] = $prop . ': ' . $val;
                        }
                    }
                    if ($limpias) { $hijo->setAttribute('style', implode('; ', $limpias)); $conservar = true; }
                } elseif (in_array($nombre, $permitidas[$tag], true)) {
                    if ($nombre === 'href') $conservar = (bool) preg_match('#^(https?://|mailto:)#i', $valor);
                    elseif ($nombre === 'src') $conservar = (bool) preg_match('#^(https?://|/)[^\s"\'<>]+$#i', $valor);
                    elseif ($nombre === 'target') $conservar = $valor === '_blank';
                    elseif ($nombre === 'color') $conservar = (bool) preg_match('/^#?[0-9a-f]{3,8}$|^[a-z]{3,20}$/i', $valor);
                    else $conservar = true;
                }
                if (!$conservar) $hijo->removeAttribute($atributo->name);
            }
            if ($tag === 'a' && $hijo->getAttribute('target') === '_blank') $hijo->setAttribute('rel', 'noopener noreferrer');
            if ($tag === 'img' && !$hijo->hasAttribute('src')) $nodo->removeChild($hijo);
        }
    };
    $limpiar($raiz);

    $salida = '';
    foreach ($raiz->childNodes as $hijo) $salida .= $dom->saveHTML($hijo);
    return trim($salida);
}

/** Texto visible de un HTML (para validar variables y armar el guion). */
function leccion_instrumento_html_a_texto(string $html): string
{
    $html = preg_replace('#<(br|/p|/h[1-6]|/li|/blockquote|/div)\b[^>]*>#i', "$0\n", $html) ?? $html;
    return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

/** Divide el HTML en lo que va antes y después de las preguntas (marca «[preguntas]» en su propio párrafo). */
function leccion_instrumento_html_partes(string $html): array
{
    $partes = preg_split('#<p\b[^>]*>\s*\[preguntas\]\s*(?:<br\s*/?>)?\s*</p>#i', $html, 2);
    return [trim($partes[0]), isset($partes[1]) ? trim($partes[1]) : null];
}

/** Variables {{nombre}} presentes en un texto. */
function leccion_instrumento_variables_en_texto(string $texto): array
{
    preg_match_all('/\{\{([a-z][a-z0-9_]{1,30})\}\}/', $texto, $coincidencias);
    return array_values(array_unique($coincidencias[1]));
}

function leccion_instrumento_validar_textos_variables(string $texto, array $variablesDisponibles, string $contexto): void
{
    foreach (leccion_instrumento_variables_en_texto($texto) as $variable) {
        if (!isset($variablesDisponibles[$variable])) {
            throw new RuntimeException(ucfirst("$contexto usa la variable {{{$variable}}} que no existe antes de esa página."));
        }
    }
}

function leccion_instrumento_condicion_valida($condicion, array $camposPrevios, string $contexto): ?array
{
    if ($condicion === null || $condicion === '' || $condicion === []) return null;
    if (!is_array($condicion)) throw new RuntimeException("La condición de $contexto no es válida.");

    $campo = leccion_instrumento_clave($condicion['campo'] ?? '', 'condición de ' . $contexto);
    if (!isset($camposPrevios[$campo])) {
        throw new RuntimeException("La condición de $contexto debe apuntar a una pregunta anterior.");
    }
    $operador = (string) ($condicion['operador'] ?? 'igual');
    if (!in_array($operador, LECCION_INSTRUMENTO_OPERADORES, true)) {
        throw new RuntimeException("El operador de la condición de $contexto no es válido.");
    }
    $valor = '';
    if ($operador !== 'no_vacio') {
        $valor = leccion_instrumento_texto($condicion['valor'] ?? '', 200);
        if ($camposPrevios[$campo]['tipo'] === 'opcion_unica' && !in_array($valor, $camposPrevios[$campo]['opciones'], true)) {
            throw new RuntimeException("La condición de $contexto usa una opción que ya no existe.");
        }
    }
    return ['campo' => $campo, 'operador' => $operador, 'valor' => $valor];
}

/**
 * Bloques de contenido de una página (solo datos, nunca HTML). El bloque
 * «preguntas» marca dónde van las preguntas; si no está, van al final.
 */
function leccion_instrumento_bloques_validos($entrada, array $variablesDisponibles, string $contexto): array
{
    if ($entrada === null || $entrada === '') return [];
    if (!is_array($entrada) || count($entrada) > 20) {
        throw new RuntimeException(ucfirst("$contexto tiene demasiados bloques de contenido (máximo 20)."));
    }
    $bloques = [];
    $hayPreguntas = false;
    foreach (array_values($entrada) as $k => $b) {
        $ctx = 'el bloque ' . ($k + 1) . " de $contexto";
        $tipo = is_array($b) ? (string) ($b['tipo'] ?? '') : '';
        if (!in_array($tipo, LECCION_INSTRUMENTO_BLOQUES, true)) {
            throw new RuntimeException(ucfirst("$ctx tiene un tipo no válido."));
        }
        $limpio = ['tipo' => $tipo];
        if ($tipo === 'preguntas') {
            if ($hayPreguntas) throw new RuntimeException(ucfirst("$contexto solo puede indicar una vez dónde van las preguntas."));
            $hayPreguntas = true;
        } elseif ($tipo === 'lista') {
            $items = [];
            foreach ((array) ($b['items'] ?? []) as $item) {
                $t = leccion_instrumento_texto($item, 300);
                if ($t !== '') $items[] = $t;
            }
            if (!$items || count($items) > 15) throw new RuntimeException(ucfirst("$ctx necesita entre 1 y 15 elementos."));
            leccion_instrumento_validar_textos_variables(implode(' ', $items), $variablesDisponibles, ucfirst($ctx));
            $limpio['items'] = $items;
            $limpio['numerada'] = !empty($b['numerada']);
        } else {
            $limpio['texto'] = leccion_instrumento_texto($b['texto'] ?? '', 2000, true);
            if ($tipo === 'cita') $limpio['etiqueta'] = leccion_instrumento_texto($b['etiqueta'] ?? '', 80);
            if ($tipo === 'nota') {
                $limpio['titulo'] = leccion_instrumento_texto($b['titulo'] ?? '', 150);
                $limpio['color'] = ($b['color'] ?? '') === 'verde' ? 'verde' : 'amarillo';
            }
            if ($tipo === 'parrafo') $limpio['enfasis'] = !empty($b['enfasis']);
            if ($limpio['texto'] === '' && ($limpio['titulo'] ?? '') === '') {
                throw new RuntimeException(ucfirst("$ctx está vacío."));
            }
            leccion_instrumento_validar_textos_variables($limpio['texto'] . ' ' . ($limpio['titulo'] ?? '') . ' ' . ($limpio['etiqueta'] ?? ''), $variablesDisponibles, ucfirst($ctx));
        }
        $bloques[] = $limpio;
    }
    return $bloques;
}

/**
 * Valida y limpia el documento completo. Devuelve el documento normalizado
 * listo para guardarse o lanza RuntimeException con un mensaje para el admin.
 */
function leccion_instrumento_normalizar($entrada): array
{
    if (is_string($entrada)) {
        $entrada = json_decode($entrada, true);
    }
    if (!is_array($entrada)) {
        throw new RuntimeException('El instrumento no tiene un formato válido.');
    }
    $paginasEntrada = $entrada['paginas'] ?? [];
    if (!is_array($paginasEntrada) || count($paginasEntrada) < 1 || count($paginasEntrada) > 30) {
        throw new RuntimeException('Un instrumento necesita entre 1 y 30 páginas.');
    }

    $clavesUsadas = [];
    $camposPrevios = [];
    $variablesDisponibles = LECCION_INSTRUMENTO_VARIABLES_MP;
    $paginas = [];
    $ultimoInicio = null;

    foreach ($paginasEntrada as $i => $paginaEntrada) {
        $numero = $i + 1;
        if (!is_array($paginaEntrada)) throw new RuntimeException("La página $numero no es válida.");

        $pKey = leccion_instrumento_clave($paginaEntrada['key'] ?? '', "la página $numero");
        if (isset($clavesUsadas[$pKey])) throw new RuntimeException("La clave de la página $numero está repetida.");
        $clavesUsadas[$pKey] = true;

        $titulo = leccion_instrumento_texto($paginaEntrada['titulo'] ?? '', 200);
        if ($titulo === '') throw new RuntimeException("La página $numero necesita un título.");
        $texto = leccion_instrumento_texto($paginaEntrada['texto'] ?? '', 4000, true);
        $contextoPagina = "la página $numero";
        leccion_instrumento_validar_textos_variables($titulo . ' ' . $texto, $variablesDisponibles, $contextoPagina);

        $imagen = trim((string) ($paginaEntrada['imagen'] ?? ''));
        if ($imagen !== '' && !preg_match('#^uploads/leccion_instrumento/[a-f0-9]{32}\.(jpg|png|webp|gif)$#', $imagen)) {
            throw new RuntimeException("La imagen de $contextoPagina no es válida.");
        }
        $ancla = (string) ($paginaEntrada['overlay'] ?? 'centro');
        if (!in_array($ancla, LECCION_INSTRUMENTO_ANCLAS, true)) {
            throw new RuntimeException("La posición del panel en $contextoPagina no es válida.");
        }

        $condicionPagina = leccion_instrumento_condicion_valida($paginaEntrada['condicion'] ?? null, $camposPrevios, $contextoPagina);
        $variante = ($paginaEntrada['variante'] ?? '') === 'portada' ? 'portada' : 'normal';
        $htmlPagina = leccion_instrumento_html_limpio($paginaEntrada['html'] ?? '');
        if ($htmlPagina !== '') {
            // Con contenido enriquecido, los bloques y el texto plano anteriores ya no aplican.
            if (strlen($htmlPagina) > LECCION_INSTRUMENTO_HTML_MAX) {
                throw new RuntimeException(ucfirst("el contenido de $contextoPagina es demasiado largo."));
            }
            if (substr_count($htmlPagina, LECCION_INSTRUMENTO_MARCA_PREGUNTAS) > 1) {
                throw new RuntimeException(ucfirst("$contextoPagina solo puede indicar una vez dónde van las preguntas."));
            }
            leccion_instrumento_validar_textos_variables(leccion_instrumento_html_a_texto($htmlPagina), $variablesDisponibles, $contextoPagina);
            $bloquesPagina = [];
            $texto = '';
        } else {
            $bloquesPagina = leccion_instrumento_bloques_validos($paginaEntrada['bloques'] ?? [], $variablesDisponibles, $contextoPagina);
        }

        $camposEntrada = $paginaEntrada['campos'] ?? [];
        if (!is_array($camposEntrada) || count($camposEntrada) > 20) {
            throw new RuntimeException(ucfirst("$contextoPagina tiene demasiadas preguntas (máximo 20)."));
        }
        $campos = [];
        foreach ($camposEntrada as $j => $campoEntrada) {
            $contextoCampo = 'la pregunta ' . ($j + 1) . " de $contextoPagina";
            if (!is_array($campoEntrada)) throw new RuntimeException(ucfirst("$contextoCampo no es válida."));

            $cKey = leccion_instrumento_clave($campoEntrada['key'] ?? '', $contextoCampo);
            if (isset($clavesUsadas[$cKey])) throw new RuntimeException("La clave de $contextoCampo está repetida.");
            $clavesUsadas[$cKey] = true;

            $tipo = (string) ($campoEntrada['tipo'] ?? '');
            if (!in_array($tipo, LECCION_INSTRUMENTO_TIPOS, true)) {
                throw new RuntimeException("El tipo de $contextoCampo no es válido.");
            }
            $etiqueta = leccion_instrumento_texto($campoEntrada['etiqueta'] ?? '', 300);
            if ($etiqueta === '') throw new RuntimeException(ucfirst("$contextoCampo necesita un enunciado."));
            $ayuda = leccion_instrumento_texto($campoEntrada['ayuda'] ?? '', 500);
            leccion_instrumento_validar_textos_variables($etiqueta . ' ' . $ayuda, $variablesDisponibles, $contextoCampo);

            $variable = trim((string) ($campoEntrada['variable'] ?? ''));
            if ($variable !== '') {
                if (!preg_match('/^[a-z][a-z0-9_]{1,30}$/', $variable)) {
                    throw new RuntimeException("El nombre de variable de $contextoCampo no es válido (minúsculas, números y guion bajo).");
                }
                if (strpos($variable, 'mp_') === 0) {
                    throw new RuntimeException("Las variables que empiezan con «mp_» están reservadas para Mi Proceso ($contextoCampo).");
                }
                if (isset($variablesDisponibles[$variable]) || in_array($variable, array_column($campos, 'variable'), true)) {
                    throw new RuntimeException("La variable «$variable» ya está usada.");
                }
            }

            $opciones = [];
            $min = 0;
            $max = 1;
            $inicio = 1;
            if ($tipo === 'opcion_unica') {
                $opcionesEntrada = $campoEntrada['opciones'] ?? [];
                if (!is_array($opcionesEntrada) || count($opcionesEntrada) < 2 || count($opcionesEntrada) > 12) {
                    throw new RuntimeException(ucfirst("$contextoCampo necesita entre 2 y 12 opciones."));
                }
                $valoresOpcion = [];
                foreach ($opcionesEntrada as $opcionEntrada) {
                    $valor = leccion_instrumento_clave($opcionEntrada['value'] ?? '', 'una opción de ' . $contextoCampo);
                    if (isset($valoresOpcion[$valor])) throw new RuntimeException("Hay opciones repetidas en $contextoCampo.");
                    $valoresOpcion[$valor] = true;
                    $etiquetaOpcion = leccion_instrumento_texto($opcionEntrada['label'] ?? '', 300);
                    if ($etiquetaOpcion === '') throw new RuntimeException("Una opción de $contextoCampo no tiene texto.");
                    $opciones[] = ['value' => $valor, 'label' => $etiquetaOpcion];
                }
            } elseif ($tipo === 'lista_textos') {
                $min = (int) ($campoEntrada['min'] ?? 0);
                $max = (int) ($campoEntrada['max'] ?? 5);
                if ($min < 0 || $max < 1 || $max > 10 || $min > $max) {
                    throw new RuntimeException("Los límites de la lista en $contextoCampo no son válidos (máximo 10 elementos).");
                }
                // Numeración visible: permite continuar una lista en otra página (3, 4, 5…).
                $inicio = max(1, min(20, (int) ($campoEntrada['inicio'] ?? 1)));
            }

            $condicionCampo = leccion_instrumento_condicion_valida($campoEntrada['condicion'] ?? null, $camposPrevios, $contextoCampo);
            // La respuesta se guarda también en Mi Proceso (hoy: el «para qué» del cambio activo).
            $destino = (string) ($campoEntrada['mi_proceso_destino'] ?? '');
            if ($destino !== '') {
                if ($destino !== 'para_que' || !in_array($tipo, ['texto_corto', 'texto_largo'], true)) {
                    throw new RuntimeException(ucfirst("$contextoCampo solo puede guardarse en Mi Proceso como «para qué» si es de texto."));
                }
            }

            $campo = [
                'key' => $cKey,
                'tipo' => $tipo,
                'etiqueta' => $etiqueta,
                'ayuda' => $ayuda,
                'requerido' => !empty($campoEntrada['requerido']),
                'ocultar_etiqueta' => !empty($campoEntrada['ocultar_etiqueta']),
                'variable' => $variable,
                'opciones' => $opciones,
                'min' => $min,
                'max' => $max,
                'inicio' => $inicio,
                'condicion' => $condicionCampo,
                'mi_proceso_destino' => $destino,
            ];
            $campos[] = $campo;
            $camposPrevios[$cKey] = [
                'tipo' => $tipo,
                'opciones' => array_column($opciones, 'value'),
            ];
            if ($variable !== '') {
                $variablesDisponibles[$variable] = $tipo;
            }
        }

        // Momento del audio/video en que aparece la página (modo presentación).
        $inicioSeg = $paginaEntrada['inicio_seg'] ?? null;
        if ($inicioSeg === '' || $inicioSeg === null) {
            $inicioSeg = null;
        } elseif (!is_numeric($inicioSeg) || (int) $inicioSeg < 0 || (int) $inicioSeg > 43200) {
            throw new RuntimeException(ucfirst("el momento de $contextoPagina no es válido (máximo 12 horas)."));
        } else {
            $inicioSeg = (int) $inicioSeg;
            if ($ultimoInicio !== null && $inicioSeg <= $ultimoInicio) {
                throw new RuntimeException(ucfirst("$contextoPagina debe aparecer después que la página anterior con momento (revisa los tiempos)."));
            }
            $ultimoInicio = $inicioSeg;
        }

        $cambioActivo = null;
        if (!empty($paginaEntrada['cambio_activo'])) {
            $c = is_array($paginaEntrada['cambio_activo']) ? $paginaEntrada['cambio_activo'] : [];
            // selector: elegir otro cambio · areas: filtrar esa lista por área · acciones: elegir una acción del cambio · fija: tarjeta visible al bajar
            $cambioActivo = ['selector' => !empty($c['selector']), 'fija' => !empty($c['fija']), 'areas' => !empty($c['areas']), 'acciones' => !empty($c['acciones'])];
        }
        $paginas[] = [
            'key' => $pKey,
            'cambio_activo' => $cambioActivo,
            'inicio_seg' => $inicioSeg,
            'titulo' => $titulo,
            'texto' => $texto,
            'imagen' => $imagen,
            'overlay' => $ancla,
            'variante' => $variante,
            'html' => $htmlPagina,
            'bloques' => $bloquesPagina,
            'condicion' => $condicionPagina,
            'campos' => $campos,
        ];
    }

    $miProceso = null;
    $miProcesoEntrada = $entrada['mi_proceso'] ?? null;
    if (is_array($miProcesoEntrada) && array_filter($miProcesoEntrada)) {
        $miProceso = ['area' => '', 'area_detalle' => '', 'cambio' => '', 'acciones' => []];
        // área / área escrita aparte / cambio: una variable de texto u opción cada una.
        foreach (['area', 'area_detalle', 'cambio'] as $rol) {
            $variable = trim((string) ($miProcesoEntrada[$rol] ?? ''));
            if ($variable === '') continue;
            if (!isset($variablesDisponibles[$variable]) || strpos($variable, 'mp_') === 0) {
                throw new RuntimeException("Mi proceso usa la variable «$variable» que no existe.");
            }
            if ($variablesDisponibles[$variable] === 'lista_textos') {
                throw new RuntimeException("La variable de «$rol» en Mi proceso no puede ser una lista.");
            }
            $miProceso[$rol] = $variable;
        }
        // acciones: una o varias listas (p. ej. una lista que continúa en otra página).
        $acciones = $miProcesoEntrada['acciones'] ?? [];
        foreach (array_filter(array_map('trim', is_array($acciones) ? array_map('strval', $acciones) : [(string) $acciones])) as $variable) {
            if (($variablesDisponibles[$variable] ?? '') !== 'lista_textos' || strpos($variable, 'mp_') === 0) {
                throw new RuntimeException("Las acciones de Mi proceso deben ser listas («$variable» no lo es).");
            }
            if (!in_array($variable, $miProceso['acciones'], true)) $miProceso['acciones'][] = $variable;
        }
        if ($miProceso['area'] === '' || $miProceso['cambio'] === '') {
            throw new RuntimeException('Para usar Mi proceso elige la variable de área y la de cambio.');
        }
    }

    // Modo presentación: las páginas siguen un audio protegido o un video de
    // YouTube de la misma lección. Solo se guarda el identificador; el cliente
    // busca ese reproductor en la página de la lección.
    $sincronia = null;
    $sincroniaEntrada = $entrada['sincronia'] ?? null;
    if (is_array($sincroniaEntrada) && ($sincroniaEntrada['fuente'] ?? '') === 'narrador') {
        // Narrador: guion con etiquetas [página N] y [pausa N], leído con la voz de Asistente Arjuna.
        $guion = leccion_instrumento_texto($sincroniaEntrada['guion'] ?? '', 30000, true);
        if (strpos($guion, '{{') !== false) {
            throw new RuntimeException('El guion del narrador no puede usar variables {{…}}: la voz se genera una sola vez para todos.');
        }
        leccion_instrumento_guion_parsear($guion, $paginas);
        $sincronia = ['fuente' => 'narrador', 'guion' => $guion];
    } elseif (is_array($sincroniaEntrada) && ($sincroniaEntrada['fuente'] ?? '') !== '') {
        $fuente = (string) $sincroniaEntrada['fuente'];
        $idMedio = trim((string) ($sincroniaEntrada['id'] ?? ''));
        if ($fuente === 'audio' && ctype_digit($idMedio) && (int) $idMedio > 0) {
            $sincronia = ['fuente' => 'audio', 'id' => (string) (int) $idMedio];
        } elseif ($fuente === 'youtube' && preg_match('/^[A-Za-z0-9_-]{6,20}$/', $idMedio)) {
            $sincronia = ['fuente' => 'youtube', 'id' => $idMedio];
        } else {
            throw new RuntimeException('El audio o video para sincronizar no es válido.');
        }
        if (!array_filter($paginas, static fn($p) => $p['inicio_seg'] !== null)) {
            throw new RuntimeException('Para sincronizar con el audio o video, indica en qué momento aparece al menos una página.');
        }
    }

    return [
        'version' => 1,
        'titulo' => leccion_instrumento_texto($entrada['titulo'] ?? '', 200) ?: 'Instrumento interactivo',
        'estilo' => ($entrada['estilo'] ?? '') === 'cuaderno' ? 'cuaderno' : 'simple',
        'encabezado' => leccion_instrumento_texto($entrada['encabezado'] ?? '', 60),
        'pie' => leccion_instrumento_texto($entrada['pie'] ?? '', 80),
        'sincronia' => $sincronia,
        'paginas' => $paginas,
        'mi_proceso' => $miProceso,
    ];
}

/* ---------------------------------------------------------------------------
 * Motor: condiciones, páginas visibles, variables y validación de respuestas
 * ------------------------------------------------------------------------- */

function leccion_instrumento_valor_vacio($valor): bool
{
    if ($valor === null) return true;
    if (is_array($valor)) return count(array_filter($valor, static fn($v) => trim((string) $v) !== '')) === 0;
    return trim((string) $valor) === '';
}

function leccion_instrumento_cumple(?array $condicion, array $valores): bool
{
    if ($condicion === null) return true;
    $valor = $valores[$condicion['campo']] ?? null;
    switch ($condicion['operador']) {
        case 'no_vacio':
            return !leccion_instrumento_valor_vacio($valor);
        case 'distinto':
            $igual = is_array($valor) ? in_array($condicion['valor'], $valor, true) : (string) $valor === $condicion['valor'];
            return !$igual;
        case 'igual':
        default:
            return is_array($valor) ? in_array($condicion['valor'], $valor, true) : (string) $valor === $condicion['valor'];
    }
}

function leccion_instrumento_paginas_visibles(array $documento, array $valores): array
{
    $visibles = [];
    foreach ($documento['paginas'] as $indice => $pagina) {
        if (leccion_instrumento_cumple($pagina['condicion'], $valores)) {
            $visibles[] = $indice;
        }
    }
    return $visibles;
}

function leccion_instrumento_etiqueta_opcion(array $campo, string $valor): string
{
    foreach ($campo['opciones'] as $opcion) {
        if ($opcion['value'] === $valor) return $opcion['label'];
    }
    return $valor;
}

/** Texto legible de la respuesta de un campo, para sustituir variables. */
function leccion_instrumento_texto_respuesta(array $campo, $valor): string
{
    if ($campo['tipo'] === 'lista_textos') {
        $items = array_values(array_filter(array_map('strval', (array) $valor), static fn($v) => trim($v) !== ''));
        return $items ? implode(', ', $items) : '—';
    }
    if ($campo['tipo'] === 'opcion_unica') {
        return (string) $valor !== '' ? leccion_instrumento_etiqueta_opcion($campo, (string) $valor) : '—';
    }
    return trim((string) $valor) !== '' ? (string) $valor : '—';
}

/**
 * Respuesta de cada variable: texto legible y, si el campo es una lista con
 * contenido, sus elementos por separado (para mostrarla como lista).
 */
function leccion_instrumento_mapa_variables(array $documento, array $valores): array
{
    $mapa = [];
    foreach ($documento['paginas'] as $pagina) {
        foreach ($pagina['campos'] as $campo) {
            if ($campo['variable'] === '') continue;
            $valor = $valores[$campo['key']] ?? null;
            $items = null;
            if ($campo['tipo'] === 'lista_textos') {
                $items = array_values(array_filter(array_map('strval', (array) $valor), static fn($v) => trim($v) !== '')) ?: null;
            }
            $mapa[$campo['variable']] = ['texto' => leccion_instrumento_texto_respuesta($campo, $valor), 'items' => $items];
        }
    }
    // Mi Proceso: el cambio activo inyectado por leccion_instrumento_aplicar_mp().
    if (array_key_exists('_mp', $documento)) {
        $mp = $documento['_mp'] ?: [];
        $txt = static fn($v) => trim((string) $v) !== '' ? (string) $v : '—';
        $acciones = array_values(array_map(static fn($a) => (string) $a['descripcion'],
            array_filter($mp['acciones'] ?? [], static fn($a) => $a['estado'] !== 'descartada')));
        $mapa['mp_area'] = ['texto' => $txt($mp['area'] ?? ''), 'items' => null];
        $mapa['mp_cambio'] = ['texto' => $txt($mp['cambio'] ?? ''), 'items' => null];
        $mapa['mp_para_que'] = ['texto' => $txt($mp['motivacion'] ?? ''), 'items' => null];
        $mapa['mp_acciones'] = ['texto' => $acciones ? implode(', ', $acciones) : '—', 'items' => $acciones ?: null];
        $mapa['mp_avance'] = ['texto' => $mp ? wizard_procesos_etiqueta('avance', $mp['avance'] ?? null) : '—', 'items' => null];
        $mapa['mp_conveniencia'] = ['texto' => $mp ? wizard_procesos_etiqueta('conveniencia', $mp['conveniencia'] ?? null) : '—', 'items' => null];
        $mapa['mp_estado'] = ['texto' => $mp ? wizard_procesos_etiqueta('estado_todos', $mp['estado'] ?? null) : '—', 'items' => null];
        $mapa['mp_satisfaccion_area'] = ['texto' => $mp ? wizard_procesos_etiqueta('satisfaccion', $mp['_satisfaccion_area'] ?? null) : '—', 'items' => null];
        $proxima = $mp['_proxima_accion'] ?? null;
        $mapa['mp_proxima_accion'] = ['texto' => $proxima ? (string) $proxima['descripcion'] : '—', 'items' => null];
        $mapa['mp_fecha_proxima_accion'] = ['texto' => $proxima ? wizard_procesos_fecha_accion($proxima) : '—', 'items' => null];
        $mapa['mp_accion_elegida'] = ['texto' => $txt($mp['_accion_elegida']['descripcion'] ?? ''), 'items' => null];
    }
    return $mapa;
}

/** ¿El instrumento lee Mi Proceso al vuelo (tarjeta del cambio, variables mp_ o «para qué»)? */
function leccion_instrumento_usa_cambio_activo(array $documento): bool
{
    foreach ($documento['paginas'] as $pagina) {
        if (!empty($pagina['cambio_activo'])) return true;
        foreach ($pagina['campos'] as $campo) {
            if (($campo['mi_proceso_destino'] ?? '') !== '') return true;
        }
    }
    return strpos(json_encode($documento['paginas'], JSON_UNESCAPED_UNICODE), '{{mp_') !== false;
}

/**
 * Cambios del estudiante y cuál es el activo en este instrumento: el que eligió
 * aquí, o si no eligió (o ya no existe), el último que editó en Mi Proceso.
 */
function leccion_instrumento_mp_contexto(mysqli $conn, array $instrumento, int $usuarioId, ?array $estado): array
{
    if (!leccion_instrumento_usa_cambio_activo($instrumento['documento'])) return ['usa' => false, 'activo' => null, 'procesos' => []];
    $procesos = wizard_procesos_usuario($conn, $usuarioId);
    $activo = null;
    $elegido = (int) ($estado['proceso_activo_id'] ?? 0);
    foreach ($procesos as $p) {
        if ((int) $p['id'] === $elegido) { $activo = $p; break; }
    }
    $activo = $activo ?? wizard_procesos_ultimo_editado($procesos);
    if ($activo) {
        // Datos derivados para las variables mp_: satisfacción del área, próxima acción con fecha y acción elegida.
        $activo['_satisfaccion_area'] = wizard_procesos_areas_usuario($conn, $usuarioId)[wizard_procesos_area_clave((string) $activo['area'])]['satisfaccion'] ?? null;
        $hoy = date('Y-m-d');
        $proximas = array_values(array_filter(wizard_procesos_acciones_programadas([$activo]),
            static fn($a) => $a['fecha'] >= $hoy && $a['estado'] !== 'realizada'));
        $activo['_proxima_accion'] = $proximas[0] ?? null;
        $activo['_accion_elegida'] = null;
        foreach ($activo['acciones'] as $a) {
            if ((int) $a['id'] === (int) ($estado['accion_elegida_id'] ?? 0)) { $activo['_accion_elegida'] = $a; break; }
        }
    }
    $borrador = $activo && (int) ($estado['borrador_para_que_proceso_id'] ?? 0) === (int) $activo['id']
        ? ($estado['borrador_para_que'] ?? null) : null;
    return ['usa' => true, 'activo' => $activo, 'procesos' => $procesos, 'borrador_para_que' => $borrador];
}

/**
 * Documento y valores tal como los ve el estudiante: el cambio activo queda
 * disponible para las variables mp_ y cada pregunta «para qué» muestra el
 * para qué guardado en ese cambio (así cada cambio conserva su respuesta).
 */
function leccion_instrumento_aplicar_mp(array $documento, array $valores, array $contexto): array
{
    if (!$contexto['usa']) return [$documento, $valores];
    $documento['_mp'] = $contexto['activo'] ?: null;
    if ($contexto['activo']) {
        foreach ($documento['paginas'] as $pagina) {
            foreach ($pagina['campos'] as $campo) {
                if (($campo['mi_proceso_destino'] ?? '') === 'para_que') {
                    $valores[$campo['key']] = (string) ($contexto['borrador_para_que'] ?? $contexto['activo']['motivacion'] ?? '');
                }
            }
        }
    }
    return [$documento, $valores];
}

/** Resumen de un cambio para el cliente (sin datos internos). */
function leccion_instrumento_mp_cliente(array $p): array
{
    return [
        'id' => (int) $p['id'],
        'area' => (string) $p['area'],
        'cambio' => (string) $p['cambio'],
        'origen' => (string) ($p['origen'] ?? '') ?: (!empty($p['fuentes']) ? (string) $p['fuentes'][0]['wizard_titulo'] : 'Mi Proceso'),
    ];
}

/** Lista HTML con los elementos escapados (nunca se interpreta lo que escribió el estudiante). */
function leccion_instrumento_items_html(array $items): string
{
    $html = '<ul>';
    foreach ($items as $item) $html .= '<li>' . nl2br(htmlspecialchars($item, ENT_QUOTES, 'UTF-8'), false) . '</li>';
    return $html . '</ul>';
}

/**
 * Sustituye {{variable}} por la respuesta guardada.
 * $modo: 'texto' (listas separadas por coma; etiquetas y títulos),
 *        'lineas' (listas como renglones «• …»; bloques con salto de línea),
 *        'html' (valores escapados; listas como <ul>).
 * Por compatibilidad, true equivale a 'html'.
 */
function leccion_instrumento_resolver_texto(string $texto, array $documento, array $valores, $modo = 'texto'): string
{
    if ($modo === true) $modo = 'html';
    if ($modo === false) $modo = 'texto';
    if ($texto === '' || strpos($texto, '{{') === false) return $texto;
    $mapa = leccion_instrumento_mapa_variables($documento, $valores);

    if ($modo === 'html') {
        // Una lista sola en su párrafo reemplaza al párrafo (un <ul> no cabe dentro de <p>).
        $texto = preg_replace_callback('#<p(\s[^>]*)?>\s*\{\{([a-z][a-z0-9_]{1,30})\}\}\s*(?:<br\s*/?>)?\s*</p>#i', static function ($m) use ($mapa) {
            $items = $mapa[$m[2]]['items'] ?? null;
            if (!$items) return $m[0];
            $lista = leccion_instrumento_items_html($items);
            return trim($m[1] ?? '') === '' ? $lista : '<div' . $m[1] . '>' . $lista . '</div>';
        }, $texto) ?? $texto;
    }

    return preg_replace_callback('/\{\{([a-z][a-z0-9_]{1,30})\}\}/', static function ($m) use ($mapa, $modo, $texto) {
        $dato = $mapa[$m[1][0]] ?? ['texto' => '—', 'items' => null];
        if ($modo === 'html') {
            // Dentro de HTML, lo que escribió el estudiante nunca se interpreta como marcado.
            return $dato['items'] ? leccion_instrumento_items_html($dato['items']) : nl2br(htmlspecialchars($dato['texto'], ENT_QUOTES, 'UTF-8'), false);
        }
        if ($modo === 'lineas' && $dato['items']) {
            $previo = $m[0][1] > 0 ? substr($texto, $m[0][1] - 1, 1) : "\n";
            return ($previo === "\n" ? '' : "\n") . '• ' . implode("\n• ", $dato['items']);
        }
        return $dato['texto'];
    }, $texto, -1, $conteo, PREG_OFFSET_CAPTURE) ?? $texto;
}

/**
 * Bloques (formato anterior) con variables resueltas en texto plano. Un
 * párrafo que solo contiene una variable de lista se convierte en lista; en
 * los demás textos la lista sale en renglones «• …».
 */
function leccion_instrumento_bloques_resueltos(array $bloques, array $documento, array $valores): array
{
    $mapa = leccion_instrumento_mapa_variables($documento, $valores);
    $salida = [];
    foreach ($bloques as $bloque) {
        if (($bloque['tipo'] ?? '') === 'parrafo' && isset($bloque['texto'])
            && ($items = leccion_instrumento_variable_lista_sola($bloque['texto'], $mapa))) {
            $salida[] = ['tipo' => 'lista', 'numerada' => false, 'items' => $items];
            continue;
        }
        if (isset($bloque['texto'])) $bloque['texto'] = leccion_instrumento_resolver_texto($bloque['texto'], $documento, $valores, 'lineas');
        foreach (['titulo', 'etiqueta'] as $prop) {
            if (isset($bloque[$prop])) $bloque[$prop] = leccion_instrumento_resolver_texto($bloque[$prop], $documento, $valores);
        }
        if (isset($bloque['items'])) {
            $items = [];
            foreach ($bloque['items'] as $item) {
                $lista = leccion_instrumento_variable_lista_sola($item, $mapa);
                if ($lista) { array_push($items, ...$lista); continue; }
                $items[] = leccion_instrumento_resolver_texto($item, $documento, $valores);
            }
            $bloque['items'] = $items;
        }
        $salida[] = $bloque;
    }
    return $salida;
}

/** Variable de lista que ocupa sola un texto («{{acciones}}»), o null. */
function leccion_instrumento_variable_lista_sola(string $texto, array $mapa): ?array
{
    if (!preg_match('/^\s*\{\{([a-z][a-z0-9_]{1,30})\}\}\s*$/', $texto, $m)) return null;
    return $mapa[$m[1]]['items'] ?? null;
}

/**
 * Normaliza y valida las respuestas enviadas para UNA página. Devuelve
 * [valoresLimpios, errores]. Los campos ocultos por condición se ignoran.
 * $exigirRequeridos = false para autoguardado (no bloquea por campos vacíos).
 */
function leccion_instrumento_validar_pagina(array $pagina, array $entrada, array $valoresActuales, bool $exigirRequeridos): array
{
    $todos = array_merge($valoresActuales, []);
    $limpios = [];
    $errores = [];
    foreach ($pagina['campos'] as $campo) {
        $clave = $campo['key'];
        $etiqueta = $campo['etiqueta'];
        if (!leccion_instrumento_cumple($campo['condicion'], $todos)) {
            $limpios[$clave] = null; // oculto: se borra
            continue;
        }
        if (!array_key_exists($clave, $entrada)) {
            $valor = $valoresActuales[$clave] ?? null;
        } else {
            $valor = $entrada[$clave];
        }

        if ($campo['tipo'] === 'lista_textos') {
            $items = [];
            if ($valor !== null && !is_array($valor)) {
                $errores[$clave] = "Respuesta con formato no válido.";
                continue;
            }
            foreach ((array) $valor as $item) {
                $texto = leccion_instrumento_texto($item, 300);
                if ($texto !== '') $items[] = $texto;
            }
            if (count($items) > $campo['max']) {
                $errores[$clave] = "Hay más respuestas de las permitidas.";
                continue;
            }
            $minimo = max($campo['min'], $campo['requerido'] ? 1 : 0);
            if ($exigirRequeridos && count($items) < $minimo) {
                $errores[$clave] = $minimo === 1 ? "Escribe al menos una respuesta." : "Escribe al menos $minimo respuestas.";
                continue;
            }
            $limpios[$clave] = $items;
        } elseif ($campo['tipo'] === 'opcion_unica') {
            $texto = $valor === null ? '' : (string) $valor;
            if ($texto !== '' && !in_array($texto, array_column($campo['opciones'], 'value'), true)) {
                $errores[$clave] = "La opción elegida no es válida.";
                continue;
            }
            if ($exigirRequeridos && $campo['requerido'] && $texto === '') {
                $errores[$clave] = "Esta pregunta es obligatoria.";
                continue;
            }
            $limpios[$clave] = $texto;
        } else {
            $maximo = $campo['tipo'] === 'texto_largo' ? 3000 : 300;
            $texto = $campo['tipo'] === 'texto_largo'
                ? leccion_instrumento_texto($valor, $maximo, true)
                : leccion_instrumento_texto($valor, $maximo);
            if ($exigirRequeridos && $campo['requerido'] && $texto === '') {
                $errores[$clave] = "Esta pregunta es obligatoria.";
                continue;
            }
            $limpios[$clave] = $texto;
        }
        // Actualiza el mapa de valores para evaluar condiciones de campos siguientes.
        $todos[$clave] = $limpios[$clave];
    }
    return [$limpios, $errores];
}

/* ---------------------------------------------------------------------------
 * Acceso a la base de datos
 * ------------------------------------------------------------------------- */

function leccion_instrumento_obtener_por_leccion(mysqli $conn, int $leccionId): ?array
{
    leccion_instrumento_asegurar_esquema($conn);
    $stmt = $conn->prepare('SELECT id, leccion_id, activo, documento_json, version, objetivo_pedagogico, criterio_observable, metodo_validacion FROM leccion_instrumentos WHERE leccion_id = ?');
    $stmt->bind_param('i', $leccionId);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$fila) return null;
    $documento = json_decode((string) $fila['documento_json'], true);
    if (!is_array($documento)) return null;
    return ['id' => (int) $fila['id'], 'activo' => (int) $fila['activo'] === 1, 'documento' => $documento,
        'version' => (int) $fila['version'], 'objetivo' => $fila['objetivo_pedagogico'], 'criterio' => $fila['criterio_observable'], 'metodo' => $fila['metodo_validacion']];
}

/**
 * Guarda (crea o reemplaza) el instrumento de una lección. $json vacío lo
 * desactiva sin borrar respuestas. Con $activo = false guarda el documento
 * pero lo deja desactivado (no se pierde lo construido).
 */
function leccion_instrumento_guardar_admin(mysqli $conn, int $leccionId, string $json, bool $activo = true): void
{
    leccion_instrumento_asegurar_esquema($conn);
    $json = trim($json);
    if ($json === '') {
        $stmt = $conn->prepare('UPDATE leccion_instrumentos SET activo = 0 WHERE leccion_id = ?');
        $stmt->bind_param('i', $leccionId);
        $stmt->execute();
        $stmt->close();
        return;
    }
    $documento = leccion_instrumento_normalizar($json);
    $documentoJson = json_encode($documento, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $activoInt = $activo ? 1 : 0;
    // Un cambio en la definición crea una versión nueva; la anterior queda
    // en leccion_instrumento_versiones (no se reescribe la fuente histórica).
    $stmt = $conn->prepare('SELECT id, version, documento_json FROM leccion_instrumentos WHERE leccion_id=?');
    $stmt->bind_param('i', $leccionId);
    $stmt->execute();
    $previo = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $cambio = $previo && $previo['documento_json'] !== $documentoJson;
    $stmt = $conn->prepare('INSERT INTO leccion_instrumentos (leccion_id, activo, documento_json) VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE activo = VALUES(activo), documento_json = VALUES(documento_json)' . ($cambio ? ', version = version + 1' : ''));
    $stmt->bind_param('iis', $leccionId, $activoInt, $documentoJson);
    $stmt->execute();
    $stmt->close();
    leccion_instrumento_registrar_version($conn, $leccionId);
}

/** Instantánea inmutable de la versión vigente (si aún no existe). */
function leccion_instrumento_registrar_version(mysqli $conn, int $leccionId): void
{
    $stmt = $conn->prepare('INSERT IGNORE INTO leccion_instrumento_versiones (instrumento_id, version, documento_json, objetivo_pedagogico, criterio_observable)
        SELECT id, version, documento_json, objetivo_pedagogico, criterio_observable FROM leccion_instrumentos WHERE leccion_id=?');
    $stmt->bind_param('i', $leccionId);
    $stmt->execute();
    $stmt->close();
}

/** Objetivo, criterio y método del instrumento (editor contextual de la lección). Cambiarlos crea versión. */
function leccion_instrumento_guardar_clasificacion(mysqli $conn, int $leccionId, ?string $objetivo, ?string $criterio, string $metodo): void
{
    $metodo = in_array($metodo, ['pendiente', 'automatica', 'autoevaluacion', 'revision'], true) ? $metodo : 'pendiente';
    $stmt = $conn->prepare('SELECT objetivo_pedagogico, criterio_observable, metodo_validacion FROM leccion_instrumentos WHERE leccion_id=?');
    $stmt->bind_param('i', $leccionId);
    $stmt->execute();
    $actual = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$actual) return;
    if ((string) $actual['objetivo_pedagogico'] === (string) $objetivo && (string) $actual['criterio_observable'] === (string) $criterio && $actual['metodo_validacion'] === $metodo) return;
    $nuevaVersion = (string) $actual['objetivo_pedagogico'] !== (string) $objetivo || (string) $actual['criterio_observable'] !== (string) $criterio;
    $stmt = $conn->prepare('UPDATE leccion_instrumentos SET objetivo_pedagogico=?, criterio_observable=?, metodo_validacion=?' . ($nuevaVersion ? ', version=version+1' : '') . ' WHERE leccion_id=?');
    $stmt->bind_param('sssi', $objetivo, $criterio, $metodo, $leccionId);
    $stmt->execute();
    $stmt->close();
    leccion_instrumento_registrar_version($conn, $leccionId);
}

function leccion_instrumento_valores_usuario(mysqli $conn, int $instrumentoId, int $usuarioId): array
{
    $stmt = $conn->prepare('SELECT campo_key, valor_json FROM leccion_instrumento_respuestas WHERE instrumento_id = ? AND usuario_id = ?');
    $stmt->bind_param('ii', $instrumentoId, $usuarioId);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    $valores = [];
    foreach ($filas as $fila) {
        $valores[$fila['campo_key']] = json_decode((string) $fila['valor_json'], true);
    }
    return $valores;
}

function leccion_instrumento_estado_usuario(mysqli $conn, int $instrumentoId, int $usuarioId): ?array
{
    $stmt = $conn->prepare('SELECT pagina_key, completado_at, mi_proceso_at, mi_proceso_proceso_id, proceso_activo_id, accion_elegida_id,
        borrador_para_que,borrador_para_que_proceso_id FROM leccion_instrumento_estado WHERE instrumento_id=? AND usuario_id=?');
    $stmt->bind_param('ii', $instrumentoId, $usuarioId);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $fila ?: null;
}

function leccion_instrumento_guardar_estado(mysqli $conn, int $instrumentoId, int $usuarioId, string $paginaKey, bool $completado): void
{
    $stmt = $conn->prepare('INSERT INTO leccion_instrumento_estado (instrumento_id, usuario_id, pagina_key, completado_at)
        VALUES (?, ?, ?, ' . ($completado ? 'NOW()' : 'NULL') . ')
        ON DUPLICATE KEY UPDATE pagina_key = VALUES(pagina_key), completado_at = ' . ($completado ? 'COALESCE(completado_at, NOW())' : 'NULL'));
    $stmt->bind_param('iis', $instrumentoId, $usuarioId, $paginaKey);
    $stmt->execute();
    $stmt->close();
    if ($completado) {
        // Todo resultado completado se registra en «Experiencias y aprendizajes»,
        // aunque quede pendiente de evaluación (3a Actualización).
        try {
            require_once __DIR__ . '/evidencias.php';
            evidencias_registrar_instrumento($conn, $instrumentoId, $usuarioId);
        } catch (Throwable $e) {
            error_log('Instrumento ' . $instrumentoId . ': no se registró la evidencia — ' . $e->getMessage());
        }
    }
}

/** Puede el usuario ver/usar el instrumento de esta lección (mismas reglas que la lección). */
function leccion_instrumento_usuario_puede(mysqli $conn, int $leccionId, ?array $usuario, bool $permitirVistaAdmin = true): bool
{
    if (!$usuario) return false;
    if ($permitirVistaAdmin && ($usuario['rol'] ?? '') === 'admin') return true;
    $stmt = $conn->prepare('SELECT curso_id, evento_id, vista_previa, estado_publicacion FROM lecciones WHERE id = ?');
    $stmt->bind_param('i', $leccionId);
    $stmt->execute();
    $leccion = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$leccion || $leccion['estado_publicacion'] !== 'publicado') return false;
    if ((int) $leccion['vista_previa'] === 1) return true;
    if ($leccion['curso_id'] !== null) {
        return usuario_tiene_acceso_curso((int) $usuario['id'], (int) $leccion['curso_id']);
    }
    return usuario_esta_inscrito_evento((int) $usuario['id'], (int) $leccion['evento_id']);
}

function leccion_instrumento_url(int $leccionId, int $procesoId = 0): string
{
    $parametros = ['action' => 'leccion', 'id' => $leccionId, 'instrumento' => 1];
    if ($procesoId > 0) $parametros['cambio'] = $procesoId;
    return BASE_URL . '/index.php?' . http_build_query($parametros) . '#pfInstrumento';
}

/** Primera pregunta de para qué disponible en el documento y, si hay valores, en su rama. */
function leccion_instrumento_paso_para_que(array $documento, ?array $valores = null): ?array
{
    foreach ($documento['paginas'] as $indice => $pagina) {
        if ($valores !== null && !leccion_instrumento_cumple($pagina['condicion'], $valores)) continue;
        foreach ($pagina['campos'] as $campo) {
            if (($campo['mi_proceso_destino'] ?? '') !== 'para_que') continue;
            if ($valores !== null && !leccion_instrumento_cumple($campo['condicion'], $valores)) continue;
            return ['indice' => $indice, 'campo' => $campo['key']];
        }
    }
    return null;
}

function leccion_instrumento_enlaces_para_que(mysqli $conn, array $usuario, int $procesoId): array
{
    leccion_instrumento_asegurar_esquema($conn);
    $stmt = $conn->prepare("SELECT i.leccion_id, i.documento_json, l.titulo
        FROM leccion_instrumentos i JOIN lecciones l ON l.id=i.leccion_id
        LEFT JOIN leccion_instrumento_estado e ON e.instrumento_id=i.id AND e.usuario_id=?
        WHERE i.activo=1 AND l.estado_publicacion='publicado' AND l.tipo_contenido<>'quiz'
        ORDER BY IF(e.proceso_activo_id=? OR e.mi_proceso_proceso_id=?, 0, 1), l.titulo, l.id");
    $stmt->bind_param('iii', $usuario['id'], $procesoId, $procesoId);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    $enlaces = [];
    foreach ($filas as $fila) {
        $documento = json_decode($fila['documento_json'], true);
        $leccionId = (int) $fila['leccion_id'];
        if (!is_array($documento) || !leccion_instrumento_paso_para_que($documento)) continue;
        if (!leccion_instrumento_usuario_puede($conn, $leccionId, $usuario, false)) continue;
        $enlaces[] = ['titulo' => $documento['titulo'] ?: $fila['titulo'], 'url' => leccion_instrumento_url($leccionId, $procesoId)];
    }
    return $enlaces;
}

/** En la revisión se fija el cambio solicitado sin cambiar la selección ni el avance guardados. */
function leccion_instrumento_revision_para_que(mysqli $conn, array $instrumento, int $usuarioId, int $procesoId): ?array
{
    $mp = leccion_instrumento_mp_contexto($conn, $instrumento, $usuarioId, ['proceso_activo_id' => $procesoId]);
    if ((int) ($mp['activo']['id'] ?? 0) !== $procesoId) return null;
    $valores = leccion_instrumento_valores_usuario($conn, $instrumento['id'], $usuarioId);
    [$documento, $valores] = leccion_instrumento_aplicar_mp($instrumento['documento'], $valores, $mp);
    $paso = leccion_instrumento_paso_para_que($documento, $valores);
    return $paso ? $paso + ['documento' => $documento, 'valores' => $valores, 'proceso' => $mp['activo']] : null;
}

/* ---------------------------------------------------------------------------
 * Vista del estudiante
 * ------------------------------------------------------------------------- */

/**
 * Estado completo para el cliente: página actual (con textos ya resueltos),
 * valores guardados, progreso y resumen para Mi proceso.
 */
function leccion_instrumento_estado_para_cliente(mysqli $conn, array $instrumento, int $usuarioId, ?array $revision = null): array
{
    $estado = $revision ? null : leccion_instrumento_estado_usuario($conn, $instrumento['id'], $usuarioId);
    $mp = $revision ? null : leccion_instrumento_mp_contexto($conn, $instrumento, $usuarioId, $estado);
    if ($revision) {
        $documento = $revision['documento'];
        $valores = $revision['valores'];
    } else {
        $valores = leccion_instrumento_valores_usuario($conn, $instrumento['id'], $usuarioId);
        [$documento, $valores] = leccion_instrumento_aplicar_mp($instrumento['documento'], $valores, $mp);
    }
    $visibles = leccion_instrumento_paginas_visibles($documento, $valores);
    if (!$visibles) {
        return ['success' => false, 'message' => 'Este instrumento no tiene páginas disponibles.'];
    }

    $completado = !$revision && $estado && $estado['completado_at'] !== null;
    $indiceActual = $visibles[0];
    if ($estado) {
        foreach ($documento['paginas'] as $indice => $pagina) {
            if ($pagina['key'] === $estado['pagina_key']) {
                // La página guardada puede haber quedado oculta; se toma la visible más cercana.
                foreach ($visibles as $visible) {
                    if ($visible >= $indice) { $indiceActual = $visible; break 2; }
                }
                break;
            }
        }
    }
    if ($revision) {
        $indiceActual = $revision['indice'];
        $visibles = [$indiceActual];
    }
    $posicion = array_search($indiceActual, $visibles, true);

    $respuesta = [
        'success' => true,
        'titulo' => $documento['titulo'],
        'estilo' => $documento['estilo'] ?? 'simple',
        'encabezado' => $documento['encabezado'] ?? '',
        'pie' => $documento['pie'] ?? '',
        'sincronia' => $revision ? null : leccion_instrumento_sincronia_cliente($documento),
        'completado' => $completado,
        'paso' => ['actual' => $posicion + 1, 'total' => count($visibles)],
        'pagina' => null,
        'valores' => [],
        'mi_proceso' => null,
        'cambio_activo' => !$revision && $mp['usa'] ? [
            'activo' => $mp['activo'] ? leccion_instrumento_mp_cliente($mp['activo']) : null,
            'acciones' => $mp['activo'] ? array_values(array_map(static fn($a) => [
                'id' => (int) $a['id'], 'descripcion' => (string) $a['descripcion'], 'fecha' => wizard_procesos_fecha_accion($a),
            ], array_filter($mp['activo']['acciones'], static fn($a) => $a['estado'] !== 'descartada'))) : [],
            'accion_elegida' => $mp['activo'] && $mp['activo']['_accion_elegida'] ? (int) $mp['activo']['_accion_elegida']['id'] : null,
            'opciones' => array_map('leccion_instrumento_mp_cliente', $mp['procesos']),
            'areas' => wizard_procesos_opciones('areas'),
        ] : null,
    ];

    if ($completado) {
        $respuesta['resumen'] = leccion_instrumento_resumen($documento, $valores);
        $respuesta['mi_proceso'] = leccion_instrumento_info_mi_proceso($documento, $estado);
        return $respuesta;
    }

    $pagina = $documento['paginas'][$indiceActual];
    $campos = [];
    foreach ($pagina['campos'] as $campo) {
        if ($revision && $campo['key'] !== $revision['campo']) continue;
        $campos[] = [
            'key' => $campo['key'],
            'tipo' => $campo['tipo'],
            'etiqueta' => leccion_instrumento_resolver_texto($campo['etiqueta'], $documento, $valores),
            'ayuda' => leccion_instrumento_resolver_texto($campo['ayuda'], $documento, $valores),
            'requerido' => $campo['requerido'],
            'ocultar_etiqueta' => !$revision && !empty($campo['ocultar_etiqueta']),
            'opciones' => $campo['opciones'],
            'min' => $campo['min'],
            'max' => $campo['max'],
            'inicio' => (int) ($campo['inicio'] ?? 1),
            'condicion' => $revision ? null : $campo['condicion'],
            'mi_proceso_destino' => $campo['mi_proceso_destino'] ?? '',
        ];
        $respuesta['valores'][$campo['key']] = $valores[$campo['key']] ?? ($campo['tipo'] === 'lista_textos' ? [] : '');
    }
    // Bloques con variables ya resueltas (texto plano; el cliente los pinta con textContent).
    $resolver = static fn(string $t) => leccion_instrumento_resolver_texto($t, $documento, $valores);
    $bloques = leccion_instrumento_bloques_resueltos($pagina['bloques'] ?? [], $documento, $valores);
    // Contenido enriquecido: ya limpio al guardarse; las variables se insertan escapadas.
    $htmlAntes = null;
    $htmlDespues = null;
    if (($pagina['html'] ?? '') !== '') {
        [$htmlAntes, $htmlDespues] = leccion_instrumento_html_partes(
            leccion_instrumento_resolver_texto($pagina['html'], $documento, $valores, true)
        );
    }
    $respuesta['pagina'] = [
        'key' => $pagina['key'],
        'cambio_activo' => $pagina['cambio_activo'] ?? null,
        'numero' => $indiceActual + 1,
        'variante' => $pagina['variante'] ?? 'normal',
        'titulo' => $resolver($pagina['titulo']),
        'texto' => $resolver($pagina['texto']),
        'bloques' => $bloques,
        'html_antes' => $htmlAntes,
        'html_despues' => $htmlDespues,
        'imagen' => $pagina['imagen'],
        'overlay' => $pagina['overlay'],
        'campos' => $campos,
        'primera' => $posicion === 0,
        'ultima' => $posicion === count($visibles) - 1,
    ];
    return $respuesta;
}

/**
 * Fuente y línea de tiempo del modo presentación: todas las páginas en orden
 * (solo clave y segundo; null = comparte el tramo de la página anterior).
 */
function leccion_instrumento_sincronia_cliente(array $documento): ?array
{
    $sincronia = $documento['sincronia'] ?? null;
    if (!$sincronia) return null;
    if ($sincronia['fuente'] === 'narrador') {
        // «Tiempo» del narrador = posición en la lista de pasos; cada página
        // empieza en el paso de su etiqueta. El texto se pide aparte (acción narracion).
        try {
            $guion = leccion_instrumento_guion_parsear((string) $sincronia['guion'], $documento['paginas']);
        } catch (RuntimeException $e) {
            return null;
        }
        $linea = [];
        foreach ($documento['paginas'] as $pagina) {
            $linea[] = ['key' => $pagina['key'], 'inicio' => $guion['linea'][$pagina['key']] ?? null];
        }
        $pasos = array_map(static fn($p) => $p['t'] === 'voz' ? ['t' => 'voz', 'n' => $p['n']] : $p, $guion['items']);
        return ['fuente' => 'narrador', 'id' => '', 'linea' => $linea, 'items' => $pasos];
    }
    $linea = [];
    foreach ($documento['paginas'] as $pagina) {
        $inicio = $pagina['inicio_seg'] ?? null;
        $linea[] = ['key' => $pagina['key'], 'inicio' => $inicio === null ? null : (int) $inicio];
    }
    return ['fuente' => $sincronia['fuente'], 'id' => $sincronia['id'], 'linea' => $linea];
}

/**
 * Interpreta el guion del narrador. Etiquetas: [página N] (cambia a la
 * página N; van en orden creciente) y [pausa N] (N segundos de silencio,
 * 1–600). El texto entre etiquetas es lo que se narra. Devuelve
 * items (pasos: pagina|voz|pausa), linea (clave de página → paso) y voces
 * (textos a narrar). Lanza RuntimeException con mensaje para el admin.
 */
function leccion_instrumento_guion_parsear(string $guion, array $paginas): array
{
    $patron = '/(\[\s*(?:p[aá]gina|pausa)\s*:?\s*\d+\s*\])/iu';
    $trozos = preg_split($patron, $guion, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
    $items = [];
    $linea = [];
    $voces = [];
    $ultimaPagina = 0;
    $total = count($paginas);
    foreach ($trozos as $trozo) {
        if (preg_match('/^\[\s*(p[aá]gina|pausa)\s*:?\s*(\d+)\s*\]$/iu', $trozo, $m)) {
            $n = (int) $m[2];
            if (!$ultimaPagina && mb_strtolower($m[1]) === 'pausa') {
                throw new RuntimeException('El guion del narrador debe empezar con una etiqueta [página N].');
            }
            if (mb_strtolower($m[1]) === 'pausa') {
                if ($n < 1 || $n > 600) throw new RuntimeException("Las pausas del guion van de 1 a 600 segundos ([pausa $n]).");
                $items[] = ['t' => 'pausa', 's' => $n];
                continue;
            }
            if ($n < 1 || $n > $total) throw new RuntimeException("El guion usa [página $n], pero el instrumento tiene $total páginas.");
            if ($n <= $ultimaPagina) throw new RuntimeException("En el guion, [página $n] debe ir después de [página $ultimaPagina]: las páginas van en orden.");
            $ultimaPagina = $n;
            $linea[$paginas[$n - 1]['key']] = count($items);
            $items[] = ['t' => 'pagina', 'key' => $paginas[$n - 1]['key']];
            continue;
        }
        $texto = trim(preg_replace('/\s+/u', ' ', $trozo) ?? '');
        if ($texto === '') continue;
        if (!$ultimaPagina) throw new RuntimeException('El guion del narrador debe empezar con una etiqueta [página N].');
        if (mb_strlen($texto) > 4000) {
            throw new RuntimeException("Un texto del guion en la página $ultimaPagina es demasiado largo (máximo 4000 caracteres entre etiquetas).");
        }
        $items[] = ['t' => 'voz', 'n' => count($voces)];
        $voces[] = $texto;
    }
    if (!$voces) throw new RuntimeException('El guion del narrador no tiene texto para narrar.');
    if (count($voces) > 120) throw new RuntimeException('El guion tiene demasiados tramos de voz (máximo 120).');
    return ['items' => $items, 'linea' => $linea, 'voces' => $voces];
}

/**
 * Página a la que puede llegar el estudiante si el audio/video salta de la
 * página $indiceActual a $indiceDestino. Hacia atrás siempre se puede. Hacia
 * adelante, la primera página visible intermedia con obligatorias sin
 * responder detiene el salto. Devuelve [índice, detenido].
 */
function leccion_instrumento_destino_por_tiempo(array $documento, array $valores, int $indiceActual, int $indiceDestino): array
{
    $visibles = leccion_instrumento_paginas_visibles($documento, $valores);
    // Si el destino quedó oculto por una condición, se usa la visible anterior más cercana.
    $destino = null;
    foreach ($visibles as $i) {
        if ($i <= $indiceDestino) $destino = $i;
    }
    if ($destino === null) $destino = $visibles[0];
    if ($destino <= $indiceActual) return [$destino, false];
    foreach ($visibles as $i) {
        if ($i <= $indiceActual || $i >= $destino) continue;
        [, $errores] = leccion_instrumento_validar_pagina($documento['paginas'][$i], [], $valores, true);
        if ($errores) return [$i, true];
    }
    return [$destino, false];
}

function leccion_instrumento_resumen(array $documento, array $valores): array
{
    $mi = $documento['mi_proceso'] ?? null;
    if (!$mi) return [];
    $porVariable = [];
    foreach ($documento['paginas'] as $pagina) {
        foreach ($pagina['campos'] as $campo) {
            if ($campo['variable'] !== '') $porVariable[$campo['variable']] = $campo;
        }
    }
    // Texto legible (etiqueta de la opción, no su clave interna) de la variable pedida; '' si no hay respuesta.
    $leer = static function (?string $variable) use ($porVariable, $valores): string {
        if (!$variable || !isset($porVariable[$variable])) return '';
        $campo = $porVariable[$variable];
        $valor = $valores[$campo['key']] ?? null;
        if (leccion_instrumento_valor_vacio($valor)) return '';
        return trim(leccion_instrumento_texto_respuesta($campo, $valor));
    };
    $acciones = [];
    $variablesAcciones = is_array($mi['acciones'] ?? null) ? $mi['acciones'] : array_filter([(string) ($mi['acciones'] ?? '')]);
    foreach ($variablesAcciones as $variable) {
        if (!isset($porVariable[$variable])) continue;
        foreach ((array) ($valores[$porVariable[$variable]['key']] ?? []) as $accion) {
            if (trim((string) $accion) !== '') $acciones[] = (string) $accion;
        }
    }
    // Si el estudiante escribió un área propia (p. ej. eligió «Otra»), esa manda.
    $area = $leer($mi['area_detalle'] ?? null) ?: $leer($mi['area'] ?? null);
    return [
        'area' => $area,
        'cambio' => $leer($mi['cambio'] ?? null),
        'acciones' => $acciones,
    ];
}

function leccion_instrumento_info_mi_proceso(array $documento, ?array $estado): ?array
{
    if (empty($documento['mi_proceso'])) return null;
    return [
        'configurado' => true,
        'ya_agregado' => !empty($estado['mi_proceso_at']),
        'proceso_id' => !empty($estado['mi_proceso_proceso_id']) ? (int) $estado['mi_proceso_proceso_id'] : null,
    ];
}

/**
 * «Llenar uno nuevo»: borra las respuestas del instrumento y vuelve a la
 * primera página. Lo que ya se agregó a Mi proceso se queda allá.
 */
function leccion_instrumento_reiniciar(mysqli $conn, array $instrumento, int $usuarioId): void
{
    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare('DELETE FROM leccion_instrumento_respuestas WHERE instrumento_id = ? AND usuario_id = ?');
        $stmt->bind_param('ii', $instrumento['id'], $usuarioId);
        $stmt->execute();
        $stmt->close();
        $visibles = leccion_instrumento_paginas_visibles($instrumento['documento'], []);
        $primera = $instrumento['documento']['paginas'][$visibles[0] ?? 0]['key'];
        $stmt = $conn->prepare('INSERT INTO leccion_instrumento_estado (instrumento_id, usuario_id, pagina_key, completado_at)
            VALUES (?, ?, ?, NULL)
            ON DUPLICATE KEY UPDATE pagina_key = VALUES(pagina_key), completado_at = NULL, mi_proceso_at = NULL, mi_proceso_proceso_id = NULL, proceso_activo_id = NULL, accion_elegida_id = NULL, borrador_para_que = NULL, borrador_para_que_proceso_id = NULL');
        $stmt->bind_param('iis', $instrumento['id'], $usuarioId, $primera);
        $stmt->execute();
        $stmt->close();
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}

/** Guarda qué cambio de Mi Proceso usa el estudiante en este instrumento. */
function leccion_instrumento_elegir_cambio(mysqli $conn, array $instrumento, int $usuarioId, int $procesoId, string $paginaKey): void
{
    $propio = false;
    foreach (wizard_procesos_usuario($conn, $usuarioId) as $p) {
        if ((int) $p['id'] === $procesoId) { $propio = true; break; }
    }
    if (!$propio) throw new RuntimeException('Ese cambio no está en tu Mi Proceso.');
    $stmt = $conn->prepare('INSERT INTO leccion_instrumento_estado (instrumento_id, usuario_id, pagina_key, proceso_activo_id)
        VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE accion_elegida_id = IF(proceso_activo_id <=> VALUES(proceso_activo_id), accion_elegida_id, NULL), proceso_activo_id = VALUES(proceso_activo_id)');
    $stmt->bind_param('iisi', $instrumento['id'], $usuarioId, $paginaKey, $procesoId);
    $stmt->execute();
    $stmt->close();
}

/** Guarda la acción del cambio activo que el estudiante eligió (0 = ninguna). */
function leccion_instrumento_elegir_accion(mysqli $conn, array $instrumento, int $usuarioId, int $accionId, string $paginaKey): void
{
    $mp = leccion_instrumento_mp_contexto($conn, $instrumento, $usuarioId, leccion_instrumento_estado_usuario($conn, $instrumento['id'], $usuarioId));
    if ($accionId && (!$mp['activo'] || !in_array($accionId, array_map(static fn($a) => (int) $a['id'], $mp['activo']['acciones']), true))) {
        throw new RuntimeException('Esa acción no pertenece a tu cambio activo.');
    }
    $valor = $accionId ?: null;
    $stmt = $conn->prepare('INSERT INTO leccion_instrumento_estado (instrumento_id, usuario_id, pagina_key, accion_elegida_id)
        VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE accion_elegida_id = VALUES(accion_elegida_id)');
    $stmt->bind_param('iisi', $instrumento['id'], $usuarioId, $paginaKey, $valor);
    $stmt->execute();
    $stmt->close();
}

/** Registra un cambio nuevo desde el instrumento y lo deja como activo. */
function leccion_instrumento_crear_cambio(mysqli $conn, array $instrumento, int $usuarioId, string $area, string $cambio, string $paginaKey): int
{
    wizard_procesos_asegurar_esquema($conn);
    $area = mb_substr(trim($area), 0, 180);
    $cambio = mb_substr(trim($cambio), 0, 500);
    if ($area === '' || $cambio === '') throw new RuntimeException('Escribe el área y el cambio.');
    $origen = mb_substr('Instrumento · ' . $instrumento['documento']['titulo'], 0, 180);
    $ins = $conn->prepare("INSERT INTO usuario_wizard_procesos (usuario_id, area, cambio, estado, confirmado_at, origen) VALUES (?, ?, ?, 'activo', NOW(), ?)");
    $ins->bind_param('isss', $usuarioId, $area, $cambio, $origen);
    $ins->execute();
    $procesoId = (int) $ins->insert_id;
    $ins->close();
    wizard_procesos_registrar($conn, $procesoId, $usuarioId, 'Se registró el cambio desde el instrumento «' . $instrumento['documento']['titulo'] . '».');
    leccion_instrumento_elegir_cambio($conn, $instrumento, $usuarioId, $procesoId, $paginaKey);
    return $procesoId;
}

/* ---------------------------------------------------------------------------
 * Mi proceso: se escribe solo tras confirmación explícita del estudiante
 * ------------------------------------------------------------------------- */

function leccion_instrumento_agregar_a_mi_proceso(mysqli $conn, array $instrumento, int $usuarioId): array
{
    wizard_procesos_asegurar_esquema($conn);
    $documento = $instrumento['documento'];
    $valores = leccion_instrumento_valores_usuario($conn, $instrumento['id'], $usuarioId);
    $resumen = leccion_instrumento_resumen($documento, $valores);
    if ($resumen['area'] === '' || $resumen['cambio'] === '') {
        throw new RuntimeException('Faltan el área o el cambio para agregarlo a Mi proceso.');
    }
    $area = mb_substr($resumen['area'], 0, 180);
    $cambio = mb_substr($resumen['cambio'], 0, 500);

    $conn->begin_transaction();
    try {
        $procesoId = 0;
        $normalArea = wizard_procesos_normalizar($area);
        $normalCambio = wizard_procesos_normalizar($cambio);
        foreach (wizard_procesos_usuario($conn, $usuarioId, false) as $existente) {
            if (wizard_procesos_normalizar((string) $existente['area']) === $normalArea
                && wizard_procesos_normalizar((string) $existente['cambio']) === $normalCambio) {
                $procesoId = (int) $existente['id'];
                $acciones = $existente['acciones'];
                break;
            }
        }
        if (!$procesoId) {
            $motivacion = '';
            $origen = mb_substr('Instrumento · ' . $documento['titulo'], 0, 180);
            $ins = $conn->prepare("INSERT INTO usuario_wizard_procesos (usuario_id, area, cambio, motivacion, estado, origen) VALUES (?, ?, ?, ?, 'activo', ?)");
            $ins->bind_param('issss', $usuarioId, $area, $cambio, $motivacion, $origen);
            $ins->execute();
            $procesoId = (int) $ins->insert_id;
            $ins->close();
            wizard_procesos_registrar($conn, $procesoId, $usuarioId, 'Se registró el cambio desde el instrumento «' . $documento['titulo'] . '».');
            $acciones = [];
        }
        $existentesNormalizadas = array_map(static fn($a) => wizard_procesos_normalizar((string) $a['descripcion']), $acciones);
        foreach (array_slice($resumen['acciones'], 0, 12) as $accion) {
            $descripcion = mb_substr(trim($accion), 0, 700);
            if ($descripcion === '' || in_array(wizard_procesos_normalizar($descripcion), $existentesNormalizadas, true)) continue;
            $ins = $conn->prepare("INSERT INTO usuario_wizard_acciones (proceso_id, descripcion, estado) VALUES (?, ?, 'pendiente')");
            $ins->bind_param('is', $procesoId, $descripcion);
            $ins->execute();
            $ins->close();
        }

        $stmt = $conn->prepare('UPDATE leccion_instrumento_estado SET mi_proceso_at = NOW(), mi_proceso_proceso_id = ? WHERE instrumento_id = ? AND usuario_id = ?');
        $stmt->bind_param('iii', $procesoId, $instrumento['id'], $usuarioId);
        $stmt->execute();
        $stmt->close();
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
    return ['proceso_id' => $procesoId];
}
