<?php
// Métricas propias de la plataforma (panel/admin/metricas.php).
//
// Matomo mide el TRÁFICO (visitas, de dónde llegan, dispositivos); aquí se
// mide el NEGOCIO con datos que Matomo no conoce: registros, compras, avance
// en cursos, constancia y uso de Mi Proceso. Siempre se excluyen las cuentas
// de admin y las marcadas como de prueba (usuarios_perfil.es_prueba).
//
// Dos datos nuevos que se empiezan a guardar con esto:
//  - usuarios_perfil.registro_origen / registro_utm: desde qué landing (y con
//    qué utm_source/utm_campaign) llegó la persona cuando creó su cuenta.
//  - usuario_actividad_diaria: un renglón por usuario y día en que entró
//    (se escribe UNA vez por día por sesión), para medir quién vuelve.

const METRICAS_FILTRO_USUARIO = "u.rol <> 'admin' AND u.es_prueba = 0";

function metricas_asegurar_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;
    $listo = true;
    $columnas = [
        'registro_origen' => "ALTER TABLE usuarios_perfil ADD COLUMN registro_origen VARCHAR(190) NULL DEFAULT NULL AFTER ultimo_login",
        'registro_utm' => "ALTER TABLE usuarios_perfil ADD COLUMN registro_utm VARCHAR(190) NULL DEFAULT NULL AFTER registro_origen",
    ];
    foreach ($columnas as $columna => $sql) {
        $stmt = $conn->prepare("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios_perfil' AND COLUMN_NAME = ?");
        $stmt->bind_param('s', $columna);
        $stmt->execute();
        $existe = (bool) $stmt->get_result()->fetch_row();
        $stmt->close();
        if (!$existe) $conn->query($sql);
    }
    $conn->query(
        "CREATE TABLE IF NOT EXISTS usuario_actividad_diaria (
            usuario_id INT UNSIGNED NOT NULL,
            fecha DATE NOT NULL,
            PRIMARY KEY (usuario_id, fecha),
            KEY idx_actividad_fecha (fecha),
            CONSTRAINT fk_actividad_diaria_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

/** Anota que el usuario de la sesión entró hoy. Barato: solo una escritura por día por sesión. */
function metricas_registrar_actividad(mysqli $conn): void
{
    if (empty($_SESSION['usuario_perfil_id'])) return;
    if (($_SESSION['rol'] ?? '') === 'admin' || (int) ($_SESSION['es_prueba'] ?? 0) === 1) return;
    $hoy = date('Y-m-d');
    if (($_SESSION['ra_actividad_dia'] ?? '') === $hoy) return;
    $_SESSION['ra_actividad_dia'] = $hoy;
    try {
        metricas_asegurar_esquema($conn);
        $uid = (int) $_SESSION['usuario_perfil_id'];
        $stmt = $conn->prepare('INSERT IGNORE INTO usuario_actividad_diaria (usuario_id, fecha) VALUES (?, ?)');
        $stmt->bind_param('is', $uid, $hoy);
        $stmt->execute();
        $stmt->close();
    } catch (Throwable $e) {
        // Las métricas nunca deben romper una página.
    }
}

/** content/landing.php: recuerda la última landing que vio un visitante sin sesión (y sus UTM). */
function metricas_recordar_landing(string $slug): void
{
    if ($slug === '' || !empty($_SESSION['usuario_perfil_id'])) return;
    $_SESSION['ra_origen_landing'] = mb_substr($slug, 0, 160);
    metricas_recordar_utm();
}

/** Cualquier página (content/head.php): guarda utm_source / utm_campaign de un visitante sin sesión. */
function metricas_recordar_utm(): void
{
    if (!empty($_SESSION['usuario_perfil_id']) || empty($_GET['utm_source'])) return;
    $utm = trim(implode(' / ', array_filter([
        trim((string) ($_GET['utm_source'] ?? '')),
        trim((string) ($_GET['utm_campaign'] ?? '')),
    ])));
    if ($utm !== '') $_SESSION['ra_origen_utm'] = mb_substr($utm, 0, 190);
}

/** Al crear una cuenta: guarda desde qué landing llegó (por ?volver= o por la última landing vista). */
function metricas_guardar_origen_registro(mysqli $conn, int $usuarioId, string $volver = ''): void
{
    try {
        metricas_asegurar_esquema($conn);
        $slug = '';
        $query = (string) parse_url($volver, PHP_URL_QUERY);
        if ($query !== '') {
            parse_str($query, $params);
            if (($params['action'] ?? '') === 'landing' && !empty($params['slug'])) $slug = (string) $params['slug'];
        }
        if ($slug === '') $slug = (string) ($_SESSION['ra_origen_landing'] ?? '');
        $origen = $slug !== '' ? mb_substr('landing:' . $slug, 0, 190) : null;
        $utm = isset($_SESSION['ra_origen_utm']) ? (string) $_SESSION['ra_origen_utm'] : null;
        $stmt = $conn->prepare('UPDATE usuarios_perfil SET registro_origen = ?, registro_utm = ? WHERE id = ?');
        $stmt->bind_param('ssi', $origen, $utm, $usuarioId);
        $stmt->execute();
        $stmt->close();
    } catch (Throwable $e) {
        // Igual que la actividad: nunca debe impedir un registro.
    }
}

// ---------------------------------------------------------------------
// Consultas del tablero. $desde/$hasta son fechas Y-m-d (inclusive).
// ---------------------------------------------------------------------

function metricas_valor(mysqli $conn, string $sql, string $tipos = '', array $params = []): float
{
    $stmt = $conn->prepare($sql);
    if ($tipos !== '') $stmt->bind_param($tipos, ...$params);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_row();
    $stmt->close();
    return (float) ($fila[0] ?? 0);
}

function metricas_filas(mysqli $conn, string $sql, string $tipos = '', array $params = []): array
{
    $stmt = $conn->prepare($sql);
    if ($tipos !== '') $stmt->bind_param($tipos, ...$params);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $filas;
}

/** Números grandes del periodo. */
function metricas_resumen(mysqli $conn, string $desde, string $hasta): array
{
    $f = METRICAS_FILTRO_USUARIO;
    $rango = [$desde, $hasta];
    return [
        'registros' => (int) metricas_valor($conn, "SELECT COUNT(*) FROM usuarios_perfil u WHERE $f AND DATE(u.created_at) BETWEEN ? AND ?", 'ss', $rango),
        'activos' => (int) metricas_valor($conn, "SELECT COUNT(DISTINCT a.usuario_id) FROM usuario_actividad_diaria a JOIN usuarios_perfil u ON u.id = a.usuario_id WHERE $f AND a.fecha BETWEEN ? AND ?", 'ss', $rango),
        'ventas' => (int) metricas_valor($conn, "SELECT COUNT(*) FROM pagos p JOIN usuarios_perfil u ON u.id = p.usuario_id WHERE $f AND p.estado = 'confirmado' AND p.modo = 'live' AND DATE(p.fecha_pago) BETWEEN ? AND ?", 'ss', $rango),
        'ingresos' => metricas_valor($conn, "SELECT COALESCE(SUM(p.monto), 0) FROM pagos p JOIN usuarios_perfil u ON u.id = p.usuario_id WHERE $f AND p.estado = 'confirmado' AND p.modo = 'live' AND DATE(p.fecha_pago) BETWEEN ? AND ?", 'ss', $rango),
        'compradores_nuevos' => (int) metricas_valor($conn,
            "SELECT COUNT(*) FROM (
                SELECT p.usuario_id, MIN(p.fecha_pago) primera FROM pagos p JOIN usuarios_perfil u ON u.id = p.usuario_id
                WHERE $f AND p.estado = 'confirmado' AND p.modo = 'live' GROUP BY p.usuario_id
             ) x WHERE DATE(x.primera) BETWEEN ? AND ?", 'ss', $rango),
    ];
}

/** Registros por día del periodo (para la gráfica). */
function metricas_registros_por_dia(mysqli $conn, string $desde, string $hasta): array
{
    $f = METRICAS_FILTRO_USUARIO;
    $filas = metricas_filas($conn, "SELECT DATE(u.created_at) dia, COUNT(*) n FROM usuarios_perfil u WHERE $f AND DATE(u.created_at) BETWEEN ? AND ? GROUP BY dia", 'ss', [$desde, $hasta]);
    $mapa = array_column($filas, 'n', 'dia');
    $dias = [];
    for ($d = new DateTime($desde), $fin = new DateTime($hasta); $d <= $fin; $d->modify('+1 day')) {
        $dias[$d->format('Y-m-d')] = (int) ($mapa[$d->format('Y-m-d')] ?? 0);
    }
    return $dias;
}

/**
 * Ventas por landing: registros que llegaron por cada landing y compras del
 * contenido que vende (curso/evento/producto) dentro del periodo.
 */
function metricas_landings(mysqli $conn, string $desde, string $hasta): array
{
    $f = METRICAS_FILTRO_USUARIO;
    $landings = metricas_filas($conn, "SELECT id, titulo, titulo_interno, slug, item_tipo, item_id, activo FROM landing_pages ORDER BY activo DESC, id DESC");
    $columnaItem = ['curso' => 'curso_id', 'evento' => 'evento_id', 'producto' => 'producto_id'];
    foreach ($landings as &$l) {
        $origen = 'landing:' . $l['slug'];
        $l['registros'] = (int) metricas_valor($conn, "SELECT COUNT(*) FROM usuarios_perfil u WHERE $f AND u.registro_origen = ? AND DATE(u.created_at) BETWEEN ? AND ?", 'sss', [$origen, $desde, $hasta]);
        $l['ventas'] = 0;
        $l['ingresos'] = 0.0;
        $l['ventas_desde_landing'] = 0;
        $col = $columnaItem[$l['item_tipo'] ?? ''] ?? null;
        if ($col && (int) $l['item_id'] > 0) {
            $fila = metricas_filas($conn,
                "SELECT COUNT(*) n, COALESCE(SUM(p.monto), 0) total, SUM(u.registro_origen = ?) desde_landing
                 FROM pagos p JOIN usuarios_perfil u ON u.id = p.usuario_id
                 WHERE $f AND p.estado = 'confirmado' AND p.modo = 'live' AND p.$col = ? AND DATE(p.fecha_pago) BETWEEN ? AND ?",
                'siss', [$origen, (int) $l['item_id'], $desde, $hasta])[0] ?? [];
            $l['ventas'] = (int) ($fila['n'] ?? 0);
            $l['ingresos'] = (float) ($fila['total'] ?? 0);
            $l['ventas_desde_landing'] = (int) ($fila['desde_landing'] ?? 0);
        }
    }
    unset($l);
    return $landings;
}

/**
 * Avance en cursos (acumulado, no depende del periodo): quién empezó, quién
 * terminó y en qué lección se queda la gente que no terminó.
 */
function metricas_cursos(mysqli $conn): array
{
    $f = METRICAS_FILTRO_USUARIO;
    $cursos = metricas_filas($conn, "SELECT id, titulo FROM cursos WHERE activo = 1 ORDER BY titulo");
    $resultado = [];
    foreach ($cursos as $c) {
        $cid = (int) $c['id'];
        $lecciones = metricas_filas($conn, "SELECT id, titulo FROM lecciones WHERE curso_id = ? AND estado_publicacion = 'publicado' ORDER BY orden, id", 'i', [$cid]);
        if (!$lecciones) continue;
        $ids = array_map('intval', array_column($lecciones, 'id'));
        $filas = metricas_filas($conn,
            "SELECT pr.usuario_id, pr.leccion_id, pr.completado FROM progreso pr JOIN usuarios_perfil u ON u.id = pr.usuario_id
             WHERE $f AND pr.curso_id = ?", 'i', [$cid]);
        $porUsuario = [];
        foreach ($filas as $p) {
            $porUsuario[(int) $p['usuario_id']] ??= [];
            if ((int) $p['completado'] === 1) $porUsuario[(int) $p['usuario_id']][(int) $p['leccion_id']] = true;
        }
        $empezaron = count($porUsuario);
        $terminaron = 0;
        $sumaAvance = 0.0;
        $seQuedan = array_fill_keys($ids, 0);
        foreach ($porUsuario as $completadas) {
            $hechas = count(array_intersect_key($completadas, array_flip($ids)));
            $sumaAvance += $hechas / count($ids);
            if ($hechas >= count($ids)) { $terminaron++; continue; }
            // Primera lección (en orden) que aún no completa: ahí se quedó.
            foreach ($ids as $lid) {
                if (empty($completadas[$lid])) { $seQuedan[$lid]++; break; }
            }
        }
        arsort($seQuedan);
        $topId = (int) array_key_first($seQuedan);
        $titulos = array_column($lecciones, 'titulo', 'id');
        $resultado[] = [
            'id' => $cid,
            'titulo' => $c['titulo'],
            'lecciones' => count($ids),
            'empezaron' => $empezaron,
            'terminaron' => $terminaron,
            'avance_promedio' => $empezaron ? $sumaAvance / $empezaron : 0,
            'se_quedan_leccion' => $empezaron > $terminaron && $seQuedan[$topId] > 0 ? $titulos[$topId] : null,
            'se_quedan_n' => $seQuedan[$topId] ?? 0,
            'se_quedan_pos' => array_search($topId, $ids, true) + 1,
        ];
    }
    usort($resultado, static fn($a, $b) => $b['empezaron'] <=> $a['empezaron']);
    return $resultado;
}

/** Constancia: activos recientes y cohortes semanales (quién vuelve tras registrarse). */
function metricas_constancia(mysqli $conn): array
{
    $f = METRICAS_FILTRO_USUARIO;
    $activos = [];
    foreach ([1, 7, 30] as $dias) {
        $activos[$dias] = (int) metricas_valor($conn,
            "SELECT COUNT(DISTINCT a.usuario_id) FROM usuario_actividad_diaria a JOIN usuarios_perfil u ON u.id = a.usuario_id
             WHERE $f AND a.fecha > DATE_SUB(CURDATE(), INTERVAL ? DAY)", 'i', [$dias]);
    }
    $inicioDatos = metricas_valor($conn, "SELECT UNIX_TIMESTAMP(MIN(fecha)) FROM usuario_actividad_diaria");

    // Cohortes: personas registradas cada semana (lunes) de las últimas 8, y
    // qué % volvió a entrar 1, 2 y 4 semanas después.
    $cohortes = [];
    $lunes = new DateTime('monday this week');
    for ($i = 8; $i >= 1; $i--) {
        $inicio = (clone $lunes)->modify("-$i week");
        $fin = (clone $inicio)->modify('+6 days');
        $usuarios = array_map('intval', array_column(metricas_filas($conn,
            "SELECT u.id FROM usuarios_perfil u WHERE $f AND DATE(u.created_at) BETWEEN ? AND ?", 'ss',
            [$inicio->format('Y-m-d'), $fin->format('Y-m-d')]), 'id'));
        $fila = ['semana' => $inicio->format('Y-m-d'), 'registros' => count($usuarios), 'vuelta' => []];
        foreach ([1, 2, 4] as $semana) {
            $sIni = (clone $inicio)->modify("+$semana week");
            $sFin = (clone $sIni)->modify('+6 days');
            if ($sIni > new DateTime('today') || !$usuarios) { $fila['vuelta'][$semana] = null; continue; }
            $lista = implode(',', $usuarios);
            $volvieron = (int) metricas_valor($conn,
                "SELECT COUNT(DISTINCT usuario_id) FROM usuario_actividad_diaria WHERE usuario_id IN ($lista) AND fecha BETWEEN ? AND ?", 'ss',
                [$sIni->format('Y-m-d'), $sFin->format('Y-m-d')]);
            $fila['vuelta'][$semana] = $volvieron / count($usuarios);
        }
        $cohortes[] = $fila;
    }
    return ['activos' => $activos, 'cohortes' => $cohortes, 'inicio_datos' => $inicioDatos ? (int) $inicioDatos : null];
}

/** Uso de Mi Proceso, instrumentos y wizards en el periodo. */
function metricas_mi_proceso(mysqli $conn, string $desde, string $hasta): array
{
    $f = METRICAS_FILTRO_USUARIO;
    $rango = [$desde, $hasta];
    $tabla = static fn(string $t) => (bool) metricas_valor($conn, "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?", 's', [$t]);
    $r = ['personas_con_cambios' => 0, 'cambios_nuevos' => 0, 'acciones_nuevas' => 0, 'acciones_realizadas' => 0, 'acciones_efectivas' => 0, 'acciones_evaluadas' => 0, 'instrumentos' => 0, 'wizards' => 0];
    if ($tabla('usuario_wizard_procesos')) {
        $r['personas_con_cambios'] = (int) metricas_valor($conn, "SELECT COUNT(DISTINCT p.usuario_id) FROM usuario_wizard_procesos p JOIN usuarios_perfil u ON u.id = p.usuario_id WHERE $f");
        $r['cambios_nuevos'] = (int) metricas_valor($conn, "SELECT COUNT(*) FROM usuario_wizard_procesos p JOIN usuarios_perfil u ON u.id = p.usuario_id WHERE $f AND DATE(p.created_at) BETWEEN ? AND ?", 'ss', $rango);
    }
    if ($tabla('usuario_wizard_acciones')) {
        $base = "FROM usuario_wizard_acciones a JOIN usuario_wizard_procesos p ON p.id = a.proceso_id JOIN usuarios_perfil u ON u.id = p.usuario_id WHERE $f";
        $r['acciones_nuevas'] = (int) metricas_valor($conn, "SELECT COUNT(*) $base AND DATE(a.created_at) BETWEEN ? AND ?", 'ss', $rango);
        $r['acciones_realizadas'] = (int) metricas_valor($conn, "SELECT COUNT(*) $base AND a.estado = 'realizada' AND DATE(COALESCE(a.completada_at, a.updated_at)) BETWEEN ? AND ?", 'ss', $rango);
        $r['acciones_evaluadas'] = (int) metricas_valor($conn, "SELECT COUNT(*) $base AND a.efectividad <> 'sin_evaluar' AND DATE(a.updated_at) BETWEEN ? AND ?", 'ss', $rango);
        $r['acciones_efectivas'] = (int) metricas_valor($conn, "SELECT COUNT(*) $base AND a.efectividad = 'efectiva' AND DATE(a.updated_at) BETWEEN ? AND ?", 'ss', $rango);
    }
    if ($tabla('leccion_instrumento_estado')) {
        $r['instrumentos'] = (int) metricas_valor($conn, "SELECT COUNT(*) FROM leccion_instrumento_estado e JOIN usuarios_perfil u ON u.id = e.usuario_id WHERE $f AND DATE(e.completado_at) BETWEEN ? AND ?", 'ss', $rango);
    }
    if ($tabla('quiz_dinamico_sesiones')) {
        $r['wizards'] = (int) metricas_valor($conn, "SELECT COUNT(*) FROM quiz_dinamico_sesiones s JOIN usuarios_perfil u ON u.id = s.usuario_id WHERE $f AND s.es_preview = 0 AND s.estado = 'completada' AND DATE(s.completada_at) BETWEEN ? AND ?", 'ss', $rango);
    }
    return $r;
}

/** Registros del periodo agrupados por utm_source (whatsapp, facebook, enlace…) y por contenido compartido. */
function metricas_registros_por_fuente(mysqli $conn, string $desde, string $hasta): array
{
    $f = METRICAS_FILTRO_USUARIO;
    return metricas_filas($conn,
        "SELECT COALESCE(NULLIF(TRIM(SUBSTRING_INDEX(u.registro_utm, '/', 1)), ''), '') fuente,
                COALESCE(NULLIF(TRIM(SUBSTRING(u.registro_utm, LOCATE('/', u.registro_utm) + 1)), ''), '') campana,
                COUNT(*) n
         FROM usuarios_perfil u
         WHERE $f AND u.registro_utm IS NOT NULL AND u.registro_utm <> '' AND DATE(u.created_at) BETWEEN ? AND ?
         GROUP BY fuente, campana ORDER BY n DESC LIMIT 20", 'ss', [$desde, $hasta]);
}
