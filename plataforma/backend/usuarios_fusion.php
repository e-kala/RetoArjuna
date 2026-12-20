<?php
// Fusionar cuentas duplicadas de una misma persona (Admin → Usuarios →
// Opciones → «Fusionar con otra cuenta»). La cuenta ORIGEN se absorbe en la
// DESTINO: todo lo que apunta a origen (inscripciones, pagos, membresías,
// progreso, foro, regalos, red, comisiones como comprador, notificaciones…)
// pasa a destino y origen se elimina. Todo en una transacción.
//
// Las columnas a mover se leen de information_schema (todas las llaves
// foráneas hacia usuarios_perfil) + FUSION_COLUMNAS_SIN_FK, así una tabla
// nueva con FK queda cubierta sin tocar este archivo.
//
// Choques (las dos cuentas inscritas al mismo curso, el mismo like, etc.):
// gana el registro de la cuenta destino; en progreso se conserva lo más
// avanzado de las dos (completado y tiempo visto).
//
// Se bloquea (no se hace nada) si: origen es admin o eres tú, las dos son
// promotoras (dos carteras/CLABE/códigos: decidir a mano), o el patrocinio
// resultante formaría un ciclo en la red.

const FUSION_COLUMNAS_SIN_FK = [
    ['admin_ver_como_log', 'admin_id'], ['admin_ver_como_log', 'usuario_id'],
    ['tutorial_vistos', 'usuario_id'],
    ['membresia_pagos', 'usuario_id'], ['membresia_pagos', 'registrado_por'],
    ['pagos', 'validado_por'],
    ['red_patrocinios', 'asignado_por'],
    ['red_patrocinios_historial', 'usuario_id'], ['red_patrocinios_historial', 'anterior_id'],
    ['red_patrocinios_historial', 'nuevo_id'], ['red_patrocinios_historial', 'hecho_por'],
    ['comision_promotores', 'datos_validados_por'], ['comision_retiros', 'procesado_por'],
    ['biblioteca_imagen_carpetas', 'creado_por'],
    ['usuarios_fusiones', 'destino_id'], ['usuarios_fusiones', 'admin_id'],
];
// Se resuelven aparte (red y promotor) o se descartan (credenciales/tokens de un solo uso).
const FUSION_COLUMNAS_ESPECIALES = [
    'red_patrocinios.usuario_id', 'red_patrocinios.patrocinador_id', 'comision_promotores.usuario_id',
];
const FUSION_TABLAS_DESCARTAR = ['password_resets', 'email_verificacion_tokens', 'app_session_handoffs'];

const FUSION_ETIQUETAS = [
    'curso_inscripciones.usuario_id' => 'Inscripciones a cursos',
    'evento_inscripciones.usuario_id' => 'Inscripciones a eventos',
    'pagos.usuario_id' => 'Pagos',
    'membresia_suscripciones.usuario_id' => 'Membresías',
    'membresia_pagos.usuario_id' => 'Pagos de membresía',
    'progreso.usuario_id' => 'Lecciones con avance',
    'certificados.usuario_id' => 'Certificados',
    'quiz_intentos.usuario_id' => 'Intentos de quiz',
    'calificaciones.usuario_id' => 'Calificaciones',
    'foro_temas.usuario_id' => 'Temas del foro',
    'foro_respuestas.usuario_id' => 'Respuestas del foro',
    'regalos.usuario_da_id' => 'Regalos que dio',
    'regalos.usuario_recibe_id' => 'Regalos que recibió',
    'comisiones.comprador_id' => 'Compras que generaron comisión',
    'grupo_usuarios.usuario_id' => 'Grupos',
    'push_dispositivos.usuario_id' => 'Celulares con notificaciones',
    'notificaciones.usuario_id' => 'Notificaciones',
    'evento_lista_espera.usuario_id' => 'Listas de espera',
    'usuario_rutas.usuario_id' => 'Rutas de aprendizaje',
];

function fusion_asegurar_esquema(mysqli $conn): void
{
    $conn->query("CREATE TABLE IF NOT EXISTS usuarios_fusiones (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, origen_id INT UNSIGNED NOT NULL, origen_usuario VARCHAR(255) NOT NULL, origen_correo VARCHAR(255) NOT NULL, destino_id INT UNSIGNED NOT NULL, admin_id INT UNSIGNED NOT NULL, resumen LONGTEXT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_fusion_destino (destino_id), KEY idx_fusion_origen_correo (origen_correo)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/** [['tabla','columna'], ...] que guardan un id de usuarios_perfil y existen en esta base. */
function fusion_columnas(mysqli $conn): array
{
    $cols = [];
    $r = $conn->query("SELECT TABLE_NAME t, COLUMN_NAME c FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = 'usuarios_perfil' AND REFERENCED_COLUMN_NAME = 'id'");
    foreach ($r->fetch_all(MYSQLI_ASSOC) as $f) $cols[$f['t'] . '.' . $f['c']] = [$f['t'], $f['c']];
    $existentes = [];
    $r = $conn->query("SELECT CONCAT(TABLE_NAME, '.', COLUMN_NAME) k FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()");
    foreach ($r->fetch_all(MYSQLI_ASSOC) as $f) $existentes[$f['k']] = true;
    foreach (FUSION_COLUMNAS_SIN_FK as [$t, $c]) {
        if (isset($existentes["$t.$c"])) $cols["$t.$c"] = [$t, $c];
    }
    foreach (array_keys($cols) as $k) {
        if (in_array($k, FUSION_COLUMNAS_ESPECIALES, true) || in_array(explode('.', $k)[0], FUSION_TABLAS_DESCARTAR, true)) unset($cols[$k]);
    }
    ksort($cols);
    return $cols;
}

function fusion_usuario(mysqli $conn, int $id): ?array
{
    $s = $conn->prepare('SELECT id, rol, username_cache, email_cache, google_id, password_hash, es_prueba, created_at FROM usuarios_perfil WHERE id = ?');
    $s->bind_param('i', $id);
    $s->execute();
    $u = $s->get_result()->fetch_assoc();
    $s->close();
    return $u ?: null;
}

function fusion_tabla_existe(mysqli $conn, string $tabla): bool
{
    $s = $conn->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
    $s->bind_param('s', $tabla);
    $s->execute();
    $ok = (bool) $s->get_result()->fetch_row();
    $s->close();
    return $ok;
}

function fusion_fila(mysqli $conn, string $sql, array $params): ?array
{
    $s = $conn->prepare($sql);
    $s->bind_param(str_repeat('i', count($params)), ...$params);
    $s->execute();
    $f = $s->get_result()->fetch_assoc();
    $s->close();
    return $f ?: null;
}

/**
 * Patrocinador que tendría destino tras la fusión: el suyo, o si no tiene (o
 * era la propia cuenta origen) el de origen. null = sin patrocinador.
 */
function fusion_patrocinio_resultante(mysqli $conn, int $origenId, int $destinoId): ?array
{
    if (!fusion_tabla_existe($conn, 'red_patrocinios')) return null;
    $mapa = static fn($x) => (int) $x === $origenId ? $destinoId : (int) $x;
    foreach ([$destinoId, $origenId] as $u) {
        $f = fusion_fila($conn, 'SELECT patrocinador_id, origen, asignado_por FROM red_patrocinios WHERE usuario_id = ?', [$u]);
        if ($f && $mapa($f['patrocinador_id']) !== $destinoId) {
            $f['patrocinador_id'] = $mapa($f['patrocinador_id']);
            return $f;
        }
    }
    return null;
}

/** ¿Subiendo desde el patrocinador resultante se vuelve a destino? (ciclo en la red) */
function fusion_hay_ciclo(mysqli $conn, int $origenId, int $destinoId, ?array $patrocinio): bool
{
    if (!$patrocinio) return false;
    $actual = (int) $patrocinio['patrocinador_id'];
    for ($i = 0; $i < 10000 && $actual; $i++) {
        if ($actual === $destinoId) return true;
        $f = fusion_fila($conn, 'SELECT patrocinador_id FROM red_patrocinios WHERE usuario_id = ?', [$actual]);
        $actual = $f ? ((int) $f['patrocinador_id'] === $origenId ? $destinoId : (int) $f['patrocinador_id']) : 0;
    }
    return false;
}

function fusion_promotor(mysqli $conn, int $usuarioId): ?array
{
    if (!fusion_tabla_existe($conn, 'comision_promotores')) return null;
    return fusion_fila($conn, 'SELECT id, codigo FROM comision_promotores WHERE usuario_id = ?', [$usuarioId]);
}

/**
 * Qué pasaría al fusionar origen → destino, sin escribir nada.
 * ['bloqueos' => [..], 'avisos' => [..], 'resumen' => [['etiqueta','n'], ..], 'otros' => n, 'origen' => .., 'destino' => ..]
 */
function fusion_previsualizar(mysqli $conn, int $origenId, int $destinoId, int $adminId): array
{
    $o = fusion_usuario($conn, $origenId);
    $d = fusion_usuario($conn, $destinoId);
    $plan = ['bloqueos' => [], 'avisos' => [], 'resumen' => [], 'otros' => 0, 'origen' => $o, 'destino' => $d];
    if (!$o || !$d) { $plan['bloqueos'][] = 'No se encontró una de las cuentas.'; return $plan; }
    if ($origenId === $destinoId) { $plan['bloqueos'][] = 'Elige dos cuentas distintas.'; return $plan; }
    if ($origenId === $adminId) $plan['bloqueos'][] = 'No puedes absorber tu propia cuenta (con la que estás trabajando).';
    if ($o['rol'] === 'admin') $plan['bloqueos'][] = 'La cuenta que se eliminaría es de administración. Cámbiale el rol antes o elige la otra dirección.';

    $pO = fusion_promotor($conn, $origenId);
    $pD = fusion_promotor($conn, $destinoId);
    if ($pO && $pD) $plan['bloqueos'][] = 'Las dos cuentas están registradas como promotoras (cada una con su código, CLABE y comisiones). Hay que resolver eso a mano antes de fusionar.';
    elseif ($pO) $plan['avisos'][] = 'La cuenta que se elimina es promotora: su código «' . $pO['codigo'] . '», comisiones y retiros pasan a la cuenta que se queda.';

    $patrocinio = fusion_patrocinio_resultante($conn, $origenId, $destinoId);
    if (fusion_hay_ciclo($conn, $origenId, $destinoId, $patrocinio)) {
        $plan['bloqueos'][] = 'En la red, la cuenta que se queda terminaría patrocinada por alguien de su propio equipo (ciclo). Corrige el patrocinio en Admin → Comisiones → Red antes de fusionar.';
    }
    if (fusion_tabla_existe($conn, 'red_patrocinios')) {
        $equipo = fusion_fila($conn, 'SELECT COUNT(*) n FROM red_patrocinios WHERE patrocinador_id = ?', [$origenId]);
        if ((int) $equipo['n'] > 0) $plan['resumen'][] = ['Personas que patrocina (pasan a su equipo)', (int) $equipo['n']];
        $sO = fusion_fila($conn, 'SELECT patrocinador_id FROM red_patrocinios WHERE usuario_id = ?', [$origenId]);
        $sD = fusion_fila($conn, 'SELECT patrocinador_id FROM red_patrocinios WHERE usuario_id = ?', [$destinoId]);
        if ($sO && $sD && (int) $sO['patrocinador_id'] !== (int) $sD['patrocinador_id'] && (int) $sD['patrocinador_id'] !== $origenId) {
            $plan['avisos'][] = 'Cada cuenta tiene distinta patrocinadora en la red; se conserva la de la cuenta que se queda.';
        }
    }
    $mO = fusion_fila($conn, "SELECT COUNT(*) n FROM membresia_suscripciones WHERE usuario_id = ? AND estado = 'activa'", [$origenId]);
    $mD = fusion_fila($conn, "SELECT COUNT(*) n FROM membresia_suscripciones WHERE usuario_id = ? AND estado = 'activa'", [$destinoId]);
    if ((int) $mO['n'] > 0 && (int) $mD['n'] > 0) $plan['avisos'][] = 'Las dos cuentas tienen membresía activa; quedarán las dos en la misma cuenta (revisa si alguna se debe cancelar para no cobrar doble).';
    if ($o['google_id'] && $d['google_id']) $plan['avisos'][] = 'Las dos cuentas entran con Google; se conserva el Google de la cuenta que se queda.';

    foreach (fusion_columnas($conn) as $k => [$t, $c]) {
        $f = fusion_fila($conn, "SELECT COUNT(*) n FROM `$t` WHERE `$c` = ?", [$origenId]);
        $n = (int) $f['n'];
        if (!$n) continue;
        if (isset(FUSION_ETIQUETAS[$k])) $plan['resumen'][] = [FUSION_ETIQUETAS[$k], $n];
        else $plan['otros'] += $n;
    }
    return $plan;
}

/** Ejecuta la fusión. ['ok' => bool, 'mensaje' => string, 'plan' => ..] */
function fusion_ejecutar(mysqli $conn, int $origenId, int $destinoId, int $adminId): array
{
    fusion_asegurar_esquema($conn);
    $plan = fusion_previsualizar($conn, $origenId, $destinoId, $adminId);
    if ($plan['bloqueos']) return ['ok' => false, 'mensaje' => implode(' ', $plan['bloqueos']), 'plan' => $plan];
    $o = $plan['origen'];
    $d = $plan['destino'];
    $ejec = static function (string $sql, array $params = []) use ($conn): int {
        $s = $conn->prepare($sql);
        if ($params) $s->bind_param(str_repeat('i', count($params)), ...$params);
        $s->execute();
        $n = $s->affected_rows;
        $s->close();
        return $n;
    };
    $detalle = [];
    $conn->begin_transaction();
    try {
        // 1. Red: patrocinio de destino y equipo de origen.
        if (fusion_tabla_existe($conn, 'red_patrocinios')) {
            $patrocinio = fusion_patrocinio_resultante($conn, $origenId, $destinoId);
            $antes = fusion_fila($conn, 'SELECT patrocinador_id FROM red_patrocinios WHERE usuario_id = ?', [$destinoId]);
            $ejec('DELETE FROM red_patrocinios WHERE usuario_id IN (?, ?)', [$origenId, $destinoId]);
            if ($patrocinio) {
                $asignado = $patrocinio['asignado_por'] !== null ? ((int) $patrocinio['asignado_por'] === $origenId ? $destinoId : (int) $patrocinio['asignado_por']) : null;
                $s = $conn->prepare('INSERT INTO red_patrocinios (usuario_id, patrocinador_id, origen, asignado_por) VALUES (?, ?, ?, ?)');
                $s->bind_param('iisi', $destinoId, $patrocinio['patrocinador_id'], $patrocinio['origen'], $asignado);
                $s->execute();
                $s->close();
            }
            $anterior = $antes ? (int) $antes['patrocinador_id'] : null;
            $nuevo = $patrocinio ? (int) $patrocinio['patrocinador_id'] : null;
            if ($anterior !== $nuevo && fusion_tabla_existe($conn, 'red_patrocinios_historial')) {
                $s = $conn->prepare("INSERT INTO red_patrocinios_historial (usuario_id, anterior_id, nuevo_id, origen, hecho_por) VALUES (?, ?, ?, 'admin', ?)");
                $s->bind_param('iiii', $destinoId, $anterior, $nuevo, $adminId);
                $s->execute();
                $s->close();
            }
            $detalle['equipo_movido'] = $ejec('UPDATE red_patrocinios SET patrocinador_id = ? WHERE patrocinador_id = ?', [$destinoId, $origenId]);
            $ejec('DELETE FROM red_patrocinios WHERE usuario_id = patrocinador_id');
        }
        // 2. Promotor: solo origen lo es (si lo fueran las dos, estaba bloqueado).
        if (fusion_tabla_existe($conn, 'comision_promotores')) {
            $detalle['promotor_movido'] = $ejec('UPDATE comision_promotores SET usuario_id = ? WHERE usuario_id = ?', [$destinoId, $origenId]);
        }
        // 3. Progreso: en choques se queda lo más avanzado de las dos.
        $ejec('UPDATE progreso d JOIN progreso o ON o.usuario_id = ? AND o.leccion_id = d.leccion_id SET d.completado = GREATEST(d.completado, o.completado), d.tiempo_visto_seg = GREATEST(d.tiempo_visto_seg, o.tiempo_visto_seg), d.ultimo_acceso = GREATEST(d.ultimo_acceso, o.ultimo_acceso) WHERE d.usuario_id = ?', [$origenId, $destinoId]);
        // 3b. Likes del foro: el índice único incluye respuesta_id, que es NULL
        //     en el like a un tema, y MySQL no trata dos NULL como iguales; sin
        //     esto el «me gusta» de las dos cuentas al mismo tema contaría doble.
        $ejec('DELETE o FROM foro_likes o JOIN foro_likes d ON d.usuario_id = ? AND d.tema_id <=> o.tema_id AND d.respuesta_id <=> o.respuesta_id WHERE o.usuario_id = ?', [$destinoId, $origenId]);
        // 4. Credenciales y tokens de un solo uso de origen: no se heredan.
        foreach (FUSION_TABLAS_DESCARTAR as $t) {
            if (fusion_tabla_existe($conn, $t)) $ejec("DELETE FROM `$t` WHERE usuario_id = ?", [$origenId]);
        }
        // 5. Todo lo demás. UPDATE IGNORE salta los choques con índices únicos
        //    (gana destino) y lo que queda de origen se borra.
        $movidos = 0;
        $duplicados = 0;
        foreach (fusion_columnas($conn) as $k => [$t, $c]) {
            $movidos += $ejec("UPDATE IGNORE `$t` SET `$c` = ? WHERE `$c` = ?", [$destinoId, $origenId]);
            $duplicados += $ejec("DELETE FROM `$t` WHERE `$c` = ?", [$origenId]);
        }
        $detalle['registros_movidos'] = $movidos;
        $detalle['duplicados_descartados'] = $duplicados;
        // 6. Perfil: destino completa lo que le falte con lo de origen.
        $googleOrigen = $o['google_id'];
        if ($googleOrigen && !$d['google_id']) {
            $ejec('UPDATE usuarios_perfil SET google_id = NULL WHERE id = ?', [$origenId]);
            $s = $conn->prepare('UPDATE usuarios_perfil SET google_id = ? WHERE id = ?');
            $s->bind_param('si', $googleOrigen, $destinoId);
            $s->execute();
            $s->close();
        }
        $ejec("UPDATE usuarios_perfil d JOIN usuarios_perfil o ON o.id = ? SET
                 d.telefono = COALESCE(NULLIF(d.telefono, ''), o.telefono),
                 d.avatar_cache = COALESCE(NULLIF(d.avatar_cache, ''), o.avatar_cache),
                 d.password_hash = COALESCE(NULLIF(d.password_hash, ''), o.password_hash),
                 d.email_verificado_at = COALESCE(d.email_verificado_at, o.email_verificado_at),
                 d.registro_origen = COALESCE(NULLIF(d.registro_origen, ''), o.registro_origen),
                 d.registro_utm = COALESCE(NULLIF(d.registro_utm, ''), o.registro_utm),
                 d.created_at = LEAST(d.created_at, o.created_at),
                 d.ultimo_login = GREATEST(COALESCE(d.ultimo_login, o.ultimo_login), COALESCE(o.ultimo_login, d.ultimo_login)),
                 d.rol = d.rol -- «instructor» retirado: la cuenta destino conserva su rol; las funciones especializadas se pasan aparte
               WHERE d.id = ?", [$origenId, $destinoId]);
        // 7. Bitácora y baja de origen.
        $resumen = json_encode(['plan' => $plan['resumen'], 'otros' => $plan['otros'], 'avisos' => $plan['avisos'], 'detalle' => $detalle], JSON_UNESCAPED_UNICODE);
        $s = $conn->prepare('INSERT INTO usuarios_fusiones (origen_id, origen_usuario, origen_correo, destino_id, admin_id, resumen) VALUES (?, ?, ?, ?, ?, ?)');
        $s->bind_param('issiis', $origenId, $o['username_cache'], $o['email_cache'], $destinoId, $adminId, $resumen);
        $s->execute();
        $s->close();
        $ejec('DELETE FROM usuarios_perfil WHERE id = ?', [$origenId]);
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('fusion_ejecutar ' . $origenId . '->' . $destinoId . ': ' . $e->getMessage());
        return ['ok' => false, 'mensaje' => 'No se pudo fusionar; no se cambió nada. Detalle: ' . $e->getMessage(), 'plan' => $plan];
    }
    return [
        'ok' => true,
        'mensaje' => 'Listo: «' . $o['username_cache'] . '» se fusionó en «' . $d['username_cache'] . '». Desde ahora la persona entra con ' . $d['email_cache'] . '.',
        'plan' => $plan,
    ];
}
