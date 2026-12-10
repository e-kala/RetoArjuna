<?php
// Configurar cuentas de prueba (2026-12-09): el admin elige con casillas el
// estado de una cuenta marcada como «Prueba» (membresía, cursos, eventos,
// promotor, Stripe de prueba, correo verificado) y puede reiniciar datos
// sueltos (progreso, compras, notificaciones, tutoriales, red…) para repetir
// un flujo. Nunca toca cuentas reales ni de admin: cp_cuenta() lo revalida
// en cada operación. Página: panel/admin/cuenta_prueba.php.
require_once __DIR__ . '/comisiones.php';
require_once __DIR__ . '/red_v3.php';

/** Datos que se pueden reiniciar: clave => [título, explicación]. */
const CP_REINICIOS = [
    'progreso' => ['Progreso y certificados', 'Lecciones vistas, quizzes, ejercicios, audios, calificaciones, certificados y rutas.'],
    'compras' => ['Compras', 'Pagos y sus comisiones. Las inscripciones y la membresía se ajustan arriba.'],
    'notificaciones' => ['Notificaciones', 'Las de la campana y las del foro.'],
    'tutoriales' => ['Tutoriales y recorridos', 'Vuelven a aparecer como la primera vez.'],
    'wizard' => ['Asistente de bienvenida', 'Respuestas del asistente de áreas y procesos.'],
    'red' => ['Red y referidos', 'Quién la invitó (equipo y referente), invitaciones recibidas, solicitudes de promotor, registros y mentores seguidos.'],
    'actividad' => ['Me gusta y actividad', 'Me gusta en cursos/eventos y el registro de días activos.'],
];

function cp_asegurar_esquema(mysqli $conn): void
{
    $conn->query("CREATE TABLE IF NOT EXISTS cuentas_prueba_log (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        usuario_id INT UNSIGNED NOT NULL,
        admin_id INT UNSIGNED NOT NULL,
        cambios TEXT NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_usuario (usuario_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/** La cuenta, solo si es de prueba y no es admin. */
function cp_cuenta(mysqli $conn, int $uid): array
{
    $s = $conn->prepare('SELECT id, username_cache, email_cache, rol, es_prueba, stripe_modo_prueba, email_verificado_at FROM usuarios_perfil WHERE id=?');
    $s->bind_param('i', $uid);
    $s->execute();
    $u = $s->get_result()->fetch_assoc();
    $s->close();
    if (!$u || (int) $u['es_prueba'] !== 1 || $u['rol'] === 'admin') {
        throw new RuntimeException('Solo se pueden configurar cuentas marcadas como «Prueba» que no sean de administrador.');
    }
    return $u;
}

function cp_ids(mysqli $conn, string $sql, int $uid): array
{
    $s = $conn->prepare($sql);
    $s->bind_param('i', $uid);
    $s->execute();
    $ids = array_map('intval', array_column($s->get_result()->fetch_all(MYSQLI_NUM), 0));
    $s->close();
    return $ids;
}

function cp_tabla_existe(mysqli $conn, string $tabla): bool
{
    static $cache = [];
    if (!isset($cache[$tabla])) {
        $s = $conn->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
        $s->bind_param('s', $tabla);
        $s->execute();
        $cache[$tabla] = (bool) $s->get_result()->fetch_row();
        $s->close();
    }
    return $cache[$tabla];
}

/** Borra las filas de la cuenta en las tablas dadas (columna => tablas). */
function cp_borrar(mysqli $conn, int $uid, array $tablas, string $columna = 'usuario_id'): int
{
    $n = 0;
    foreach ($tablas as $t) {
        if (!cp_tabla_existe($conn, $t)) continue;
        $s = $conn->prepare("DELETE FROM `$t` WHERE `$columna`=?");
        $s->bind_param('i', $uid);
        $s->execute();
        $n += $s->affected_rows;
        $s->close();
    }
    return $n;
}

/** Estado actual de la cuenta para pintar el formulario. */
function cp_estado(mysqli $conn, int $uid): array
{
    $u = cp_cuenta($conn, $uid);
    $mem = $conn->prepare("SELECT s.id, s.membresia_id, s.metodo, s.modo, s.estado, s.periodo_actual_fin, s.stripe_subscription_id FROM membresia_suscripciones s
        WHERE s.usuario_id=? AND ((s.estado='activa' AND (s.periodo_actual_fin IS NULL OR s.periodo_actual_fin >= NOW())) OR (s.estado='gracia' AND s.periodo_actual_fin >= DATE_SUB(NOW(), INTERVAL 2 DAY)))
        ORDER BY s.id DESC LIMIT 1");
    $mem->bind_param('i', $uid);
    $mem->execute();
    $membresia = $mem->get_result()->fetch_assoc();
    $mem->close();
    $s = $conn->prepare('SELECT id, estado, terminos_version FROM comision_promotores WHERE usuario_id=?');
    $s->bind_param('i', $uid);
    $s->execute();
    $prom = $s->get_result()->fetch_assoc();
    $s->close();
    $promotor = !$prom ? 'no' : (($prom['estado'] === 'activo' && $prom['terminos_version'] !== null) ? 'activo' : 'invitado');
    $conteos = [];
    $consultas = [
        'progreso' => 'SELECT COUNT(*) FROM progreso WHERE usuario_id=?',
        'compras' => 'SELECT COUNT(*) FROM pagos WHERE usuario_id=?',
        'notificaciones' => 'SELECT COUNT(*) FROM notificaciones WHERE usuario_id=?',
        'tutoriales' => cp_tabla_existe($conn, 'tutorial_vistos') ? 'SELECT COUNT(*) FROM tutorial_vistos WHERE usuario_id=?' : null,
        'wizard' => cp_tabla_existe($conn, 'usuario_wizard_areas') ? 'SELECT COUNT(*) FROM usuario_wizard_areas WHERE usuario_id=?' : null,
        'red' => 'SELECT (SELECT COUNT(*) FROM red_patrocinios WHERE usuario_id=?) + (SELECT COUNT(*) FROM comision_origenes WHERE usuario_id=' . $uid . ')'
            . (cp_tabla_existe($conn, 'red_invitaciones') ? ' + (SELECT COUNT(*) FROM red_invitaciones WHERE invitado_id=' . $uid . ')' : ''),
        'actividad' => cp_tabla_existe($conn, 'contenido_likes') ? 'SELECT COUNT(*) FROM contenido_likes WHERE usuario_id=?' : null,
    ];
    foreach ($consultas as $k => $sql) {
        if ($sql === null) { $conteos[$k] = null; continue; }
        $s = $conn->prepare($sql);
        $s->bind_param('i', $uid);
        $s->execute();
        $conteos[$k] = (int) $s->get_result()->fetch_row()[0];
        $s->close();
    }
    return [
        'cuenta' => $u,
        'membresia' => $membresia,
        'cursos' => cp_ids($conn, 'SELECT curso_id FROM curso_inscripciones WHERE usuario_id=?', $uid),
        'eventos' => cp_ids($conn, "SELECT evento_id FROM evento_inscripciones WHERE usuario_id=? AND estado<>'cancelado'", $uid),
        'promotor' => $promotor,
        'conteos' => $conteos,
    ];
}

/** Catálogos para el formulario. */
function cp_catalogos(mysqli $conn): array
{
    return [
        'membresias' => $conn->query('SELECT id, nombre FROM membresias WHERE activo=1 ORDER BY orden, id')->fetch_all(MYSQLI_ASSOC),
        'cursos' => $conn->query('SELECT id, titulo FROM cursos WHERE activo=1 ORDER BY titulo')->fetch_all(MYSQLI_ASSOC),
        'eventos' => $conn->query('SELECT id, titulo, fecha_inicio FROM eventos WHERE activo=1 ORDER BY fecha_inicio DESC')->fetch_all(MYSQLI_ASSOC),
    ];
}

/** Quita la membresía (todas sus suscripciones). Una suscripción de Stripe real no se toca. */
function cp_membresia_quitar(mysqli $conn, int $uid): void
{
    $vivas = cp_ids($conn, "SELECT id FROM membresia_suscripciones WHERE usuario_id=? AND metodo='stripe' AND modo='live' AND stripe_subscription_id IS NOT NULL AND estado IN ('activa','gracia','pendiente')", $uid);
    if ($vivas) throw new RuntimeException('Esta cuenta tiene una membresía de Stripe real (no de prueba). Cancélala desde Usuarios → Membresía; aquí no se toca para no dejar un cobro vivo.');
    cp_borrar($conn, $uid, ['membresia_pagos', 'membresia_suscripciones']);
}

function cp_membresia_poner(mysqli $conn, int $uid, int $membresiaId, int $adminId): void
{
    cp_membresia_quitar($conn, $uid);
    $s = $conn->prepare("INSERT INTO membresia_suscripciones (usuario_id, membresia_id, metodo, modo, estado) VALUES (?, ?, 'manual', 'prueba', 'pendiente')");
    $s->bind_param('ii', $uid, $membresiaId);
    $s->execute();
    $id = (int) $s->insert_id;
    $s->close();
    activar_suscripcion_membresia($conn, $id, '', $adminId, 'manual', false, false);
}

/** Deja exactamente esas inscripciones (tabla curso_inscripciones / evento_inscripciones). */
function cp_sincronizar(mysqli $conn, int $uid, int $adminId, string $tipo, array $quiero, array $tengo): array
{
    $tabla = $tipo === 'curso' ? 'curso_inscripciones' : 'evento_inscripciones';
    $col = $tipo . '_id';
    $agregar = array_values(array_diff($quiero, $tengo));
    $quitar = array_values(array_diff($tengo, $quiero));
    foreach ($quitar as $id) {
        $s = $conn->prepare("DELETE FROM `$tabla` WHERE usuario_id=? AND `$col`=?");
        $s->bind_param('ii', $uid, $id);
        $s->execute();
        $s->close();
    }
    foreach ($agregar as $id) {
        if ($tipo === 'evento') {
            // Puede existir una inscripción cancelada: se reactiva en vez de duplicar.
            $s = $conn->prepare("UPDATE evento_inscripciones SET estado='inscrito', metodo='manual', activada_por=? WHERE usuario_id=? AND evento_id=?");
            $s->bind_param('iii', $adminId, $uid, $id);
            $s->execute();
            $hecho = $s->affected_rows > 0;
            $s->close();
            if ($hecho) continue;
        }
        $s = $conn->prepare("INSERT INTO `$tabla` (usuario_id, `$col`, metodo, activada_por) VALUES (?, ?, 'manual', ?)");
        $s->bind_param('iii', $uid, $id, $adminId);
        $s->execute();
        $s->close();
    }
    return [$agregar, $quitar];
}

/** no = como quien nunca se unió; invitado = tiene código pero no aceptó términos; activo = promotor(a) activo(a). */
function cp_promotor(mysqli $conn, int $uid, string $quiero): void
{
    $s = $conn->prepare('SELECT id FROM comision_promotores WHERE usuario_id=?');
    $s->bind_param('i', $uid);
    $s->execute();
    $pid = (int) ($s->get_result()->fetch_row()[0] ?? 0);
    $s->close();
    if ($quiero === 'activo') {
        comisiones_obtener_o_crear_promotor($conn, $uid);
        $conn->query("UPDATE comision_promotores SET estado='activo' WHERE usuario_id=" . $uid); // también si estaba suspendido o retirado
        red11_aceptar_terminos($conn, $uid);
        return;
    }
    if ($quiero === 'invitado') {
        comisiones_obtener_o_crear_promotor($conn, $uid);
        $s = $conn->prepare("UPDATE comision_promotores SET estado='invitado', terminos_version=NULL, terminos_aceptados_at=NULL WHERE usuario_id=?");
        $s->bind_param('i', $uid);
        $s->execute();
        $s->close();
        return;
    }
    if (!$pid) return;
    // Si ya generó comisiones, retiros u otros datos ligados, no se borra: queda como invitado(a).
    $ligado = false;
    foreach (['comisiones', 'comision_retiros', 'comision_becas_cupo', 'comision_fondo', 'cupones'] as $t) {
        if (!cp_tabla_existe($conn, $t)) continue;
        $r = $conn->query("SELECT 1 FROM `$t` WHERE promotor_id=$pid LIMIT 1");
        if ($r && $r->fetch_row()) { $ligado = true; break; }
    }
    if ($ligado) {
        $conn->query("UPDATE comision_promotores SET estado='invitado', terminos_version=NULL, terminos_aceptados_at=NULL WHERE id=$pid");
        return;
    }
    foreach (['promotor_orientacion', 'promotor_solicitudes', 'comision_ventas_sin_enlace'] as $t) {
        if (!cp_tabla_existe($conn, $t)) continue;
        $col = $t === 'comision_ventas_sin_enlace' ? 'promotor_usuario_id' : 'promotor_id';
        $conn->query("DELETE FROM `$t` WHERE `$col`=" . ($col === 'promotor_usuario_id' ? $uid : $pid));
    }
    $conn->query("DELETE FROM comision_promotores WHERE id=$pid");
}

/**
 * Deja la cuenta como si nunca se hubiera unido a un equipo, para volver a
 * probar invitaciones (2026-12-09): sin patrocinador ni referente, sin
 * historial de cambios de equipo y sin invitaciones recibidas; las que ella
 * envió y siguen pendientes se cancelan. Devuelve cuántos registros tocó.
 */
function cp_limpiar_equipo(mysqli $conn, int $uid): int
{
    $n = cp_borrar($conn, $uid, ['red_patrocinios', 'red_patrocinios_historial', 'comision_origenes']);
    if (cp_tabla_existe($conn, 'red_invitaciones')) {
        $n += cp_borrar($conn, $uid, ['red_invitaciones'], 'invitado_id');
        $s = $conn->prepare("UPDATE red_invitaciones SET estado='cancelada', respondida_at=NOW(), motivo='cuenta_prueba' WHERE patrocinador_id=? AND tipo='correo' AND estado='pendiente'");
        $s->bind_param('i', $uid);
        $s->execute();
        $n += $s->affected_rows;
        $s->close();
    }
    // Avisos «X te invitó a su equipo» que ya apuntarían a una invitación borrada.
    $s = $conn->prepare("DELETE FROM notificaciones WHERE usuario_id=? AND titulo LIKE '%te invitó a su equipo%'");
    $s->bind_param('i', $uid);
    $s->execute();
    $s->close();
    return $n;
}

function cp_reiniciar(mysqli $conn, int $uid, string $clave): void
{
    switch ($clave) {
        case 'progreso':
            cp_borrar($conn, $uid, ['progreso', 'certificados', 'quiz_intentos', 'quiz_dinamico_sesiones', 'calificaciones', 'leccion_instrumento_respuestas', 'leccion_instrumento_estado', 'audio_progreso', 'audio_marcadores', 'usuario_rutas']);
            break;
        case 'compras':
            $pagos = cp_ids($conn, 'SELECT id FROM pagos WHERE usuario_id=?', $uid);
            if ($pagos) {
                $lista = implode(',', $pagos);
                foreach (['comisiones', 'comision_ventas', 'pagos_ediciones'] as $t) {
                    if (!cp_tabla_existe($conn, $t)) continue;
                    $conn->query("DELETE FROM `$t` WHERE pago_id IN ($lista)");
                }
                if (cp_tabla_existe($conn, 'comision_ventas_sin_enlace')) $conn->query("UPDATE comision_ventas_sin_enlace SET pago_id=NULL WHERE pago_id IN ($lista)");
            }
            cp_borrar($conn, $uid, ['pagos']);
            break;
        case 'notificaciones':
            cp_borrar($conn, $uid, ['notificaciones', 'foro_notificaciones']);
            break;
        case 'tutoriales':
            cp_borrar($conn, $uid, ['tutorial_vistos']);
            break;
        case 'wizard':
            cp_borrar($conn, $uid, ['usuario_wizard_acciones_historial', 'usuario_wizard_procesos_historial', 'usuario_wizard_procesos', 'usuario_wizard_areas', 'usuario_wizard_perfil']);
            break;
        case 'red':
            cp_limpiar_equipo($conn, $uid);
            cp_borrar($conn, $uid, ['promotor_solicitudes', 'promotor_registros', 'promotor_mentores_seguidos']);
            break;
        case 'actividad':
            cp_borrar($conn, $uid, ['contenido_likes', 'usuario_actividad_diaria']);
            break;
    }
}

/**
 * Aplica el formulario. $d: membresia ('' o id), cursos[], eventos[],
 * promotor (no|invitado|activo), stripe_prueba, correo_verificado, reiniciar[].
 * Devuelve el resumen de lo que cambió.
 */
function cp_aplicar(mysqli $conn, int $uid, int $adminId, array $d): string
{
    cp_asegurar_esquema($conn);
    $antes = cp_estado($conn, $uid);
    $cat = cp_catalogos($conn);
    $cambios = [];
    $valida = static fn(array $ids, array $lista) => array_values(array_intersect(array_map('intval', $ids), array_map('intval', array_column($lista, 'id'))));

    $conn->begin_transaction();
    try {
        // Membresía
        $memQuiero = (int) ($d['membresia'] ?? 0);
        if ($memQuiero && !in_array($memQuiero, array_map('intval', array_column($cat['membresias'], 'id')), true)) throw new RuntimeException('Esa membresía no existe.');
        $memTengo = (int) ($antes['membresia']['membresia_id'] ?? 0);
        if ($memQuiero !== $memTengo) {
            if ($memQuiero) { cp_membresia_poner($conn, $uid, $memQuiero, $adminId); $cambios[] = 'membresía activa'; }
            else { cp_membresia_quitar($conn, $uid); $cambios[] = 'sin membresía'; }
        }

        // Cursos y eventos (solo se tocan los del catálogo activo; los inactivos quedan como estén)
        $cursosTengo = array_values(array_intersect($antes['cursos'], array_map('intval', array_column($cat['cursos'], 'id'))));
        [$a, $q] = cp_sincronizar($conn, $uid, $adminId, 'curso', $valida((array) ($d['cursos'] ?? []), $cat['cursos']), $cursosTengo);
        if ($a) $cambios[] = '+' . count($a) . ' curso(s)';
        if ($q) $cambios[] = '−' . count($q) . ' curso(s)';
        $eventosTengo = array_values(array_intersect($antes['eventos'], array_map('intval', array_column($cat['eventos'], 'id'))));
        [$a, $q] = cp_sincronizar($conn, $uid, $adminId, 'evento', $valida((array) ($d['eventos'] ?? []), $cat['eventos']), $eventosTengo);
        if ($a) $cambios[] = '+' . count($a) . ' evento(s)';
        if ($q) $cambios[] = '−' . count($q) . ' evento(s)';

        // Reinicios (antes de promotor, para que «red» no borre lo que se acaba de crear)
        foreach ((array) ($d['reiniciar'] ?? []) as $k) {
            if (!isset(CP_REINICIOS[$k])) continue;
            cp_reiniciar($conn, $uid, $k);
            $cambios[] = 'reinició ' . mb_strtolower(CP_REINICIOS[$k][0]);
        }

        // Promotor
        $promQuiero = in_array($d['promotor'] ?? '', ['no', 'invitado', 'activo'], true) ? $d['promotor'] : $antes['promotor'];
        if ($promQuiero !== $antes['promotor']) {
            cp_promotor($conn, $uid, $promQuiero);
            $cambios[] = ['no' => 'no promotor', 'invitado' => 'promotor sin aceptar términos', 'activo' => 'promotor activo'][$promQuiero];
        }
        // «No es promotor(a)» = como alguien que nunca se unió: también sin
        // equipo ni invitaciones, para poder volver a invitarla (aunque ya
        // estuviera en «no»).
        if ($promQuiero === 'no' && cp_limpiar_equipo($conn, $uid) > 0) {
            $cambios[] = 'sin equipo ni invitaciones';
        }

        // Interruptores de la cuenta
        $stripe = empty($d['stripe_prueba']) ? 0 : 1;
        if ($stripe !== (int) $antes['cuenta']['stripe_modo_prueba']) {
            $s = $conn->prepare('UPDATE usuarios_perfil SET stripe_modo_prueba=? WHERE id=?');
            $s->bind_param('ii', $stripe, $uid);
            $s->execute();
            $s->close();
            $cambios[] = $stripe ? 'Stripe de prueba' : 'Stripe REAL';
        }
        $verif = empty($d['correo_verificado']) ? 0 : 1;
        if ($verif !== ($antes['cuenta']['email_verificado_at'] !== null ? 1 : 0)) {
            $conn->query('UPDATE usuarios_perfil SET email_verificado_at=' . ($verif ? 'NOW()' : 'NULL') . ' WHERE id=' . $uid);
            if (!$verif) cp_borrar($conn, $uid, ['email_verificacion_tokens']);
            $cambios[] = $verif ? 'correo verificado' : 'correo sin verificar';
        }

        if ($cambios) {
            $txt = implode(', ', $cambios);
            $s = $conn->prepare('INSERT INTO cuentas_prueba_log (usuario_id, admin_id, cambios) VALUES (?, ?, ?)');
            $s->bind_param('iis', $uid, $adminId, $txt);
            $s->execute();
            $s->close();
        }
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
    return $cambios ? 'Listo: ' . implode(', ', $cambios) . '.' : 'No había nada que cambiar.';
}

function cp_bitacora(mysqli $conn, int $uid): array
{
    cp_asegurar_esquema($conn);
    $s = $conn->prepare('SELECT l.cambios, l.created_at, a.username_cache admin FROM cuentas_prueba_log l LEFT JOIN usuarios_perfil a ON a.id=l.admin_id WHERE l.usuario_id=? ORDER BY l.id DESC LIMIT 15');
    $s->bind_param('i', $uid);
    $s->execute();
    $r = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return $r;
}
