<?php
/**
 * Red de mercadeo sobre el programa de comisiones (backend/comisiones.php).
 *
 * Plan unilevel de 3 niveles:
 *   nivel 1 = la venta directa (el % de siempre: específico del contenido o
 *             el general), del promotor atribuido por enlace o, si el comprador
 *             ya tiene patrocinador, de ese patrocinador («cliente permanente»).
 *   nivel 2 = nivel2_pct del monto, para el patrocinador de ese promotor.
 *   nivel 3 = nivel3_pct, para el patrocinador del patrocinador.
 * Cada nivel solo se paga si el RANGO de quien lo cobra lo desbloquea
 * (comision_rangos.niveles). Sin compra obligatoria: todo sale de ventas
 * reales a clientes.
 *
 * Rango vigente = el mejor entre el mes en curso y el mes anterior cerrado,
 * o el «rango mínimo» que el admin le asigne a la persona. Se mide con
 * VENTAS REALES: comisiones de nivel 1 con el pago ya confirmado (pendiente,
 * disponible, solicitada, pagada) y comprador que no es cuenta de prueba.
 *
 * Patrocinio (red_patrocinios): una fila por persona con su patrocinador.
 *   - enlace: se registró con la cookie de referencia de un promotor.
 *   - correo: la líder la sumó escribiendo su correo EXACTO (solo si aún no
 *             tenía patrocinador; sin búsqueda parcial para no «robar» gente).
 *   - admin:  asignada o corregida por un administrador.
 * Todo cambio queda en red_patrocinios_historial.
 */

const RED_NIVELES_MAX = 3;
const RED_ESTADOS_REALES = "'pendiente','disponible','solicitada','pagada'";
const RED_SUMAS_POR_DIA = 20;

function red_asegurar_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;
    $listo = true;
    comisiones_asegurar_esquema($conn); // comision_config/comisiones deben existir antes de los ALTER
    $sql = [
        "CREATE TABLE IF NOT EXISTS red_patrocinios (usuario_id INT UNSIGNED NOT NULL PRIMARY KEY, patrocinador_id INT UNSIGNED NOT NULL, origen ENUM('enlace','correo','admin') NOT NULL DEFAULT 'enlace', asignado_por INT UNSIGNED NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, KEY idx_red_patrocinador (patrocinador_id), CONSTRAINT fk_red_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil(id) ON DELETE CASCADE, CONSTRAINT fk_red_patrocinador FOREIGN KEY (patrocinador_id) REFERENCES usuarios_perfil(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS red_patrocinios_historial (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, usuario_id INT UNSIGNED NOT NULL, anterior_id INT UNSIGNED NULL, nuevo_id INT UNSIGNED NULL, origen ENUM('enlace','correo','admin') NOT NULL, hecho_por INT UNSIGNED NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_red_hist_usuario (usuario_id), KEY idx_red_hist_hecho (hecho_por,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS comision_rangos (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, nombre VARCHAR(60) NOT NULL, orden SMALLINT NOT NULL DEFAULT 0, min_ventas_personales DECIMAL(12,2) NOT NULL DEFAULT 0, min_ventas_grupo DECIMAL(12,2) NOT NULL DEFAULT 0, min_directos_activos SMALLINT UNSIGNED NOT NULL DEFAULT 0, niveles TINYINT UNSIGNED NOT NULL DEFAULT 1, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "ALTER TABLE comision_config ADD COLUMN IF NOT EXISTS red_activa TINYINT(1) NOT NULL DEFAULT 1",
        "ALTER TABLE comision_config ADD COLUMN IF NOT EXISTS nivel2_pct DECIMAL(5,2) NOT NULL DEFAULT 5.00",
        "ALTER TABLE comision_config ADD COLUMN IF NOT EXISTS nivel3_pct DECIMAL(5,2) NOT NULL DEFAULT 3.00",
        "ALTER TABLE comision_config ADD COLUMN IF NOT EXISTS cliente_permanente TINYINT(1) NOT NULL DEFAULT 1",
        "ALTER TABLE comision_promotores ADD COLUMN IF NOT EXISTS rango_minimo_id INT UNSIGNED NULL",
        "ALTER TABLE comisiones ADD COLUMN IF NOT EXISTS nivel TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER promotor_id",
        "ALTER TABLE comisiones ADD COLUMN IF NOT EXISTS origen_promotor_id INT UNSIGNED NULL AFTER nivel",
        // Llaves únicas de una fila por pago/suscripción + nivel (+ papel en el
        // reparto + cobro): las crea red11_asegurar_esquema (red_relaciones.php).
    ];
    foreach ($sql as $consulta) {
        if (!$conn->query($consulta)) throw new RuntimeException('No se pudo preparar la red de mercadeo: ' . $conn->error);
    }
    if (!(int) $conn->query('SELECT COUNT(*) FROM comision_rangos')->fetch_row()[0]) {
        $conn->query("INSERT INTO comision_rangos (nombre,orden,min_ventas_personales,min_ventas_grupo,min_directos_activos,niveles) VALUES
            ('Promotor',1,0,0,0,1),('Bronce',2,1000,0,2,2),('Plata',3,1500,10000,3,3),('Oro',4,2000,30000,5,3),('Diamante',5,3000,100000,8,3)");
    }
}

/* ───────────── Patrocinio ───────────── */

function red_patrocinador_id(mysqli $conn, int $usuarioId, bool $refrescar = false): ?int
{
    static $cache = [];
    if ($refrescar) $cache = [];
    if (!array_key_exists($usuarioId, $cache)) {
        red_asegurar_esquema($conn);
        $s = $conn->prepare('SELECT patrocinador_id FROM red_patrocinios WHERE usuario_id=?');
        $s->bind_param('i', $usuarioId);
        $s->execute();
        $cache[$usuarioId] = ($f = $s->get_result()->fetch_row()) ? (int) $f[0] : null;
        $s->close();
    }
    return $cache[$usuarioId];
}

/** ¿$posibleAncestro está arriba de $usuarioId (o es él mismo)? Evita ciclos en el árbol. */
function red_es_ancestro(mysqli $conn, int $posibleAncestro, int $usuarioId): bool
{
    $actual = $usuarioId;
    for ($i = 0; $i < 200 && $actual; $i++) {
        if ($actual === $posibleAncestro) return true;
        $actual = red_patrocinador_id($conn, $actual);
    }
    return false;
}

/** Asigna, cambia o quita (null) el patrocinador, con historial. Lanza RuntimeException si no procede. */
function red_asignar(mysqli $conn, int $usuarioId, ?int $patrocinadorId, string $origen, ?int $hechoPor): void
{
    red_asegurar_esquema($conn);
    $anterior = red_patrocinador_id($conn, $usuarioId, true);
    if ($anterior === $patrocinadorId) return;
    if ($patrocinadorId !== null) {
        if ($patrocinadorId === $usuarioId) throw new RuntimeException('Una persona no puede ser su propio patrocinador(a).');
        if (red_es_ancestro($conn, $usuarioId, $patrocinadorId)) throw new RuntimeException('No se puede: esa persona está debajo de ella en la red (se formaría un círculo).');
        $s = $conn->prepare('INSERT INTO red_patrocinios (usuario_id,patrocinador_id,origen,asignado_por) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE patrocinador_id=VALUES(patrocinador_id),origen=VALUES(origen),asignado_por=VALUES(asignado_por)');
        $s->bind_param('iisi', $usuarioId, $patrocinadorId, $origen, $hechoPor);
    } else {
        $s = $conn->prepare('DELETE FROM red_patrocinios WHERE usuario_id=?');
        $s->bind_param('i', $usuarioId);
    }
    $s->execute();
    $s->close();
    $s = $conn->prepare('INSERT INTO red_patrocinios_historial (usuario_id,anterior_id,nuevo_id,origen,hecho_por) VALUES (?,?,?,?,?)');
    $s->bind_param('iiisi', $usuarioId, $anterior, $patrocinadorId, $origen, $hechoPor);
    $s->execute();
    $s->close();
    red_patrocinador_id($conn, $usuarioId, true);
}

/**
 * Registro con enlace: si la persona se registró hace poco (≤ 2 días) con la
 * cookie de referencia vigente y aún no tiene patrocinador, queda en la red de
 * ese promotor. Se llama en index.php y panel/dashboard.php (una vez por
 * sesión) para cubrir registro con correo y con Google sin tocar auth.
 */
function red_asignar_desde_cookie(mysqli $conn, int $usuarioId): void
{
    if (($_SESSION['red_cookie_revisada'] ?? 0) === $usuarioId) return;
    $_SESSION['red_cookie_revisada'] = $usuarioId;
    try {
        comisiones_asegurar_esquema($conn);
        // v1.1: el registro con enlace deja el ORIGEN comercial (siempre se
        // registra); con relaciones_v11 encendido ya no mete a nadie a la red
        // (eso solo pasa aceptando una invitación).
        red11_origen_desde_cookie($conn, $usuarioId);
        if (red11_flag($conn, 'relaciones_v11')) return;
        $codigo = comisiones_ref_cookie_codigo();
        if ($codigo === null || red_patrocinador_id($conn, $usuarioId) !== null) return;
        $s = $conn->prepare("SELECT p.usuario_id, u.created_at >= NOW() - INTERVAL 2 DAY nuevo FROM comision_promotores p JOIN comision_config c ON c.id=1 JOIN usuarios_perfil u ON u.id=? WHERE p.codigo=? AND p.estado='activo' AND c.activo=1 AND c.red_activa=1");
        $s->bind_param('is', $usuarioId, $codigo);
        $s->execute();
        $f = $s->get_result()->fetch_assoc();
        $s->close();
        if (!$f || !(int) $f['nuevo'] || (int) $f['usuario_id'] === $usuarioId) return;
        red_asignar($conn, $usuarioId, (int) $f['usuario_id'], 'enlace', null);
        $nombre = red_nombre_usuario($conn, $usuarioId);
        if (function_exists('notificacion_crear')) {
            notificacion_crear((int) $f['usuario_id'], 'aviso_admin', 'Nueva persona en tu equipo', $nombre . ' se registró con tu enlace y ya forma parte de tu red.', BASE_URL . '/panel/dashboard.php?action=comisiones#comisionesRed');
        }
    } catch (Throwable $e) {
        error_log('red_asignar_desde_cookie: ' . $e->getMessage());
    }
}

/** La líder suma a alguien escribiendo su correo EXACTO. Devuelve el nombre de la persona. */
function red_sumar_por_correo(mysqli $conn, int $patrocinadorId, string $correo): string
{
    red_asegurar_esquema($conn);
    $cfg = comisiones_config($conn);
    if (!(int) $cfg['activo'] || !(int) $cfg['red_activa']) throw new RuntimeException('La red no está activa por ahora.');
    // v1.1: ya no se suma directo; se envía una invitación que la persona acepta.
    if (red11_flag($conn, 'relaciones_v11')) return red11_invitar_por_correo($conn, $patrocinadorId, $correo);
    $correo = mb_strtolower(trim($correo));
    if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Escribe el correo completo con el que se registró la persona.');
    $s = $conn->prepare("SELECT COUNT(*) FROM red_patrocinios_historial WHERE hecho_por=? AND origen='correo' AND created_at >= NOW() - INTERVAL 1 DAY");
    $s->bind_param('i', $patrocinadorId);
    $s->execute();
    $hoy = (int) $s->get_result()->fetch_row()[0];
    $s->close();
    if ($hoy >= RED_SUMAS_POR_DIA) throw new RuntimeException('Llegaste al máximo de ' . RED_SUMAS_POR_DIA . ' personas sumadas por correo en 24 horas. Intenta mañana o escríbenos.');
    $s = $conn->prepare('SELECT id, rol, activo FROM usuarios_perfil WHERE LOWER(email_cache)=? LIMIT 1');
    $s->bind_param('s', $correo);
    $s->execute();
    $u = $s->get_result()->fetch_assoc();
    $s->close();
    if (!$u || !(int) $u['activo']) throw new RuntimeException('No hay una cuenta activa con ese correo. Pídele que se registre con tu enlace de invitación.');
    $id = (int) $u['id'];
    if ($id === $patrocinadorId) throw new RuntimeException('Ese es tu propio correo.');
    if ($u['rol'] === 'admin' && !red3_on($conn)) throw new RuntimeException('Esa cuenta no puede sumarse a una red.');
    $actual = red_patrocinador_id($conn, $id, true);
    if ($actual === $patrocinadorId) throw new RuntimeException('Esa persona ya está en tu equipo.');
    if ($actual !== null) throw new RuntimeException('Esa persona ya pertenece a otro equipo. Si crees que es un error, escríbenos y lo revisamos.');
    red_asignar($conn, $id, $patrocinadorId, 'correo', $patrocinadorId);
    $nombreLider = red_nombre_usuario($conn, $patrocinadorId);
    if (function_exists('notificacion_crear')) {
        notificacion_crear($id, 'aviso_admin', 'Te sumaron a un equipo', $nombreLider . ' te registró como parte de su equipo en Arjuna. Si no la conoces o no es correcto, escríbenos y lo corregimos.', BASE_URL . '/panel/dashboard.php?action=comisiones#comisionesRed');
    }
    return red_nombre_usuario($conn, $id);
}

function red_nombre_usuario(mysqli $conn, int $usuarioId): string
{
    $s = $conn->prepare('SELECT username_cache FROM usuarios_perfil WHERE id=?');
    $s->bind_param('i', $usuarioId);
    $s->execute();
    $n = (string) ($s->get_result()->fetch_row()[0] ?? '');
    $s->close();
    return $n !== '' ? $n : 'Usuario #' . $usuarioId;
}

/** Correo, usuario o código de promotor → id de usuario (para el admin). */
function red_resolver_usuario(mysqli $conn, string $texto): ?int
{
    $texto = trim($texto);
    if ($texto === '') return null;
    $s = $conn->prepare('SELECT u.id FROM usuarios_perfil u LEFT JOIN comision_promotores p ON p.usuario_id=u.id WHERE LOWER(u.email_cache)=LOWER(?) OR u.username_cache=? OR p.codigo=UPPER(?) ORDER BY u.id LIMIT 1');
    $s->bind_param('sss', $texto, $texto, $texto);
    $s->execute();
    $id = $s->get_result()->fetch_row()[0] ?? null;
    $s->close();
    return $id !== null ? (int) $id : null;
}

/* ───────────── Árbol y métricas ───────────── */

/** Descendientes por nivel: [1 => [ids], 2 => [ids], 3 => [ids]]. */
function red_descendientes(mysqli $conn, int $usuarioId, int $niveles = RED_NIVELES_MAX): array
{
    red_asegurar_esquema($conn);
    $res = [];
    $padres = [$usuarioId];
    for ($n = 1; $n <= $niveles && $padres; $n++) {
        $lista = implode(',', array_map('intval', $padres));
        $hijos = array_map(fn($f) => (int) $f[0], $conn->query("SELECT usuario_id FROM red_patrocinios WHERE patrocinador_id IN ($lista)")->fetch_all());
        $hijos = array_values(array_diff($hijos, [$usuarioId]));
        if (!$hijos) break;
        $res[$n] = $hijos;
        $padres = $hijos;
    }
    return $res;
}

/** Ventas personales reales (monto y número) por usuario en [desde, hasta). */
function red_ventas_personales(mysqli $conn, array $usuarioIds, string $desde, string $hasta): array
{
    $usuarioIds = array_values(array_unique(array_filter(array_map('intval', $usuarioIds))));
    if (!$usuarioIds) return [];
    $lista = implode(',', $usuarioIds);
    $s = $conn->prepare("SELECT p.usuario_id, COALESCE(SUM(c.monto_base),0) total, COUNT(CASE WHEN c.movimiento='comision' THEN 1 END) n FROM comisiones c JOIN comision_promotores p ON p.id=c.promotor_id JOIN usuarios_perfil u ON u.id=c.comprador_id WHERE c.nivel=1 AND c.estado IN (" . RED_ESTADOS_REALES . ") AND u.es_prueba=0 AND c.created_at>=? AND c.created_at<? AND p.usuario_id IN ($lista) GROUP BY p.usuario_id");
    $s->bind_param('ss', $desde, $hasta);
    $s->execute();
    $res = [];
    foreach ($s->get_result() as $f) $res[(int) $f['usuario_id']] = ['total' => (float) $f['total'], 'n' => (int) $f['n']];
    $s->close();
    return $res;
}

/** Métricas para el rango en un periodo: ventas personales, de grupo (tú + 3 niveles) y directos activos. */
function red_metricas(mysqli $conn, int $usuarioId, string $desde, string $hasta): array
{
    $red = red_descendientes($conn, $usuarioId);
    $todos = array_merge([$usuarioId], ...array_values($red));
    $ventas = red_ventas_personales($conn, $todos, $desde, $hasta);
    $grupo = 0.0;
    foreach ($ventas as $v) $grupo += $v['total'];
    $directosActivos = 0;
    foreach ($red[1] ?? [] as $d) if (($ventas[$d]['n'] ?? 0) > 0) $directosActivos++;
    return [
        'personales' => $ventas[$usuarioId]['total'] ?? 0.0,
        'grupo' => $grupo,
        'directos' => count($red[1] ?? []),
        'directos_activos' => $directosActivos,
        'red_total' => count($todos) - 1,
    ];
}

function red_rangos(mysqli $conn): array
{
    red_asegurar_esquema($conn);
    return $conn->query('SELECT * FROM comision_rangos ORDER BY orden, id')->fetch_all(MYSQLI_ASSOC);
}

function red_rango_califica(array $rango, array $m): bool
{
    return $m['personales'] >= (float) $rango['min_ventas_personales']
        && $m['grupo'] >= (float) $rango['min_ventas_grupo']
        && $m['directos_activos'] >= (int) $rango['min_directos_activos'];
}

/**
 * Rango vigente: el mejor entre el mes en curso, el mes anterior y el rango
 * mínimo asignado por el admin. Devuelve rango, métricas del mes, siguiente
 * rango y de dónde salió ('mes', 'mes_anterior', 'asignado', 'base').
 */
function red_rango(mysqli $conn, int $usuarioId, bool $refrescar = false): array
{
    static $cache = [];
    if ($refrescar) unset($cache[$usuarioId]);
    if (isset($cache[$usuarioId])) return $cache[$usuarioId];
    $rangos = red_rangos($conn);
    $base = ['id' => 0, 'nombre' => 'Promotor', 'orden' => 0, 'niveles' => 1, 'min_ventas_personales' => 0, 'min_ventas_grupo' => 0, 'min_directos_activos' => 0];
    $inicioMes = date('Y-m-01 00:00:00');
    $inicioSig = date('Y-m-01 00:00:00', strtotime('first day of next month'));
    $inicioAnt = date('Y-m-01 00:00:00', strtotime('first day of last month'));
    $mes = red_metricas($conn, $usuarioId, $inicioMes, $inicioSig);
    $anterior = red_metricas($conn, $usuarioId, $inicioAnt, $inicioMes);
    $mejor = $base;
    $origen = 'base';
    foreach ($rangos as $r) {
        if (red_rango_califica($r, $mes) && (int) $r['orden'] >= (int) $mejor['orden']) { $mejor = $r; $origen = 'mes'; }
        elseif (red_rango_califica($r, $anterior) && (int) $r['orden'] > (int) $mejor['orden']) { $mejor = $r; $origen = 'mes_anterior'; }
    }
    $s = $conn->prepare('SELECT r.* FROM comision_promotores p JOIN comision_rangos r ON r.id=p.rango_minimo_id WHERE p.usuario_id=? AND (p.rango_minimo_vence IS NULL OR p.rango_minimo_vence>NOW())');
    $s->bind_param('i', $usuarioId);
    $s->execute();
    $minimo = $s->get_result()->fetch_assoc();
    $s->close();
    if ($minimo && (int) $minimo['orden'] > (int) $mejor['orden']) { $mejor = $minimo; $origen = 'asignado'; }
    if ($origen !== 'asignado' && (float) $mejor['min_ventas_personales'] <= 0 && (float) $mejor['min_ventas_grupo'] <= 0 && (int) $mejor['min_directos_activos'] <= 0) $origen = 'base';
    $siguiente = null;
    foreach ($rangos as $r) if ((int) $r['orden'] > (int) $mejor['orden']) { $siguiente = $r; break; }
    return $cache[$usuarioId] = ['rango' => $mejor, 'origen' => $origen, 'mes' => $mes, 'anterior' => $anterior, 'siguiente' => $siguiente];
}

/**
 * Árbol de hasta 3 niveles para pintar: nodos con nombre, correo enmascarado,
 * fecha de alta, ventas reales del mes y sus hijos.
 */
function red_arbol(mysqli $conn, int $usuarioId, bool $correoCompleto = false): array
{
    $red = red_descendientes($conn, $usuarioId);
    $ids = array_merge(...array_values($red ?: [[]]));
    if (!$ids) return [];
    $lista = implode(',', $ids);
    $filas = $conn->query("SELECT u.id, u.username_cache, u.email_cache, u.es_prueba, r.patrocinador_id, r.origen, r.created_at FROM usuarios_perfil u JOIN red_patrocinios r ON r.usuario_id=u.id WHERE u.id IN ($lista)")->fetch_all(MYSQLI_ASSOC);
    $ventas = red_ventas_personales($conn, $ids, date('Y-m-01 00:00:00'), date('Y-m-01 00:00:00', strtotime('first day of next month')));
    $porPadre = [];
    foreach ($filas as $f) {
        $correo = (string) $f['email_cache'];
        if (!$correoCompleto && $correo !== '') $correo = preg_replace('/^(.).*(@.*)$/u', '$1•••$2', $correo);
        $porPadre[(int) $f['patrocinador_id']][] = [
            'id' => (int) $f['id'], 'nombre' => (string) ($f['username_cache'] ?: 'Usuario #' . $f['id']), 'correo' => $correo,
            'prueba' => (int) $f['es_prueba'], 'origen' => $f['origen'], 'alta' => $f['created_at'],
            'ventas_mes' => $ventas[(int) $f['id']]['total'] ?? 0.0,
        ];
    }
    $armar = function (int $padre, int $nivel) use (&$armar, $porPadre): array {
        if ($nivel > RED_NIVELES_MAX) return [];
        $hijos = $porPadre[$padre] ?? [];
        usort($hijos, fn($a, $b) => strcmp($a['nombre'], $b['nombre']));
        foreach ($hijos as &$h) { $h['nivel'] = $nivel; $h['hijos'] = $armar($h['id'], $nivel + 1); }
        return $hijos;
    };
    return $armar($usuarioId, 1);
}

/** HTML del árbol (Bootstrap): <details> anidados, compartido por el promotor y el admin. */
function red_arbol_html(array $nodos, bool $detalles = false): string
{
    if (!$nodos) return '';
    $h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $origen = ['enlace' => 'con enlace', 'correo' => 'por correo', 'admin' => 'por admin'];
    $html = '<ul class="list-unstyled ms-3 mb-0 border-start ps-3">';
    foreach ($nodos as $n) {
        $info = '<span class="fw-semibold">' . $h($n['nombre']) . '</span>'
            . ($n['correo'] !== '' ? ' <span class="text-muted small">' . $h($n['correo']) . '</span>' : '')
            . ($n['prueba'] ? ' <span class="badge bg-secondary">prueba</span>' : '')
            . ' <span class="badge bg-light text-dark border">Nivel ' . (int) $n['nivel'] . '</span>'
            . ' <span class="small text-muted">· ventas del mes $' . number_format($n['ventas_mes'], 2) . ' · ' . $h($origen[$n['origen']] ?? '') . ' · ' . $h(date('d/m/Y', strtotime((string) $n['alta']))) . '</span>'
            // Promueve y gana (2026-12-10): botón «Detalles» → modal de backend/red_equipo_api.php.
            . ($detalles ? ' <button type="button" class="btn btn-sm btn-outline-dark py-0 px-2 ms-1" data-red-detalle="' . (int) $n['id'] . '"><i class="bi bi-person-lines-fill"></i> Detalles</button>' : '');
        if ($n['hijos']) {
            $html .= '<li class="my-1"><details' . ($n['nivel'] === 1 ? ' open' : '') . '><summary>' . $info . ' <span class="badge bg-warning text-dark">' . count($n['hijos']) . '</span></summary>' . red_arbol_html($n['hijos'], $detalles) . '</details></li>';
        } else {
            $html .= '<li class="my-1">' . $info . '</li>';
        }
    }
    return $html . '</ul>';
}

/* ───────────── Comisiones por nivel ───────────── */

/**
 * Tras crear la comisión directa (nivel 1) de un pago o de una suscripción,
 * reparte los niveles 2 y 3 hacia arriba. Copia el estado de la directa
 * (normalmente «esperando_pago»): confirmar, cancelar y liberar ya actúan
 * por pago_id / membresia_suscripcion_id sobre todas las filas.
 */
function red_generar_niveles(mysqli $conn, string $campo, int $refId, ?array $pctsPlan = null, ?int $ventaId = null): void
{
    if (!in_array($campo, ['pago_id', 'membresia_suscripcion_id'], true)) return;
    $cfg = comisiones_config($conn);
    if (!(int) $cfg['activo'] || !(int) ($cfg['red_activa'] ?? 0)) return;
    if ($ventaId) {
        // Motor v1.1: una sola cadena indirecta por venta, la del vendedor
        // efectivo (o la del origen si es el único que cobra), sobre la base
        // completa de la venta aunque la directa esté repartida.
        $s = $conn->prepare("SELECT c.*, p.usuario_id promotor_usuario_id, v.base venta_base FROM comisiones c JOIN comision_promotores p ON p.id=c.promotor_id JOIN comision_ventas v ON v.id=c.venta_id WHERE c.venta_id=? AND c.nivel=1 AND c.movimiento='comision' ORDER BY FIELD(c.reparto_rol,'vendedor','unico','origen') LIMIT 1");
        $s->bind_param('i', $ventaId);
    } else {
        $s = $conn->prepare("SELECT c.*, p.usuario_id promotor_usuario_id FROM comisiones c JOIN comision_promotores p ON p.id=c.promotor_id WHERE c.$campo=? AND c.cobro_ref='' AND c.nivel=1 AND c.movimiento='comision'");
        $s->bind_param('i', $refId);
    }
    $s->execute();
    $base = $s->get_result()->fetch_assoc();
    $s->close();
    if ($base && isset($base['venta_base'])) $base['monto_base'] = $base['venta_base'];
    if (!$base || !in_array($base['estado'], ['esperando_pago', 'pendiente', 'disponible'], true)) return;
    $estado = $base['estado'] === 'disponible' ? 'pendiente' : $base['estado'];
    // Motor v1.1: las tasas vienen del plan de la venta (instantánea), no de la config.
    $pcts = $pctsPlan ?? [2 => (float) $cfg['nivel2_pct'], 3 => (float) $cfg['nivel3_pct']];
    $actual = (int) $base['promotor_usuario_id'];
    for ($nivel = 2; $nivel <= RED_NIVELES_MAX; $nivel++) {
        $patrocinador = red_patrocinador_id($conn, $actual);
        if (!$patrocinador) break;
        $actual = $patrocinador;
        $pct = $pcts[$nivel] ?? 0.0;
        if ($pct <= 0 || $patrocinador === (int) $base['comprador_id']) continue;
        $promotor = comisiones_obtener_o_crear_promotor($conn, $patrocinador);
        // v3 (DO04): el suspendido conserva su lugar; su participación queda en reserva condicional.
        if (($promotor['estado'] ?? '') !== 'activo' && !(($promotor['estado'] ?? '') === 'suspendido' && red3_on($conn))) continue;
        if ((int) red_rango($conn, $patrocinador)['rango']['niveles'] < $nivel) continue;
        $monto = round((float) $base['monto_base'] * $pct / 100, 2);
        if ($monto <= 0) continue;
        $pagoId = $base['pago_id'] !== null ? (int) $base['pago_id'] : null;
        $susId = $base['membresia_suscripcion_id'] !== null ? (int) $base['membresia_suscripcion_id'] : null;
        $ventaRef = $ventaId ?: null;
        $s = $conn->prepare('INSERT IGNORE INTO comisiones (promotor_id,nivel,origen_promotor_id,comprador_id,pago_id,membresia_suscripcion_id,cobro_ref,tipo,item_id,monto_base,porcentaje,monto_comision,estado,disponible_at,venta_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $s->bind_param('iiiiiissidddssi', $promotor['id'], $nivel, $base['promotor_id'], $base['comprador_id'], $pagoId, $susId, $base['cobro_ref'], $base['tipo'], $base['item_id'], $base['monto_base'], $pct, $monto, $estado, $base['disponible_at'], $ventaRef);
        $s->execute();
        $s->close();
    }
}

/** Condición SQL de «venta real»: pago confirmado y comprador que no es cuenta de prueba. */
function red_sql_venta_real(string $c = 'c', string $u = 'u'): string
{
    return "$c.estado IN (" . RED_ESTADOS_REALES . ") AND $u.es_prueba=0";
}

/* ───────────── Acciones del admin ───────────── */

/** Procesa las acciones red_* del admin (panel/admin/comisiones.php). Devuelve el mensaje de éxito. */
function red_admin_accion(mysqli $conn, string $accion, array $post, int $adminId): string
{
    red_asegurar_esquema($conn);
    if ($accion === 'red_config') {
        $activa = isset($post['red_activa']) ? 1 : 0;
        $permanente = isset($post['cliente_permanente']) ? 1 : 0;
        $n2 = min(100, max(0, (float) ($post['nivel2_pct'] ?? 0)));
        $n3 = min(100, max(0, (float) ($post['nivel3_pct'] ?? 0)));
        $s = $conn->prepare('UPDATE comision_config SET red_activa=?, cliente_permanente=?, nivel2_pct=?, nivel3_pct=? WHERE id=1');
        $s->bind_param('iidd', $activa, $permanente, $n2, $n3);
        $s->execute();
        $s->close();
        return 'Plan de la red actualizado.';
    }
    if ($accion === 'red_rangos') {
        $filas = (array) ($post['rango'] ?? []);
        $conn->begin_transaction();
        foreach ($filas as $id => $r) {
            $id = (int) $id;
            $nombre = mb_substr(trim((string) ($r['nombre'] ?? '')), 0, 60);
            if (!empty($r['quitar'])) {
                if ($id > 0) { $s = $conn->prepare('DELETE FROM comision_rangos WHERE id=?'); $s->bind_param('i', $id); $s->execute(); $s->close(); }
                continue;
            }
            if ($nombre === '') continue;
            $orden = (int) ($r['orden'] ?? 0);
            $mp = max(0, (float) ($r['min_ventas_personales'] ?? 0));
            $mg = max(0, (float) ($r['min_ventas_grupo'] ?? 0));
            $md = max(0, (int) ($r['min_directos_activos'] ?? 0));
            $nv = min(RED_NIVELES_MAX, max(1, (int) ($r['niveles'] ?? 1)));
            if ($id > 0) {
                $s = $conn->prepare('UPDATE comision_rangos SET nombre=?,orden=?,min_ventas_personales=?,min_ventas_grupo=?,min_directos_activos=?,niveles=? WHERE id=?');
                $s->bind_param('siddiii', $nombre, $orden, $mp, $mg, $md, $nv, $id);
            } else {
                $s = $conn->prepare('INSERT INTO comision_rangos (nombre,orden,min_ventas_personales,min_ventas_grupo,min_directos_activos,niveles) VALUES (?,?,?,?,?,?)');
                $s->bind_param('siddii', $nombre, $orden, $mp, $mg, $md, $nv);
            }
            $s->execute();
            $s->close();
        }
        $conn->commit();
        return 'Rangos guardados.';
    }
    if ($accion === 'red_asignar') {
        $usuarioId = (int) ($post['usuario_id'] ?? 0);
        if (!$usuarioId) throw new RuntimeException('Falta la persona.');
        $texto = trim((string) ($post['patrocinador'] ?? ''));
        $patrocinador = null;
        if ($texto !== '') {
            $patrocinador = red_resolver_usuario($conn, $texto);
            if (!$patrocinador) throw new RuntimeException('No encontramos al patrocinador(a) «' . $texto . '». Usa su correo, usuario o código de promotor.');
        }
        red_asignar($conn, $usuarioId, $patrocinador, 'admin', $adminId);
        return $patrocinador ? 'Patrocinador(a) asignado(a): ' . red_nombre_usuario($conn, $patrocinador) . '.' : 'Se quitó el patrocinador(a).';
    }
    if ($accion === 'red_rango_minimo') {
        // Con motivo, vencimiento opcional, quién lo asignó y auditoría (v1.1).
        red11_rango_minimo($conn, (int) ($post['promotor_id'] ?? 0), ((int) ($post['rango_minimo_id'] ?? 0)) ?: null, (string) ($post['motivo'] ?? ''), ($post['vence'] ?? '') ?: null, $adminId);
        return 'Rango mínimo actualizado.';
    }
    throw new RuntimeException('Acción no válida.');
}
