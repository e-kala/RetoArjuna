<?php
// Kit de promotor (2026-12-02, por ahora solo pruebas): material listo para
// que quien promueve un evento (Promueve y gana, backend/comisiones.php)
// comparta su enlace con comisión — mensajes de WhatsApp, imágenes y
// documentos.
//
// Mensajes: si el admin no capturó ninguno para un evento, el kit usa los
// AUTOMÁTICOS de kit_promotor_mensajes_automaticos() (armados con los datos
// del evento). En cuanto el admin guarda al menos uno, se usan solo los del
// admin (puede importar los automáticos como base y editarlos).
// Variables en el texto: {titulo} {fechas} {dias} {sesiones} {hora}
// {modalidad} {precio} {enlace} — ver kit_promotor_variables().
//
// Pantallas: panel/admin/kit_promotor.php (admin, por evento) y
// panel/content/kit_promotor.php (promotor, dentro de Promueve y gana).
require_once __DIR__ . '/comisiones.php';

const KIT_PROMOTOR_SUBDIR = 'kit_promotor';

function kit_promotor_asegurar_esquema(mysqli $conn): void
{
    static $hecho = false;
    if ($hecho) return;
    $hecho = true;
    comisiones_asegurar_esquema($conn);
    $conn->query("CREATE TABLE IF NOT EXISTS kit_promotor_mensajes (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        evento_id INT UNSIGNED NOT NULL,
        nombre VARCHAR(120) NOT NULL,
        cuerpo TEXT NOT NULL,
        orden SMALLINT NOT NULL DEFAULT 0,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_kit_mensajes_evento (evento_id, orden),
        CONSTRAINT fk_kit_mensajes_evento FOREIGN KEY (evento_id) REFERENCES eventos(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $conn->query("CREATE TABLE IF NOT EXISTS kit_promotor_archivos (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        evento_id INT UNSIGNED NOT NULL,
        clase ENUM('imagen','documento') NOT NULL,
        titulo VARCHAR(160) NOT NULL DEFAULT '',
        ruta VARCHAR(255) NOT NULL,
        orden SMALLINT NOT NULL DEFAULT 0,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_kit_archivos_evento (evento_id, clase, orden),
        CONSTRAINT fk_kit_archivos_evento FOREIGN KEY (evento_id) REFERENCES eventos(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/** Eventos que hoy dan comisión y siguen vigentes (o se repiten): el catálogo del kit. */
function kit_promotor_eventos(mysqli $conn): array
{
    $eventos = $conn->query(
        "SELECT * FROM eventos
         WHERE activo = 1 AND gratuito = 0
           AND (recurrencia_activa = 1 OR COALESCE(fecha_fin, fecha_inicio) >= NOW())
         ORDER BY fecha_inicio"
    )->fetch_all(MYSQLI_ASSOC);
    $salida = [];
    foreach ($eventos as $ev) {
        $pct = comisiones_porcentaje($conn, 'evento', (int) $ev['id']);
        if ($pct === null || $pct <= 0) continue;
        $ev['comision_pct'] = $pct;
        $salida[] = $ev;
    }
    return $salida;
}

function kit_promotor_mes_corto(int $mes): string
{
    return ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'][$mes - 1];
}

/** «12–20 dic», «28 nov – 3 dic», «12 dic». */
function kit_promotor_fechas(array $ev): string
{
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
    $t = strtotime((string) $ev['fecha_inicio']);
    $h = (int) date('G', $t); $m = (int) date('i', $t);
    $sufijo = $h < 12 ? 'a.m.' : 'p.m.';
    $h12 = $h % 12 === 0 ? 12 : $h % 12;
    return $h12 . ($m ? ':' . str_pad((string) $m, 2, '0', STR_PAD_LEFT) : '') . ' ' . $sufijo;
}

/** Valores de las {variables} para un evento y un enlace de promotor. */
function kit_promotor_variables(mysqli $conn, array $ev, string $enlace): array
{
    $ini = strtotime((string) $ev['fecha_inicio']);
    $fin = !empty($ev['fecha_fin']) ? strtotime((string) $ev['fecha_fin']) : $ini;
    $dias = max(1, (int) round((strtotime(date('Y-m-d', $fin)) - strtotime(date('Y-m-d', $ini))) / 86400) + 1);
    $id = (int) $ev['id'];
    $sesiones = (int) $conn->query("SELECT COUNT(*) n FROM lecciones WHERE evento_id = {$id} AND estado_publicacion = 'publicado'")->fetch_assoc()['n'];
    return [
        '{titulo}' => (string) $ev['titulo'],
        '{fechas}' => kit_promotor_fechas($ev),
        '{dias}' => $dias . ($dias === 1 ? ' día' : ' días'),
        '{sesiones}' => $sesiones ? $sesiones . ($sesiones === 1 ? ' sesión' : ' sesiones') : '',
        '{hora}' => kit_promotor_hora($ev),
        '{modalidad}' => $ev['tipo'] === 'presencial' ? ('Presencial' . (!empty($ev['ubicacion']) ? ' en ' . $ev['ubicacion'] : '')) : 'Online',
        '{precio}' => '$' . number_format((float) $ev['precio'], 0) . ' MXN',
        '{enlace}' => $enlace,
    ];
}

/** Sustituye variables y limpia separadores que quedaron vacíos («a ·  · b»). */
function kit_promotor_render(string $cuerpo, array $vars): string
{
    $txt = strtr($cuerpo, $vars);
    $txt = preg_replace('/( · )+(?= · |$)/m', '', $txt);
    $txt = preg_replace('/^ · /m', '', $txt);
    return trim($txt);
}

/** La base automática — usada cuando el admin no capturó mensajes. */
function kit_promotor_mensajes_automaticos(): array
{
    return [
        ['nombre' => 'Invitación personal', 'cuerpo' => "Te comparto algo que creo que te puede servir: *{titulo}* 🙌\n\n📅 {fechas} · {dias}\n⏰ {hora} (hora del centro de México)\n📍 {modalidad}\n\nAquí ves todos los detalles y te inscribes:\n{enlace}"],
        ['nombre' => 'Mensaje corto', 'cuerpo' => "Te invito a *{titulo}* ({fechas} · {modalidad}). Info e inscripción: {enlace}"],
        ['nombre' => 'Para grupos', 'cuerpo' => "📣 ¡Hola a todos!\n\nLes comparto *{titulo}*:\n🗓 {fechas} · {dias}\n⏰ {hora} (hora del centro de México)\n💻 {modalidad}\n\nInscripciones aquí 👉 {enlace}"],
        ['nombre' => 'Seguimiento', 'cuerpo' => "¿Pudiste ver la info de *{titulo}*? Empieza el {fechas} a las {hora}. Si tienes dudas, escríbeme. Te dejo el enlace otra vez:\n{enlace}"],
        ['nombre' => 'Estado de WhatsApp', 'cuerpo' => "¿Hay algo en tu vida que quieres empezar, sostener, cerrar o hacer crecer? ✨\n{titulo} · {dias} · {fechas} · {hora} · {modalidad}\nEscríbeme y te paso la info."],
    ];
}

/** Mensajes del evento: los del admin, o la base automática si no hay. */
function kit_promotor_mensajes(mysqli $conn, int $eventoId): array
{
    $s = $conn->prepare('SELECT id, nombre, cuerpo, orden FROM kit_promotor_mensajes WHERE evento_id = ? ORDER BY orden, id');
    $s->bind_param('i', $eventoId);
    $s->execute();
    $filas = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return $filas ?: kit_promotor_mensajes_automaticos();
}

function kit_promotor_archivos(mysqli $conn, int $eventoId, ?string $clase = null): array
{
    $sql = 'SELECT * FROM kit_promotor_archivos WHERE evento_id = ?' . ($clase ? ' AND clase = ?' : '') . ' ORDER BY orden, id';
    $s = $conn->prepare($sql);
    if ($clase) $s->bind_param('is', $eventoId, $clase); else $s->bind_param('i', $eventoId);
    $s->execute();
    $filas = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return $filas;
}

/** Enlace del promotor a la página del evento (misma forma que Promueve y gana). */
function kit_promotor_enlace(array $ev, string $codigo): string
{
    return rtrim(SITE_URL, '/') . '/index.php?action=evento&slug=' . urlencode((string) $ev['slug']) . '&ref=' . urlencode($codigo);
}

/**
 * Landing de venta del evento (eventos.landing_page_id, o una landing ligada
 * con item_tipo='evento'), o null. Prefiere la activa.
 */
function kit_promotor_landing_fila(mysqli $conn, array $ev): ?array
{
    $id = (int) ($ev['landing_page_id'] ?? 0);
    $eid = (int) $ev['id'];
    $fila = $conn->query(
        "SELECT * FROM landing_pages
         WHERE " . ($id ? "id = {$id} OR " : '') . "(item_tipo = 'evento' AND item_id = {$eid})
         ORDER BY " . ($id ? "(id = {$id}) DESC, " : '') . "activo DESC, updated_at DESC LIMIT 1"
    )->fetch_assoc();
    return $fila ?: null;
}

/**
 * Lo que dice la landing, en piezas listas para el volante y las imágenes del
 * kit: titular, subtítulo, puntos (beneficios/listas) y secciones (título +
 * párrafo). Si no hay landing, se arma con los datos del evento. Las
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
        '[titulo]' => $vars['{titulo}'], '[fecha_inicio]' => $vars['{fechas}'] . ', ' . $vars['{hora}'],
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
        $sesiones = $vars['{sesiones}'];
        $salida['puntos'] = array_values(array_filter([$vars['{dias}'] . ' · ' . $vars['{fechas}'], $vars['{hora}'] . ' (hora del centro de México)', $vars['{modalidad}'], $sesiones]));
    }
    if ($salida['imagen'] === '') $salida['imagen'] = (string) ($ev['imagen_portada'] ?? '');
    return $salida;
}
