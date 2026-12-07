<?php
// Kit de promotor (2026-12-02, por ahora solo pruebas): material listo para
// que quien promueve un curso, evento o producto (Promueve y gana,
// backend/comisiones.php) comparta su enlace con comisión — mensajes de
// WhatsApp, imágenes, documentos y piezas generadas con QR.
//
// Contenido = ['_tipo' => curso|evento|producto, 'id', 'titulo', 'slug',
// 'imagen_portada', 'descripcion', 'precio', …] (kit_promotor_fila()).
// Elegible para promotores = publicado, de pago (los gratuitos nunca), vigente
// si es evento, y con comisión (comisiones_porcentaje() > 0: el admin lo
// excluye con «Sin comisión» — se oculta Y no paga). Ver kit_promotor_todos().
//
// Mensajes: si el admin no capturó ninguno, se usan los AUTOMÁTICOS del tipo
// (kit_promotor_mensajes_automaticos()). En cuanto guarda uno, solo los suyos.
// Variables: {titulo} {precio} {enlace} y según el tipo {fechas} {dias}
// {sesiones} {hora} {modalidad} (evento), {lecciones} {nivel} {duracion}
// (curso), {formato} (producto) — ver kit_promotor_variables().
//
// Pantallas: panel/admin/kit_promotor.php (admin, por contenido),
// Admin → Comisiones → «Contenidos para promotores» (elegibilidad),
// panel/content/kit_promotor.php (ficha del promotor) y panel/kit_volante.php.
require_once __DIR__ . '/comisiones.php';

const KIT_PROMOTOR_SUBDIR = 'kit_promotor';
const KIT_PROMOTOR_TIPOS = ['curso' => 'Curso', 'evento' => 'Evento', 'producto' => 'Producto'];

function kit_promotor_asegurar_esquema(mysqli $conn): void
{
    static $hecho = false;
    if ($hecho) return;
    $hecho = true;
    comisiones_asegurar_esquema($conn);
    foreach (['kit_promotor_mensajes' => "nombre VARCHAR(120) NOT NULL, cuerpo TEXT NOT NULL, orden SMALLINT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP",
              'kit_promotor_archivos' => "clase ENUM('imagen','documento') NOT NULL, titulo VARCHAR(160) NOT NULL DEFAULT '',
                ruta VARCHAR(255) NOT NULL, orden SMALLINT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP"] as $tabla => $columnas) {
        $corto = $tabla === 'kit_promotor_mensajes' ? 'mensajes' : 'archivos';
        $conn->query("CREATE TABLE IF NOT EXISTS {$tabla} (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            tipo ENUM('curso','evento','producto') NOT NULL DEFAULT 'evento',
            item_id INT UNSIGNED NULL,
            evento_id INT UNSIGNED NULL,
            {$columnas},
            KEY idx_kit_{$corto}_item (tipo, item_id),
            CONSTRAINT fk_kit_{$corto}_evento FOREIGN KEY (evento_id) REFERENCES eventos(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        // Migración desde la versión solo-eventos (evento_id NOT NULL, sin tipo/item_id).
        $conn->query("ALTER TABLE {$tabla} ADD COLUMN IF NOT EXISTS tipo ENUM('curso','evento','producto') NOT NULL DEFAULT 'evento' AFTER id");
        $conn->query("ALTER TABLE {$tabla} ADD COLUMN IF NOT EXISTS item_id INT UNSIGNED NULL AFTER tipo");
        $conn->query("ALTER TABLE {$tabla} MODIFY evento_id INT UNSIGNED NULL");
        $conn->query("ALTER TABLE {$tabla} ADD KEY IF NOT EXISTS idx_kit_{$corto}_item (tipo, item_id)");
        $conn->query("UPDATE {$tabla} SET tipo = 'evento', item_id = evento_id WHERE item_id IS NULL AND evento_id IS NOT NULL");
    }
    // Documentos PDF armados por el admin (texto con formato + variables + {qr}).
    $conn->query("CREATE TABLE IF NOT EXISTS kit_promotor_docs (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        tipo ENUM('curso','evento','producto') NOT NULL,
        item_id INT UNSIGNED NOT NULL,
        titulo VARCHAR(160) NOT NULL,
        html MEDIUMTEXT NOT NULL,
        opciones TEXT NULL,
        activo TINYINT(1) NOT NULL DEFAULT 1,
        orden SMALLINT NOT NULL DEFAULT 0,
        updated_by INT UNSIGNED NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_kit_docs_item (tipo, item_id, activo, orden)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // Volante editado por el admin (si no hay fila, el volante sale automático de la landing).
    $conn->query("CREATE TABLE IF NOT EXISTS kit_promotor_volantes (
        tipo ENUM('curso','evento','producto') NOT NULL,
        item_id INT UNSIGNED NOT NULL,
        datos MEDIUMTEXT NOT NULL,
        updated_by INT UNSIGNED NULL,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (tipo, item_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/** Fila normalizada de un curso/evento/producto (sin filtrar elegibilidad), o null. */
function kit_promotor_fila(mysqli $conn, string $tipo, int $id): ?array
{
    $sql = [
        'curso' => 'SELECT *, imagen_portada FROM cursos WHERE id = ?',
        'evento' => 'SELECT * FROM eventos WHERE id = ?',
        'producto' => "SELECT *, nombre AS titulo, imagen AS imagen_portada, 0 AS gratuito, NULL AS landing_page_id FROM productos WHERE id = ?",
    ][$tipo] ?? null;
    if (!$sql) return null;
    $s = $conn->prepare($sql);
    $s->bind_param('i', $id);
    $s->execute();
    $fila = $s->get_result()->fetch_assoc();
    $s->close();
    if (!$fila) return null;
    $fila['_tipo'] = $tipo;
    if ($tipo === 'producto') $fila['formato'] = $fila['tipo'];
    return $fila;
}

/**
 * Todos los cursos, eventos y productos con su estado para promotores:
 * 'elegible' | 'excluido' (Sin comisión) | 'gratis' | 'oculto' (no publicado)
 * | 'terminado' (evento pasado) | 'sin_comision' (programa o general apagados).
 */
function kit_promotor_todos(mysqli $conn): array
{
    $filas = $conn->query(
        "SELECT 'curso' _tipo, id, titulo, slug, imagen_portada, activo, (gratuito = 1 OR precio <= 0) es_gratis, 0 terminado, NULL fecha_inicio FROM cursos
         UNION ALL SELECT 'evento', id, titulo, slug, imagen_portada, activo, (gratuito = 1 OR precio <= 0), (recurrencia_activa = 0 AND COALESCE(fecha_fin, fecha_inicio) < NOW()), fecha_inicio FROM eventos
         UNION ALL SELECT 'producto', id, nombre, slug, imagen, activo, (precio <= 0), 0, NULL FROM productos"
    )->fetch_all(MYSQLI_ASSOC);
    foreach ($filas as &$f) {
        $regla = comisiones_regla($conn, $f['_tipo'], (int) $f['id']);
        $f['regla'] = $regla;
        $f['comision_pct'] = null;
        if ($regla && (int) $regla['excluir']) $f['estado'] = 'excluido';
        elseif ((int) $f['es_gratis']) $f['estado'] = 'gratis';
        elseif (!(int) $f['activo']) $f['estado'] = 'oculto';
        elseif ((int) $f['terminado']) $f['estado'] = 'terminado';
        else {
            $f['comision_pct'] = comisiones_porcentaje($conn, $f['_tipo'], (int) $f['id']);
            $f['estado'] = $f['comision_pct'] !== null && $f['comision_pct'] > 0 ? 'elegible' : 'sin_comision';
        }
    }
    unset($f);
    return $filas;
}

/** Contenidos que los promotores ven en el kit (elegibles), con 'comision_pct'. */
function kit_promotor_items(mysqli $conn): array
{
    $salida = [];
    foreach (kit_promotor_todos($conn) as $f) {
        if ($f['estado'] !== 'elegible') continue;
        $item = kit_promotor_fila($conn, $f['_tipo'], (int) $f['id']);
        if (!$item) continue;
        $item['comision_pct'] = $f['comision_pct'];
        $salida[] = $item;
    }
    // Eventos primero (por fecha), luego cursos y productos por nombre.
    usort($salida, function ($a, $b) {
        $orden = ['evento' => 0, 'curso' => 1, 'producto' => 2];
        return [$orden[$a['_tipo']], $a['_tipo'] === 'evento' ? $a['fecha_inicio'] : mb_strtolower($a['titulo'])]
           <=> [$orden[$b['_tipo']], $b['_tipo'] === 'evento' ? $b['fecha_inicio'] : mb_strtolower($b['titulo'])];
    });
    return $salida;
}

/** Un contenido elegible para el kit, o null. */
function kit_promotor_item(mysqli $conn, string $tipo, int $id): ?array
{
    foreach (kit_promotor_items($conn) as $it) if ($it['_tipo'] === $tipo && (int) $it['id'] === $id) return $it;
    return null;
}

/** Ruta pública relativa del contenido (index.php?action=…&slug=…). */
function kit_promotor_ruta(array $it): string
{
    return 'index.php?action=' . $it['_tipo'] . '&slug=' . urlencode((string) $it['slug']);
}

function kit_promotor_mes_corto(int $mes): string
{
    return ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'][$mes - 1];
}

/** «12–20 dic», «28 nov – 3 dic», «12 dic» (solo eventos). */
function kit_promotor_fechas(array $ev): string
{
    if (empty($ev['fecha_inicio'])) return '';
    $ini = strtotime((string) $ev['fecha_inicio']);
    $fin = !empty($ev['fecha_fin']) ? strtotime((string) $ev['fecha_fin']) : $ini;
    $dIni = (int) date('j', $ini); $mIni = (int) date('n', $ini);
    $dFin = (int) date('j', $fin); $mFin = (int) date('n', $fin);
    if (date('Y-m-d', $ini) === date('Y-m-d', $fin) || $fin < $ini) {
        return $dIni . ' ' . kit_promotor_mes_corto($mIni);
    }
    if ($mIni === $mFin) {
        return $dIni . '–' . $dFin . ' ' . kit_promotor_mes_corto($mFin);
    }
    return $dIni . ' ' . kit_promotor_mes_corto($mIni) . ' – ' . $dFin . ' ' . kit_promotor_mes_corto($mFin);
}

/** «6 a.m.», «7:30 p.m.» (hora tal cual se guardó: centro de México). */
function kit_promotor_hora(array $ev): string
{
    if (empty($ev['fecha_inicio'])) return '';
    $t = strtotime((string) $ev['fecha_inicio']);
    $h = (int) date('G', $t); $m = (int) date('i', $t);
    $sufijo = $h < 12 ? 'a.m.' : 'p.m.';
    $h12 = $h % 12 === 0 ? 12 : $h % 12;
    return $h12 . ($m ? ':' . str_pad((string) $m, 2, '0', STR_PAD_LEFT) : '') . ' ' . $sufijo;
}

/** Valores de las {variables} para un contenido y un enlace de promotor. */
function kit_promotor_variables(mysqli $conn, array $it, string $enlace): array
{
    $id = (int) $it['id'];
    $vars = [
        '{titulo}' => (string) $it['titulo'],
        '{precio}' => '$' . number_format((float) $it['precio'], 0) . ' MXN',
        '{enlace}' => $enlace,
        '{fechas}' => '', '{dias}' => '', '{sesiones}' => '', '{hora}' => '', '{modalidad}' => '',
        '{lecciones}' => '', '{nivel}' => '', '{duracion}' => '', '{formato}' => '',
    ];
    if ($it['_tipo'] === 'evento') {
        $ini = strtotime((string) $it['fecha_inicio']);
        $fin = !empty($it['fecha_fin']) ? strtotime((string) $it['fecha_fin']) : $ini;
        $dias = max(1, (int) round((strtotime(date('Y-m-d', $fin)) - strtotime(date('Y-m-d', $ini))) / 86400) + 1);
        $sesiones = (int) $conn->query("SELECT COUNT(*) n FROM lecciones WHERE evento_id = {$id} AND estado_publicacion = 'publicado'")->fetch_assoc()['n'];
        $vars['{fechas}'] = kit_promotor_fechas($it);
        $vars['{dias}'] = $dias . ($dias === 1 ? ' día' : ' días');
        $vars['{sesiones}'] = $sesiones ? $sesiones . ($sesiones === 1 ? ' sesión' : ' sesiones') : '';
        $vars['{hora}'] = kit_promotor_hora($it);
        $vars['{modalidad}'] = $it['tipo'] === 'presencial' ? ('Presencial' . (!empty($it['ubicacion']) ? ' en ' . $it['ubicacion'] : '')) : 'Online';
    } elseif ($it['_tipo'] === 'curso') {
        $lecciones = (int) $conn->query("SELECT COUNT(*) n FROM lecciones WHERE curso_id = {$id} AND estado_publicacion = 'publicado'")->fetch_assoc()['n'];
        $vars['{lecciones}'] = $lecciones ? $lecciones . ($lecciones === 1 ? ' lección' : ' lecciones') : 'Curso en línea';
        $vars['{sesiones}'] = $vars['{lecciones}'];
        $vars['{nivel}'] = 'Nivel ' . ($it['nivel'] ?: 'principiante');
        $vars['{duracion}'] = (float) ($it['duracion_horas'] ?? 0) > 0 ? rtrim(rtrim(number_format((float) $it['duracion_horas'], 1), '0'), '.') . ' h de contenido' : '';
        $vars['{modalidad}'] = 'En línea, a tu ritmo';
    } else {
        $vars['{formato}'] = ($it['formato'] ?? '') === 'digital' ? 'Digital' : 'Físico';
        $vars['{modalidad}'] = $vars['{formato}'];
    }
    return $vars;
}

/**
 * Nombre de archivo para los PDF del kit («Volante Reto Arjuna - Título.pdf»):
 * sin caracteres que Windows/Android rechazan en nombres y con largo acotado.
 * Se usa también como <title>, que es el nombre que propone el navegador al
 * «Guardar como PDF» desde Imprimir.
 */
function kit_promotor_nombre_pdf(string $nombre): string
{
    $nombre = trim(preg_replace('~\s+~u', ' ', preg_replace('~[\\\\/:*?"<>|\x00-\x1F]+~u', ' ', $nombre) ?? '') ?? '');
    return ($nombre !== '' ? rtrim(mb_substr($nombre, 0, 120), ' .-') : 'Reto Arjuna');
}

/** Sustituye variables y limpia separadores que quedaron vacíos («a ·  · b»). */
function kit_promotor_render(string $cuerpo, array $vars): string
{
    $lineas = [];
    foreach (preg_split('/\R/u', strtr($cuerpo, $vars)) as $linea) {
        $partes = array_values(array_filter(array_map('trim', explode(' · ', $linea)), fn($x) => $x !== ''));
        $lineas[] = implode(' · ', $partes);
    }
    return trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $lineas)));
}

/** La base automática del tipo — usada cuando el admin no capturó mensajes. */
function kit_promotor_mensajes_automaticos(string $tipo = 'evento'): array
{
    if ($tipo === 'curso') return [
        ['nombre' => 'Invitación personal', 'cuerpo' => "Te comparto un curso que creo que te puede servir: *{titulo}* 🙌\n\n📚 {lecciones} · {duracion}\n💻 En línea, a tu ritmo\n\nAquí ves el temario y te inscribes:\n{enlace}"],
        ['nombre' => 'Mensaje corto', 'cuerpo' => "Te recomiendo el curso *{titulo}*. Info e inscripción: {enlace}"],
        ['nombre' => 'Para grupos', 'cuerpo' => "📣 ¡Hola a todos!\n\nLes comparto el curso *{titulo}* ({lecciones}, en línea y a su ritmo).\n\nInscripciones aquí 👉 {enlace}"],
        ['nombre' => 'Seguimiento', 'cuerpo' => "¿Pudiste ver el curso *{titulo}*? Si tienes dudas, escríbeme. Te dejo el enlace otra vez:\n{enlace}"],
        ['nombre' => 'Estado de WhatsApp', 'cuerpo' => "¿Quieres aprender algo nuevo este mes? ✨\n{titulo} · {lecciones} · en línea, a tu ritmo\nEscríbeme y te paso la info."],
    ];
    if ($tipo === 'producto') return [
        ['nombre' => 'Invitación personal', 'cuerpo' => "Te comparto algo que creo que te va a gustar: *{titulo}* 🙌\n\n🛍 {formato} · {precio}\n\nAquí lo ves y lo pides:\n{enlace}"],
        ['nombre' => 'Mensaje corto', 'cuerpo' => "Mira esto: *{titulo}* ({precio}). Aquí lo consigues: {enlace}"],
        ['nombre' => 'Para grupos', 'cuerpo' => "📣 ¡Hola a todos!\n\nLes comparto *{titulo}* ({formato}, {precio}).\n\nLo pueden pedir aquí 👉 {enlace}"],
        ['nombre' => 'Seguimiento', 'cuerpo' => "¿Pudiste ver *{titulo}*? Si tienes dudas, escríbeme. Te dejo el enlace otra vez:\n{enlace}"],
        ['nombre' => 'Estado de WhatsApp', 'cuerpo' => "✨ {titulo} · {formato} · {precio}\nEscríbeme y te paso la info."],
    ];
    return [
        ['nombre' => 'Invitación personal', 'cuerpo' => "Te comparto algo que creo que te puede servir: *{titulo}* 🙌\n\n📅 {fechas} · {dias}\n⏰ {hora} (hora del centro de México)\n📍 {modalidad}\n\nAquí ves todos los detalles y te inscribes:\n{enlace}"],
        ['nombre' => 'Mensaje corto', 'cuerpo' => "Te invito a *{titulo}* ({fechas} · {modalidad}). Info e inscripción: {enlace}"],
        ['nombre' => 'Para grupos', 'cuerpo' => "📣 ¡Hola a todos!\n\nLes comparto *{titulo}*:\n🗓 {fechas} · {dias}\n⏰ {hora} (hora del centro de México)\n💻 {modalidad}\n\nInscripciones aquí 👉 {enlace}"],
        ['nombre' => 'Seguimiento', 'cuerpo' => "¿Pudiste ver la info de *{titulo}*? Empieza el {fechas} a las {hora}. Si tienes dudas, escríbeme. Te dejo el enlace otra vez:\n{enlace}"],
        ['nombre' => 'Estado de WhatsApp', 'cuerpo' => "¿Hay algo en tu vida que quieres empezar, sostener, cerrar o hacer crecer? ✨\n{titulo} · {dias} · {fechas} · {hora} · {modalidad}\nEscríbeme y te paso la info."],
    ];
}

/** Mensajes guardados por el admin para un contenido (sin automáticos). */
function kit_promotor_mensajes_admin(mysqli $conn, string $tipo, int $id): array
{
    $s = $conn->prepare('SELECT id, nombre, cuerpo, orden FROM kit_promotor_mensajes WHERE tipo = ? AND item_id = ? ORDER BY orden, id');
    $s->bind_param('si', $tipo, $id);
    $s->execute();
    $filas = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return $filas;
}

/** Mensajes del contenido: los del admin, o la base automática del tipo si no hay. */
function kit_promotor_mensajes(mysqli $conn, string $tipo, int $id): array
{
    return kit_promotor_mensajes_admin($conn, $tipo, $id) ?: kit_promotor_mensajes_automaticos($tipo);
}

function kit_promotor_archivos(mysqli $conn, string $tipo, int $id, ?string $clase = null): array
{
    $sql = 'SELECT * FROM kit_promotor_archivos WHERE tipo = ? AND item_id = ?' . ($clase ? ' AND clase = ?' : '') . ' ORDER BY orden, id';
    $s = $conn->prepare($sql);
    if ($clase) $s->bind_param('sis', $tipo, $id, $clase); else $s->bind_param('si', $tipo, $id);
    $s->execute();
    $filas = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return $filas;
}

/** Etiqueta corta (chip) y línea de datos para las piezas con QR, según el tipo. */
function kit_promotor_piezas_textos(string $tipo, array $vars): array
{
    $unir = static fn(array $p) => implode(' · ', array_filter($p, fn($x) => $x !== ''));
    return match ($tipo) {
        'curso' => ['chip' => 'Curso · ' . $vars['{modalidad}'], 'linea' => $unir([$vars['{lecciones}'], $vars['{duracion}'], $vars['{nivel}']])],
        'producto' => ['chip' => $vars['{formato}'], 'linea' => $vars['{precio}']],
        default => ['chip' => $unir([$vars['{fechas}'], $vars['{modalidad}']]), 'linea' => $unir([$vars['{dias}'], $vars['{hora}'] ? $vars['{hora}'] . ' (centro de México)' : ''])],
    };
}

/** Enlace personal del promotor a la página del contenido (misma forma que Promueve y gana). */
function kit_promotor_enlace(array $it, string $codigo): string
{
    return rtrim(SITE_URL, '/') . '/' . kit_promotor_ruta($it) . '&ref=' . urlencode($codigo);
}

/**
 * Landing de venta del contenido (landing_page_id de curso/evento, o una
 * landing ligada con item_tipo/item_id), o null. Prefiere la activa.
 */
function kit_promotor_landing_fila(mysqli $conn, array $ev): ?array
{
    $id = (int) ($ev['landing_page_id'] ?? 0);
    $eid = (int) $ev['id'];
    $tipo = in_array($ev['_tipo'] ?? 'evento', ['curso', 'evento', 'producto'], true) ? ($ev['_tipo'] ?? 'evento') : 'evento';
    $fila = $conn->query(
        "SELECT * FROM landing_pages
         WHERE " . ($id ? "id = {$id} OR " : '') . "(item_tipo = '{$tipo}' AND item_id = {$eid})
         ORDER BY " . ($id ? "(id = {$id}) DESC, " : '') . "activo DESC, updated_at DESC LIMIT 1"
    )->fetch_assoc();
    return $fila ?: null;
}

/**
 * Lo que dice la landing, en piezas listas para el volante y las imágenes del
 * kit: titular, subtítulo, puntos (beneficios/listas) y secciones (título +
 * párrafo). Si no hay landing, se arma con los datos del contenido. Las
 * variables de plantilla ([titulo], [fecha_inicio]…) se llenan con los datos
 * del evento; las que no aplican se quitan.
 */
function kit_promotor_landing(mysqli $conn, array $ev, array $vars): array
{
    $landing = kit_promotor_landing_fila($conn, $ev);
    $limpiar = static function (string $t): string {
        $t = html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $t = preg_replace('/\[[a-z_]+(?::[^\]]*)?\]/iu', '', $t);
        return trim(preg_replace('/\s+/u', ' ', $t));
    };
    $mapa = [
        '[titulo]' => $vars['{titulo}'], '[fecha_inicio]' => trim($vars['{fechas}'] . ', ' . $vars['{hora}'], ', '),
        '[hora_inicio]' => $vars['{hora}'], '[horario]' => $vars['{hora}'], '[precio]' => $vars['{precio}'],
        '[precio_actual]' => $vars['{precio}'], '[precio_regular]' => $vars['{precio}'],
    ];
    $salida = ['hay_landing' => (bool) $landing, 'titular' => '', 'subtitulo' => '', 'puntos' => [], 'secciones' => [], 'imagen' => ''];

    $html = '';
    if ($landing) {
        $salida['imagen'] = (string) ($landing['seo_imagen'] ?? '');
        if (($landing['modo'] ?? 'html') === 'dinamica' && trim((string) $landing['contenido_html']) === '') {
            // Editor de bloques: se arma un HTML equivalente para leerlo igual.
            foreach (json_decode((string) ($landing['contenido_json'] ?? '[]'), true) ?: [] as $b) {
                $t = htmlspecialchars((string) ($b['titulo'] ?? ''));
                $c = (string) ($b['contenido'] ?? '');
                if (($b['tipo'] ?? '') === 'hero') { $html .= "<h1>{$t}</h1><p>" . $c . '</p>'; continue; }
                if (in_array($b['tipo'] ?? '', ['beneficios', 'faq'], true)) {
                    $html .= "<h2>{$t}</h2><ul>";
                    foreach (preg_match('/<\w+\b/', $c) ? [$c] : preg_split('/\R/u', $c) as $linea) $html .= '<li>' . $linea . '</li>';
                    $html .= '</ul>';
                    continue;
                }
                if (in_array($b['tipo'] ?? '', ['texto', 'cta', 'oferta'], true)) $html .= "<h2>{$t}</h2><p>" . $c . '</p>';
            }
        } else {
            $html = (string) $landing['contenido_html'];
        }
        $html = strtr($html, $mapa);
    }

    if ($html !== '') {
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        $xp = new DOMXPath($dom);
        foreach ($xp->query('//script|//style|//nav|//button|//form|//*[contains(@class,"landing-temporizador")]') as $n) $n->parentNode->removeChild($n);
        $vistos = [];
        $ultimoTitulo = null;
        foreach ($xp->query('//h1|//h2|//h3|//p|//li') as $n) {
            $t = $limpiar($n->textContent);
            if ($t === '' || mb_strlen($t) < 3 || isset($vistos[mb_strtolower($t)])) continue;
            $vistos[mb_strtolower($t)] = true;
            $tag = strtolower($n->nodeName);
            if ($tag === 'h1' && $salida['titular'] === '') { $salida['titular'] = mb_strimwidth($t, 0, 110, '…'); continue; }
            if ($tag === 'li') { if (count($salida['puntos']) < 8 && mb_strlen($t) <= 160) $salida['puntos'][] = $t; continue; }
            if (in_array($tag, ['h2', 'h3'], true)) { $ultimoTitulo = mb_strimwidth($t, 0, 90, '…'); continue; }
            // párrafo
            if ($salida['subtitulo'] === '' && mb_strlen($t) >= 25) { $salida['subtitulo'] = mb_strimwidth($t, 0, 220, '…'); continue; }
            if ($ultimoTitulo !== null && count($salida['secciones']) < 4 && mb_strlen($t) >= 25) {
                $salida['secciones'][] = ['titulo' => $ultimoTitulo, 'texto' => mb_strimwidth($t, 0, 240, '…')];
                $ultimoTitulo = null;
            }
        }
        if (!$salida['imagen']) {
            $img = $xp->query('//img[@src]')->item(0);
            if ($img) $salida['imagen'] = (string) $img->getAttribute('src');
        }
    }
    if ($landing && trim((string) ($landing['seo_descripcion'] ?? '')) !== '') $salida['subtitulo'] = trim((string) $landing['seo_descripcion']);
    if ($salida['titular'] === '') $salida['titular'] = $landing ? (trim((string) ($landing['seo_titulo'] ?? '')) ?: (string) $ev['titulo']) : (string) $ev['titulo'];
    if ($salida['subtitulo'] === '') $salida['subtitulo'] = mb_strimwidth($limpiar((string) ($ev['descripcion'] ?? '')), 0, 220, '…');
    if (!$salida['puntos'] && !$salida['secciones']) {
        $salida['puntos'] = array_values(array_filter(match ($ev['_tipo'] ?? 'evento') {
            'curso' => [$vars['{lecciones}'], $vars['{duracion}'], $vars['{nivel}'], 'En línea, a tu ritmo'],
            'producto' => [$vars['{formato}'], $vars['{precio}']],
            default => [trim($vars['{dias}'] . ' · ' . $vars['{fechas}'], ' ·'), $vars['{hora}'] ? $vars['{hora}'] . ' (hora del centro de México)' : '', $vars['{modalidad}'], $vars['{sesiones}']],
        }));
    }
    if ($salida['imagen'] === '') $salida['imagen'] = (string) ($ev['imagen_portada'] ?? '');
    return $salida;
}

// ---------------------------------------------------------------------
// Volante (PDF imprimible) editable por el admin. Sin edición, sale
// automático de la landing (kit_promotor_landing()); con edición, cada campo
// guardado reemplaza al automático. Los textos aceptan las mismas variables
// que los mensajes ({titulo}, {precio}, {fechas}…), así no se desactualizan.
// El QR y «Te invita» siempre son del promotor que lo descarga.
// ---------------------------------------------------------------------

/** Contenido automático del volante (lo que se ve sin edición del admin). */
function kit_promotor_volante_auto(mysqli $conn, array $it, array $vars): array
{
    $tipo = $it['_tipo'];
    $info = kit_promotor_landing($conn, $it, $vars);
    $textos = kit_promotor_piezas_textos($tipo, $vars);
    $datos = match ($tipo) {
        'curso' => array_values(array_filter(['📚 ' . $vars['{lecciones}'], $vars['{duracion}'] ? '⏱ ' . $vars['{duracion}'] : '', '🎯 ' . $vars['{nivel}'], '💻 ' . $vars['{modalidad}']])),
        'producto' => ['🛍 ' . $vars['{formato}'], '💲 ' . $vars['{precio}']],
        default => array_values(array_filter(['📅 ' . $vars['{fechas}'] . ' · ' . $vars['{dias}'], '⏰ ' . $vars['{hora}'] . ' (centro de México)', '📍 ' . $vars['{modalidad}'], $vars['{sesiones}'] !== '' ? '🧭 ' . $vars['{sesiones}'] : ''])),
    };
    return [
        'chip' => $textos['chip'], 'titular' => $info['titular'], 'subtitulo' => $info['subtitulo'],
        'datos' => $datos, 'puntos' => $info['puntos'], 'secciones' => $info['secciones'],
        'imagen' => $info['imagen'], 'llamado' => $tipo === 'producto' ? 'Escanea y pídelo' : 'Escanea e inscríbete',
        'invita' => true, 'qr_tam' => 'mediano',
    ];
}

/** Edición guardada por el admin (array de campos) o null. */
function kit_promotor_volante_guardado(mysqli $conn, string $tipo, int $id): ?array
{
    $s = $conn->prepare('SELECT datos FROM kit_promotor_volantes WHERE tipo = ? AND item_id = ?');
    $s->bind_param('si', $tipo, $id); $s->execute(); $f = $s->get_result()->fetch_assoc(); $s->close();
    $d = $f ? json_decode((string) $f['datos'], true) : null;
    return is_array($d) ? $d : null;
}

/** Imágenes que el admin puede elegir para la portada del volante: ['' => automática] + portada + imágenes del kit. */
function kit_promotor_volante_imagenes(mysqli $conn, array $it): array
{
    $op = ['' => 'Automática (landing o portada)'];
    if (!empty($it['imagen_portada'])) $op[(string) $it['imagen_portada']] = 'Portada del ' . mb_strtolower(KIT_PROMOTOR_TIPOS[$it['_tipo']]);
    foreach (kit_promotor_archivos($conn, $it['_tipo'], (int) $it['id'], 'imagen') as $a) $op[(string) $a['ruta']] = 'Imagen del kit: ' . ($a['titulo'] !== '' ? $a['titulo'] : basename((string) $a['ruta']));
    $op['ninguna'] = 'Sin imagen (fondo oscuro)';
    return $op;
}

/** Normaliza lo que llega del editor (POST) a los campos guardables. */
function kit_promotor_volante_desde_post(array $post, array $imagenesPermitidas): array
{
    $txt = static fn($k, $max) => trim(mb_substr(str_replace(["\r", "\n"], ' ', (string) ($post[$k] ?? '')), 0, $max));
    $lineas = static function ($k, $maxN, $maxLen) use ($post) {
        $out = [];
        foreach (preg_split('/\R/u', (string) ($post[$k] ?? '')) as $l) { $l = trim(mb_substr($l, 0, $maxLen)); if ($l !== '') $out[] = $l; }
        return array_slice($out, 0, $maxN);
    };
    $secciones = [];
    foreach ((array) ($post['sec_titulo'] ?? []) as $i => $t) {
        $t = trim(mb_substr((string) $t, 0, 80)); $x = trim(mb_substr((string) ($post['sec_texto'][$i] ?? ''), 0, 400));
        if ($t !== '' || $x !== '') $secciones[] = ['titulo' => $t, 'texto' => $x];
    }
    $img = (string) ($post['imagen'] ?? '');
    return [
        'chip' => $txt('chip', 40), 'titular' => $txt('titular', 140), 'subtitulo' => $txt('subtitulo', 400),
        'datos' => $lineas('datos', 6, 90), 'puntos' => $lineas('puntos', 8, 160), 'secciones' => array_slice($secciones, 0, 4),
        'imagen' => array_key_exists($img, $imagenesPermitidas) ? $img : '',
        'llamado' => $txt('llamado', 40), 'invita' => !empty($post['invita']),
        'qr_tam' => in_array($post['qr_tam'] ?? '', ['chico', 'mediano', 'grande'], true) ? $post['qr_tam'] : 'mediano',
    ];
}

/**
 * Contenido final del volante: el automático con la edición del admin encima
 * (campo vacío en la edición = se usa el automático, salvo listas e imagen).
 * Con $edicion = null se usa la guardada.
 */
function kit_promotor_volante(mysqli $conn, array $it, array $vars, ?array $edicion = null): array
{
    $v = kit_promotor_volante_auto($conn, $it, $vars);
    $e = $edicion ?? kit_promotor_volante_guardado($conn, $it['_tipo'], (int) $it['id']);
    $v['editado'] = (bool) $e;
    if (!$e) return $v;
    $r = static fn($t) => kit_promotor_render((string) $t, $vars);
    foreach (['chip', 'titular', 'subtitulo', 'llamado'] as $k) if (trim((string) ($e[$k] ?? '')) !== '') $v[$k] = $r($e[$k]);
    // En listas, una variable de varias líneas ({temario}) se reparte en varios renglones.
    foreach (['datos', 'puntos'] as $k) if (isset($e[$k]) && is_array($e[$k])) {
        $l = [];
        foreach ($e[$k] as $x) foreach (preg_split('/\R/u', $r($x)) as $y) if (trim($y) !== '') $l[] = trim($y);
        $v[$k] = $l;
    }
    if (isset($e['secciones']) && is_array($e['secciones'])) $v['secciones'] = array_map(fn($s) => ['titulo' => $r($s['titulo'] ?? ''), 'texto' => $r($s['texto'] ?? '')], $e['secciones']);
    if (($e['imagen'] ?? '') === 'ninguna') $v['imagen'] = '';
    elseif (($e['imagen'] ?? '') !== '') $v['imagen'] = (string) $e['imagen'];
    if (array_key_exists('invita', $e)) $v['invita'] = (bool) $e['invita'];
    if (in_array($e['qr_tam'] ?? '', ['chico', 'mediano', 'grande'], true)) $v['qr_tam'] = $e['qr_tam'];
    return $v;
}

// ---------------------------------------------------------------------
// Fuentes y variables para los PDFs (volante y documentos). Las fuentes son
// bloques de contenido que el admin inserta con un clic en el editor; las
// variables se reemplazan al pintar, con los datos vigentes del contenido y
// del promotor que descarga. {qr} se convierte en su QR personal.
// ---------------------------------------------------------------------

/** Texto plano de un HTML (párrafos y listas → saltos de línea). */
function kit_promotor_texto_plano(string $html): string
{
    $html = preg_replace('~<(br|/p|/h[1-6]|/li|/div)\b[^>]*>~i', "$0\n", $html);
    $t = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $t = preg_replace('/\[[a-z_]+(?::[^\]]*)?\]/iu', '', $t);
    $t = preg_replace("/[ \t]+/u", ' ', $t);
    return trim(preg_replace("/\n\s*\n+/u", "\n", $t));
}

/** Temario: lecciones publicadas (curso) o sesiones con fecha (evento). Una por línea. */
function kit_promotor_temario(mysqli $conn, array $it): array
{
    if (!in_array($it['_tipo'], ['curso', 'evento'], true)) return [];
    $col = $it['_tipo'] === 'curso' ? 'curso_id' : 'evento_id';
    $s = $conn->prepare("SELECT titulo, fecha_sesion FROM lecciones WHERE {$col} = ? AND estado_publicacion = 'publicado' ORDER BY " . ($it['_tipo'] === 'evento' ? 'COALESCE(fecha_sesion, created_at), orden' : 'orden, id') . ' LIMIT 60');
    $id = (int) $it['id']; $s->bind_param('i', $id); $s->execute(); $filas = $s->get_result()->fetch_all(MYSQLI_ASSOC); $s->close();
    return array_map(fn($f) => trim((string) $f['titulo']) . (!empty($f['fecha_sesion']) && $it['_tipo'] === 'evento' ? ' — ' . date('j', strtotime($f['fecha_sesion'])) . ' ' . kit_promotor_mes_corto((int) date('n', strtotime($f['fecha_sesion']))) : ''), $filas);
}

/** Variables de los PDFs: las de mensajes + descripción, temario, landing y promotor. */
function kit_promotor_variables_pdf(mysqli $conn, array $it, array $vars, string $nombrePromotor, string $codigo): array
{
    $info = kit_promotor_landing($conn, $it, $vars);
    $desc = kit_promotor_texto_plano((string) ($it['descripcion'] ?? ''));
    return $vars + [
        '{descripcion}' => $desc,
        '{temario}' => implode("\n", kit_promotor_temario($conn, $it)),
        '{landing_titular}' => $info['titular'],
        '{landing_subtitulo}' => $info['subtitulo'],
        '{promotor}' => $nombrePromotor,
        '{codigo}' => $codigo,
        '{enlace_corto}' => preg_replace('#^https?://(www\.)?#', '', $vars['{enlace}']),
    ];
}

/** Catálogo de variables para la ayuda del editor: clave => descripción. */
function kit_promotor_variables_catalogo(string $tipo): array
{
    $base = ['{titulo}' => 'Nombre', '{precio}' => 'Precio', '{descripcion}' => 'Descripción', '{landing_titular}' => 'Titular de la landing', '{landing_subtitulo}' => 'Subtítulo de la landing'];
    $porTipo = [
        'evento' => ['{fechas}' => 'Fechas', '{dias}' => 'Días', '{hora}' => 'Horario', '{modalidad}' => 'Modalidad', '{sesiones}' => 'Nº de sesiones', '{temario}' => 'Sesiones (lista)'],
        'curso' => ['{lecciones}' => 'Nº de lecciones', '{nivel}' => 'Nivel', '{duracion}' => 'Duración', '{modalidad}' => 'Modalidad', '{temario}' => 'Lecciones (lista)'],
        'producto' => ['{formato}' => 'Formato'],
    ][$tipo] ?? [];
    return $base + $porTipo + ['{promotor}' => 'Nombre del promotor', '{codigo}' => 'Código del promotor', '{enlace}' => 'Enlace personal', '{enlace_corto}' => 'Enlace corto', '{qr}' => 'QR personal de referido'];
}

/**
 * Bloques de contenido que el admin puede insertar con un clic: descripción,
 * contenido del evento, temario, titular/subtítulo/puntos/secciones de la
 * landing y datos clave. Cada uno con versión texto (volante) y HTML (documento).
 */
function kit_promotor_fuentes(mysqli $conn, array $it, array $vars): array
{
    $e = static fn($t) => htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8');
    $lista = static fn(array $l) => '<ul>' . implode('', array_map(fn($x) => '<li>' . $e($x) . '</li>', $l)) . '</ul>';
    $parrafos = static fn(string $t) => implode('', array_map(fn($x) => '<p>' . $e($x) . '</p>', array_filter(preg_split('/\R/u', $t), fn($x) => trim($x) !== '')));
    $out = [];
    $agregar = static function (string $clave, string $etiqueta, string $texto, string $html) use (&$out) {
        if (trim($texto) !== '') $out[] = ['clave' => $clave, 'etiqueta' => $etiqueta, 'texto' => $texto, 'html' => $html];
    };
    $tipoTxt = mb_strtolower(KIT_PROMOTOR_TIPOS[$it['_tipo']] ?? '');
    $desc = kit_promotor_texto_plano((string) ($it['descripcion'] ?? ''));
    $agregar('descripcion', 'Descripción del ' . $tipoTxt, $desc, $parrafos($desc));
    if ($it['_tipo'] === 'evento' && trim((string) ($it['contenido'] ?? '')) !== '') {
        $c = kit_promotor_texto_plano((string) $it['contenido']);
        $agregar('contenido', 'Contenido del evento', $c, $parrafos($c));
    }
    $tem = kit_promotor_temario($conn, $it);
    if ($tem) $agregar('temario', $it['_tipo'] === 'curso' ? 'Temario (lecciones)' : 'Sesiones', implode("\n", $tem), $lista($tem));
    $info = kit_promotor_landing($conn, $it, $vars);
    if ($info['hay_landing']) {
        $agregar('l_titular', 'Landing: titular', $info['titular'], '<h2>' . $e($info['titular']) . '</h2>');
        $agregar('l_subtitulo', 'Landing: subtítulo', $info['subtitulo'], '<p>' . $e($info['subtitulo']) . '</p>');
        if ($info['puntos']) $agregar('l_puntos', 'Landing: puntos', implode("\n", $info['puntos']), $lista($info['puntos']));
        foreach ($info['secciones'] as $i => $sec) $agregar('l_sec' . $i, 'Landing: ' . mb_strimwidth($sec['titulo'], 0, 40, '…'), $sec['titulo'] . "\n" . $sec['texto'], '<h3>' . $e($sec['titulo']) . '</h3><p>' . $e($sec['texto']) . '</p>');
    }
    $auto = kit_promotor_volante_auto($conn, $it, $vars);
    if ($auto['datos']) $agregar('datos', 'Datos clave', implode("\n", $auto['datos']), $lista($auto['datos']));
    $agregar('precio', 'Precio', $vars['{precio}'], '<p><strong>' . $e($vars['{precio}']) . '</strong></p>');
    return $out;
}

/** Limpia el HTML del editor (admin) para pintarlo en el PDF: sin scripts, estilos ni eventos. */
function kit_promotor_html_seguro(string $html): string
{
    $html = preg_replace('~<(script|style|iframe|object|embed|form|input|button)\b[^>]*>.*?</\1>~is', '', $html);
    $html = preg_replace('~<(script|style|iframe|object|embed|form|input|button|link|meta)\b[^>]*/?>~i', '', $html);
    $html = preg_replace('~\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)~i', '', $html);
    return preg_replace('~(href|src)\s*=\s*(["\'])\s*javascript:[^"\']*\2~i', '$1="#"', $html);
}

/**
 * Reemplaza variables dentro de HTML (documento) o de texto ya escapado
 * (volante). Los valores se escapan; los de varias líneas se vuelven <br>
 * o lista ({temario}); {qr} se vuelve un marcador que el JS dibuja con el
 * enlace del promotor.
 */
function kit_promotor_reemplazar_html(string $html, array $vars, string $qrClase = 'kit-qr'): string
{
    $map = [];
    foreach ($vars as $k => $v) {
        $v = (string) $v;
        if ($k === '{temario}') { $l = array_filter(preg_split('/\R/u', $v), fn($x) => trim($x) !== ''); $map[$k] = $l ? '<ul class="kit-temario">' . implode('', array_map(fn($x) => '<li>' . htmlspecialchars($x, ENT_QUOTES, 'UTF-8') . '</li>', $l)) . '</ul>' : ''; continue; }
        $map[$k] = nl2br(htmlspecialchars($v, ENT_QUOTES, 'UTF-8'), false);
    }
    $map['{qr}'] = '<span class="' . $qrClase . '" aria-label="Código QR personal"></span>';
    return strtr($html, $map);
}

// --- Documentos PDF (varios por contenido) ---

function kit_promotor_docs(mysqli $conn, string $tipo, int $id, bool $soloActivos = false): array
{
    $s = $conn->prepare('SELECT * FROM kit_promotor_docs WHERE tipo = ? AND item_id = ?' . ($soloActivos ? ' AND activo = 1' : '') . ' ORDER BY orden, id');
    $s->bind_param('si', $tipo, $id); $s->execute(); $f = $s->get_result()->fetch_all(MYSQLI_ASSOC); $s->close();
    return $f;
}

function kit_promotor_doc(mysqli $conn, int $docId): ?array
{
    $s = $conn->prepare('SELECT * FROM kit_promotor_docs WHERE id = ?');
    $s->bind_param('i', $docId); $s->execute(); $f = $s->get_result()->fetch_assoc(); $s->close();
    return $f ?: null;
}

/** Opciones del documento con valores por defecto. */
function kit_promotor_doc_opciones(?string $json): array
{
    $o = json_decode((string) $json, true);
    return (is_array($o) ? $o : []) + ['portada' => 1, 'imagen' => '', 'subtitulo' => '', 'pie_qr' => 1, 'invita' => 1];
}


/** Opciones del documento desde el formulario del admin. */
function kit_promotor_doc_opciones_post(array $post, array $imagenesPermitidas): array
{
    $img = (string) ($post['doc_imagen'] ?? '');
    return [
        'portada' => !empty($post['doc_portada']) ? 1 : 0,
        'imagen' => array_key_exists($img, $imagenesPermitidas) ? $img : '',
        'subtitulo' => trim(mb_substr((string) ($post['doc_subtitulo'] ?? ''), 0, 300)),
        'pie_qr' => !empty($post['doc_pie_qr']) ? 1 : 0,
        'invita' => !empty($post['doc_invita']) ? 1 : 0,
    ];
}
