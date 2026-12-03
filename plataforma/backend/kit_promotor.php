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
