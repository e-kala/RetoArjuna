<?php
// Usuarios simultáneos (2026-12-15): para dimensionar el servidor.
//
// - servidor_en_linea: una fila por persona con sesión; se actualiza al cargar
//   una página y con el latido de content/session_watch.js (cada 3 min, aunque
//   la pestaña esté oculta; «v=1» si está visible). Máximo una escritura por
//   persona por minuto (marca en la sesión): el disco es el recurso más justo
//   del hosting.
// - servidor_concurrencia: una «foto» cada 5 min (con sesión, activos y
//   visitantes totales según Matomo). Se toma después de enviar la respuesta
//   (fastcgi_finish_request) y una marca en /tmp evita consultar la base en
//   cada visita. Solo hay fotos mientras alguien con sesión navega; sin fotos
//   se entiende 0 personas con sesión.
// Se ve en Admin → Métricas → «Usuarios simultáneos».
require_once __DIR__ . '/conexion.php';

const METRICAS_SERVIDOR_VENTANA_MIN = 5;   // «conectado» = latido en los últimos 5 min
const METRICAS_SERVIDOR_FOTO_SEG = 300;    // una foto cada 5 min

function metricas_servidor_asegurar_esquema(mysqli $conn): void
{
    static $hecho = false;
    if ($hecho) return;
    $hecho = true;
    $conn->query("CREATE TABLE IF NOT EXISTS servidor_en_linea (
        usuario_id INT UNSIGNED NOT NULL PRIMARY KEY,
        ultimo_latido DATETIME NOT NULL,
        ultimo_visible DATETIME DEFAULT NULL,
        KEY idx_sel_latido (ultimo_latido)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $conn->query("CREATE TABLE IF NOT EXISTS servidor_concurrencia (
        momento DATETIME NOT NULL PRIMARY KEY,
        con_sesion SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        activos SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        visitantes SMALLINT UNSIGNED DEFAULT NULL,
        acciones INT UNSIGNED DEFAULT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/**
 * Registra que la persona con sesión sigue en la plataforma y, si toca, agenda
 * la foto de 5 min. $visible: la pestaña está a la vista (null = carga de
 * página, que siempre es visible). Nunca lanza: medir no debe romper nada.
 */
function metricas_servidor_registrar(?bool $visible = true): void
{
    try {
        $conn = $GLOBALS['conn'] ?? null;
        $usuarioId = (int) ($_SESSION['usuario_perfil_id'] ?? 0);
        if (!$conn instanceof mysqli || $usuarioId <= 0) return;
        if (($_SESSION['rol'] ?? '') === 'admin' || (int) ($_SESSION['es_prueba'] ?? 0) === 1) {
            metricas_servidor_asegurar_esquema($conn);
            $stmt = $conn->prepare('DELETE FROM servidor_en_linea WHERE usuario_id = ?');
            $stmt->bind_param('i', $usuarioId);
            $stmt->execute();
            $stmt->close();
            metricas_servidor_agendar_foto();
            return;
        }
        $ahora = time();
        $clave = $visible ? 'ms_latido_visible' : 'ms_latido';
        if (session_status() === PHP_SESSION_ACTIVE && ($ahora - (int) ($_SESSION[$clave] ?? 0)) < 60) {
            metricas_servidor_agendar_foto();
            return;
        }
        metricas_servidor_asegurar_esquema($conn);
        $v = $visible ? 1 : 0;
        $stmt = $conn->prepare("INSERT INTO servidor_en_linea (usuario_id, ultimo_latido, ultimo_visible)
            VALUES (?, NOW(), IF(? = 1, NOW(), NULL))
            ON DUPLICATE KEY UPDATE ultimo_latido = NOW(), ultimo_visible = IF(? = 1, NOW(), ultimo_visible)");
        $stmt->bind_param('iii', $usuarioId, $v, $v);
        $stmt->execute();
        $stmt->close();
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['ms_latido'] = $ahora;
            if ($visible) $_SESSION['ms_latido_visible'] = $ahora;
        }
        metricas_servidor_agendar_foto();
    } catch (Throwable $e) {
        // Silencioso a propósito.
    }
}

/** Si ya pasaron 5 min desde la última foto, la toma al terminar la petición. */
function metricas_servidor_agendar_foto(): void
{
    static $agendada = false;
    if ($agendada) return;
    $marca = rtrim(sys_get_temp_dir(), '/') . '/ra_metricas_servidor_foto';
    if (is_file($marca) && filemtime($marca) > time() - METRICAS_SERVIDOR_FOTO_SEG) return;
    // Quien gana el candado toma la foto; las demás peticiones siguen de largo.
    $fp = @fopen($marca, 'c');
    if (!$fp || !flock($fp, LOCK_EX | LOCK_NB)) return;
    clearstatcache(true, $marca);
    if (filemtime($marca) > time() - METRICAS_SERVIDOR_FOTO_SEG && filesize($marca) > 0) { flock($fp, LOCK_UN); fclose($fp); return; }
    ftruncate($fp, 0);
    fwrite($fp, (string) time());
    fflush($fp);
    $agendada = true;
    register_shutdown_function(static function () use ($fp) {
        // La respuesta ya se armó: se entrega primero y luego se mide.
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
        elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
        try {
            metricas_servidor_tomar_foto();
        } catch (Throwable $e) {
        }
        flock($fp, LOCK_UN);
        fclose($fp);
    });
}

function metricas_servidor_tomar_foto(): void
{
    $conn = $GLOBALS['conn'] ?? null;
    if (!$conn instanceof mysqli) return;
    metricas_servidor_asegurar_esquema($conn);
    $ventana = METRICAS_SERVIDOR_VENTANA_MIN;
    $fila = $conn->query("SELECT
            SUM(s.ultimo_latido >= NOW() - INTERVAL $ventana MINUTE) AS con_sesion,
            SUM(s.ultimo_visible IS NOT NULL AND s.ultimo_visible >= NOW() - INTERVAL $ventana MINUTE) AS activos
        FROM servidor_en_linea s
        JOIN usuarios_perfil u ON u.id = s.usuario_id
        WHERE u.rol <> 'admin' AND u.es_prueba = 0")->fetch_assoc();
    $conSesion = (int) ($fila['con_sesion'] ?? 0);
    $activos = (int) ($fila['activos'] ?? 0);

    // Visitantes totales (con y sin sesión) de la medición propia.
    $visitantes = null;
    $acciones = null;
    require_once __DIR__ . '/analitica.php';
    $sitio = analitica_sitio();
    $stmtV = $conn->prepare('SELECT COUNT(DISTINCT visitante), COUNT(*) FROM analitica_visitas WHERE sitio = ? AND creado_at >= NOW() - INTERVAL ? MINUTE');
    $stmtV->bind_param('ii', $sitio, $ventana);
    $stmtV->execute();
    $conteo = $stmtV->get_result()->fetch_row();
    $stmtV->close();
    if ($conteo) {
        $visitantes = (int) $conteo[0];
        $acciones = (int) $conteo[1];
    }

    $momento = date('Y-m-d H:i:00', intdiv(time(), METRICAS_SERVIDOR_FOTO_SEG) * METRICAS_SERVIDOR_FOTO_SEG);
    $stmt = $conn->prepare("INSERT IGNORE INTO servidor_concurrencia (momento, con_sesion, activos, visitantes, acciones) VALUES (?,?,?,?,?)");
    $stmt->bind_param('siiii', $momento, $conSesion, $activos, $visitantes, $acciones);
    $stmt->execute();
    $stmt->close();
}

/**
 * Resumen para el tablero entre dos fechas (Y-m-d, inclusive).
 * Devuelve pico, picos por día y promedio de picos por hora del día.
 */
function metricas_servidor_resumen(mysqli $conn, string $desde, string $hasta): array
{
    metricas_servidor_asegurar_esquema($conn);
    $ini = $desde . ' 00:00:00';
    $fin = $hasta . ' 23:59:59';
    $res = ['pico' => null, 'dias' => [], 'horas' => array_fill(0, 24, null), 'fotos' => 0, 'desde_registro' => null, 'ahora' => null];

    $stmt = $conn->prepare("SELECT momento, con_sesion, activos, visitantes FROM servidor_concurrencia
        WHERE momento BETWEEN ? AND ? ORDER BY con_sesion DESC, momento DESC LIMIT 1");
    $stmt->bind_param('ss', $ini, $fin);
    $stmt->execute();
    $res['pico'] = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();

    $stmt = $conn->prepare("SELECT DATE(momento) AS dia, MAX(con_sesion) AS pico, MAX(activos) AS pico_activos,
            MAX(visitantes) AS pico_visitantes, COUNT(*) AS fotos
        FROM servidor_concurrencia WHERE momento BETWEEN ? AND ? GROUP BY DATE(momento) ORDER BY dia");
    $stmt->bind_param('ss', $ini, $fin);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $d) {
        $res['dias'][$d['dia']] = $d;
        $res['fotos'] += (int) $d['fotos'];
    }
    $stmt->close();

    // Hora del día: pico de cada hora (por día) y luego su promedio y máximo.
    $stmt = $conn->prepare("SELECT h, AVG(pico) AS promedio, MAX(pico) AS maximo FROM (
            SELECT DATE(momento) AS dia, HOUR(momento) AS h, MAX(con_sesion) AS pico
            FROM servidor_concurrencia WHERE momento BETWEEN ? AND ? GROUP BY DATE(momento), HOUR(momento)
        ) t GROUP BY h");
    $stmt->bind_param('ss', $ini, $fin);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $h) {
        $res['horas'][(int) $h['h']] = ['promedio' => (float) $h['promedio'], 'maximo' => (int) $h['maximo']];
    }
    $stmt->close();

    $res['desde_registro'] = $conn->query("SELECT MIN(momento) FROM servidor_concurrencia")->fetch_row()[0] ?? null;
    $ventana = METRICAS_SERVIDOR_VENTANA_MIN;
    $res['ahora'] = $conn->query("SELECT SUM(s.ultimo_latido >= NOW() - INTERVAL $ventana MINUTE) AS con_sesion,
        SUM(s.ultimo_visible IS NOT NULL AND s.ultimo_visible >= NOW() - INTERVAL $ventana MINUTE) AS activos
        FROM servidor_en_linea s JOIN usuarios_perfil u ON u.id = s.usuario_id
        WHERE u.rol <> 'admin' AND u.es_prueba = 0")->fetch_assoc();
    return $res;
}
