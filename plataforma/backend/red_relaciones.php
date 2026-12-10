<?php
/**
 * Arquitectura Red Arjuna v1.1.1 — fase 1, P1 + pendientes de P0
 * (incluido por backend/comisiones_planes.php).
 *
 * TODO va detrás de interruptores en comision_config (apagados por defecto):
 *   relaciones_v11      origen comercial manda en la atribución sin enlace
 *                       (en vez del patrocinio), el registro por enlace ya no
 *                       mete a nadie a la red, sumar por correo / enlace de
 *                       invitación crean una INVITACIÓN que la persona acepta,
 *                       y los promotores nuevos empiezan «invitados» hasta
 *                       aceptar los términos.
 *   reparto_compartido  70/30 entre origen y vendedor efectivo (requiere el
 *                       motor v1.1). El comprador puede invertirlo a 30/70.
 *   descuentos_promotor cupones de descuento y becas emitidos por promotores.
 *   recurrencia_activa  cada renovación cobrada de una membresía es una venta
 *                       nueva (requiere el motor v1.1).
 * Sin interruptor (solo registran datos o son del admin): el origen comercial
 * se REGISTRA siempre (sin efecto en dinero si relaciones_v11 está apagado),
 * el rango mínimo con motivo y vencimiento, y la migración de orígenes (botón).
 *
 * Origen comercial (comision_origenes): 0–1 por usuario, quién le presentó
 * Arjuna. No se sobrescribe por enlaces posteriores; solo el admin lo
 * reasigna con motivo (historial en comision_origenes_historial).
 * Patrocinio (red_patrocinios): la genealogía de promotores; con
 * relaciones_v11 solo nace de una invitación aceptada (o del admin).
 */

const RED11_ROLES_PROMOTOR = ['invitado' => 'Invitado', 'activo' => 'Activo', 'suspendido' => 'Suspendido', 'retirado' => 'Retirado'];
const RED11_INV_ESTADOS = ['pendiente' => 'Pendiente', 'aceptada' => 'Aceptada', 'rechazada' => 'Rechazada', 'expirada' => 'Expirada', 'cancelada' => 'Cancelada'];
const RED11_RANGOS_V11 = [
    1 => ['clave' => 'semilla', 'nombre' => 'Semilla'],
    2 => ['clave' => 'brote', 'nombre' => 'Brote'],
    3 => ['clave' => 'arbol', 'nombre' => 'Árbol'],
    4 => ['clave' => 'arboleda', 'nombre' => 'Arboleda'],
    5 => ['clave' => 'bosque', 'nombre' => 'Bosque'],
];

function red11_asegurar_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;
    $listo = true;
    $existe = static fn(string $t, string $c): bool => (bool) $conn->query("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='$t' AND COLUMN_NAME='$c'")->fetch_row();
    $indice = static fn(string $t, string $i): bool => (bool) $conn->query("SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='$t' AND INDEX_NAME='$i' LIMIT 1")->fetch_row();
    $teniaTerminos = $existe('comision_promotores', 'terminos_version');
    $sql = [
        "ALTER TABLE comision_config ADD COLUMN IF NOT EXISTS relaciones_v11 TINYINT(1) NOT NULL DEFAULT 0",
        "ALTER TABLE comision_config ADD COLUMN IF NOT EXISTS reparto_compartido TINYINT(1) NOT NULL DEFAULT 0",
        "ALTER TABLE comision_config ADD COLUMN IF NOT EXISTS reparto_origen_pct DECIMAL(5,2) NOT NULL DEFAULT 70.00",
        "ALTER TABLE comision_config ADD COLUMN IF NOT EXISTS descuentos_promotor TINYINT(1) NOT NULL DEFAULT 0",
        "ALTER TABLE comision_config ADD COLUMN IF NOT EXISTS descuento_promotor_max_pct DECIMAL(5,2) NOT NULL DEFAULT 0.00",
        "ALTER TABLE comision_config ADD COLUMN IF NOT EXISTS descuento_promotor_usos_max SMALLINT UNSIGNED NOT NULL DEFAULT 20",
        "ALTER TABLE comision_config ADD COLUMN IF NOT EXISTS descuento_promotor_dias_max SMALLINT UNSIGNED NOT NULL DEFAULT 30",
        "ALTER TABLE comision_config ADD COLUMN IF NOT EXISTS recurrencia_activa TINYINT(1) NOT NULL DEFAULT 0",
        "ALTER TABLE comision_config ADD COLUMN IF NOT EXISTS invitacion_dias SMALLINT UNSIGNED NOT NULL DEFAULT 30",
        "ALTER TABLE comision_config ADD COLUMN IF NOT EXISTS terminos_version VARCHAR(20) NOT NULL DEFAULT '2026-12'",
        "ALTER TABLE comision_config ADD COLUMN IF NOT EXISTS terminos_texto TEXT NULL",
        "ALTER TABLE comision_planes ADD COLUMN IF NOT EXISTS descuento_max_pct DECIMAL(5,2) NULL",
        "ALTER TABLE comision_promotores MODIFY estado ENUM('activo','bloqueado','invitado','suspendido','retirado') NOT NULL DEFAULT 'activo'",
        "ALTER TABLE comision_promotores ADD COLUMN IF NOT EXISTS terminos_version VARCHAR(20) NULL",
        "ALTER TABLE comision_promotores ADD COLUMN IF NOT EXISTS terminos_aceptados_at DATETIME NULL",
        "ALTER TABLE comision_promotores ADD COLUMN IF NOT EXISTS estado_motivo VARCHAR(255) NULL",
        "ALTER TABLE comision_promotores ADD COLUMN IF NOT EXISTS estado_cambiado_por INT UNSIGNED NULL",
        "ALTER TABLE comision_promotores ADD COLUMN IF NOT EXISTS estado_cambiado_at DATETIME NULL",
        "ALTER TABLE comision_promotores ADD COLUMN IF NOT EXISTS rango_minimo_motivo VARCHAR(255) NULL",
        "ALTER TABLE comision_promotores ADD COLUMN IF NOT EXISTS rango_minimo_vence DATETIME NULL",
        "ALTER TABLE comision_promotores ADD COLUMN IF NOT EXISTS rango_minimo_por INT UNSIGNED NULL",
        "ALTER TABLE comision_promotores ADD COLUMN IF NOT EXISTS rango_minimo_at DATETIME NULL",
        "ALTER TABLE comision_rangos ADD COLUMN IF NOT EXISTS clave VARCHAR(30) NULL",
        "ALTER TABLE comision_rangos ADD COLUMN IF NOT EXISTS logo VARCHAR(255) NULL",
        "ALTER TABLE cupones MODIFY origen ENUM('admin','incentivo_cuenta_nueva','promotor','beca') NOT NULL DEFAULT 'admin'",
        "ALTER TABLE cupones ADD COLUMN IF NOT EXISTS promotor_id INT UNSIGNED NULL",
        "ALTER TABLE cupones ADD COLUMN IF NOT EXISTS emitido_por INT UNSIGNED NULL",
        "ALTER TABLE cupones ADD COLUMN IF NOT EXISTS motivo VARCHAR(255) NULL",
        "ALTER TABLE cupones ADD KEY IF NOT EXISTS idx_cupones_promotor (promotor_id)",
        // Venta compartida (dos comisiones directas en una venta) y renovaciones
        // (varias ventas por suscripción): las llaves únicas incluyen ahora el
        // papel en el reparto y el id del cobro. '' = venta inicial de siempre.
        "ALTER TABLE comisiones ADD COLUMN IF NOT EXISTS reparto_rol ENUM('unico','origen','vendedor') NOT NULL DEFAULT 'unico'",
        "ALTER TABLE comisiones ADD COLUMN IF NOT EXISTS cobro_ref VARCHAR(100) NOT NULL DEFAULT ''",
        "ALTER TABLE comision_ventas ADD COLUMN IF NOT EXISTS cobro_ref VARCHAR(100) NOT NULL DEFAULT ''",
        "ALTER TABLE comision_ventas ADD COLUMN IF NOT EXISTS escenario VARCHAR(40) NULL",
        "ALTER TABLE comision_ventas ADD COLUMN IF NOT EXISTS origen_usuario_id INT UNSIGNED NULL",
        "ALTER TABLE comision_ventas ADD COLUMN IF NOT EXISTS vendedor_usuario_id INT UNSIGNED NULL",
        "ALTER TABLE comision_ventas ADD COLUMN IF NOT EXISTS eleccion_comprador VARCHAR(10) NULL",
        "ALTER TABLE comision_ventas ADD COLUMN IF NOT EXISTS cupon_id INT UNSIGNED NULL",
        "CREATE TABLE IF NOT EXISTS comision_origenes (usuario_id INT UNSIGNED NOT NULL PRIMARY KEY, referente_id INT UNSIGNED NOT NULL, modalidad ENUM('voluntaria','remunerada') NOT NULL DEFAULT 'voluntaria', fuente ENUM('enlace','compra','correo','admin','migracion') NOT NULL DEFAULT 'enlace', consentimiento ENUM('implicito','confirmado','rechazado') NOT NULL DEFAULT 'implicito', consentimiento_at DATETIME NULL, estado ENUM('vigente','revision') NOT NULL DEFAULT 'vigente', evidencia VARCHAR(255) NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, KEY idx_origen_referente (referente_id), KEY idx_origen_estado (estado), CONSTRAINT fk_origen_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil(id) ON DELETE CASCADE, CONSTRAINT fk_origen_referente FOREIGN KEY (referente_id) REFERENCES usuarios_perfil(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS comision_origenes_historial (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, usuario_id INT UNSIGNED NOT NULL, anterior_id INT UNSIGNED NULL, nuevo_id INT UNSIGNED NULL, cambio VARCHAR(40) NOT NULL, detalle VARCHAR(255) NULL, motivo TEXT NULL, actor_id INT UNSIGNED NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_oh_usuario (usuario_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS red_invitaciones (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, tipo ENUM('correo','enlace') NOT NULL DEFAULT 'correo', token_hash CHAR(64) NULL, padre_id BIGINT UNSIGNED NULL, patrocinador_id INT UNSIGNED NOT NULL, invitado_id INT UNSIGNED NULL, estado ENUM('pendiente','aceptada','rechazada','expirada','cancelada') NOT NULL DEFAULT 'pendiente', expira_at DATETIME NOT NULL, respondida_at DATETIME NULL, motivo VARCHAR(255) NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_inv_token (token_hash), KEY idx_inv_patro (patrocinador_id,created_at), KEY idx_inv_invitado (invitado_id,estado)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS comision_becas_cupo (promotor_id INT UNSIGNED NOT NULL PRIMARY KEY, cupo SMALLINT UNSIGNED NOT NULL DEFAULT 0, vigencia_hasta DATETIME NULL, motivo VARCHAR(255) NULL, autorizado_por INT UNSIGNED NULL, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ];
    foreach ($sql as $consulta) {
        if (!$conn->query($consulta)) throw new RuntimeException('No se pudo preparar la red v1.1: ' . $conn->error);
    }
    // Llaves únicas nuevas ANTES de quitar las viejas (los FK de pago_id las necesitan).
    $cambios = [
        ['comisiones', 'uq_com_pago_v11', "ALTER TABLE comisiones ADD UNIQUE KEY uq_com_pago_v11 (pago_id,nivel,reparto_rol)"],
        ['comisiones', 'uq_com_memb_v11', "ALTER TABLE comisiones ADD UNIQUE KEY uq_com_memb_v11 (membresia_suscripcion_id,cobro_ref,nivel,reparto_rol)"],
        ['comision_ventas', 'uq_ventas_memb_cobro', "ALTER TABLE comision_ventas ADD UNIQUE KEY uq_ventas_memb_cobro (membresia_suscripcion_id,cobro_ref)"],
    ];
    foreach ($cambios as [$t, $i, $q]) if (!$indice($t, $i) && !$conn->query($q)) throw new RuntimeException('No se pudo preparar la red v1.1: ' . $conn->error);
    foreach (['comisiones' => ['uq_comisiones_pago_nivel', 'uq_comisiones_membresia_nivel', 'uq_comisiones_pago', 'uq_comisiones_membresia'], 'comision_ventas' => ['uq_ventas_membresia']] as $t => $viejos) {
        foreach ($viejos as $i) if ($indice($t, $i)) $conn->query("ALTER TABLE $t DROP INDEX $i");
    }
    if (!$teniaTerminos) {
        // Una sola vez: quienes ya eran promotores quedan «legado» (no tienen
        // que volver a aceptar) y «bloqueado» pasa a «suspendido».
        $conn->query("UPDATE comision_promotores SET terminos_version='legado' WHERE terminos_version IS NULL");
        $conn->query("UPDATE comision_promotores SET estado='suspendido' WHERE estado='bloqueado'");
    }
    red3_asegurar_esquema($conn);
}

function red11_cfg(mysqli $conn): array
{
    return comisiones_config($conn);
}

function red11_flag(mysqli $conn, string $flag): bool
{
    $cfg = red11_cfg($conn);
    if (!(int) ($cfg['activo'] ?? 0)) return false;
    if (in_array($flag, ['reparto_compartido', 'recurrencia_activa'], true) && !(int) ($cfg['motor_planes'] ?? 0)) return false;
    return (bool) (int) ($cfg[$flag] ?? 0);
}

function red11_promotor_por_usuario(mysqli $conn, int $usuarioId): ?array
{
    $s = $conn->prepare('SELECT * FROM comision_promotores WHERE usuario_id=?');
    $s->bind_param('i', $usuarioId);
    $s->execute();
    $p = $s->get_result()->fetch_assoc();
    $s->close();
    return $p ?: null;
}

/* ───────────── Origen comercial ───────────── */

function red11_origen(mysqli $conn, int $usuarioId): ?array
{
    $s = $conn->prepare('SELECT * FROM comision_origenes WHERE usuario_id=?');
    $s->bind_param('i', $usuarioId);
    $s->execute();
    $o = $s->get_result()->fetch_assoc();
    $s->close();
    return $o ?: null;
}

function red11_origen_historial(mysqli $conn, int $usuarioId, ?int $anterior, ?int $nuevo, string $cambio, ?string $detalle, ?string $motivo, ?int $actor): void
{
    $s = $conn->prepare('INSERT INTO comision_origenes_historial (usuario_id,anterior_id,nuevo_id,cambio,detalle,motivo,actor_id) VALUES (?,?,?,?,?,?,?)');
    $s->bind_param('iiisssi', $usuarioId, $anterior, $nuevo, $cambio, $detalle, $motivo, $actor);
    $s->execute();
    $s->close();
}

/** Modalidad de un referente HOY: remunerada si es promotor activo con términos aceptados (o legado). */
function red11_modalidad_de(mysqli $conn, int $referenteId): string
{
    $p = red11_promotor_por_usuario($conn, $referenteId);
    return ($p && $p['estado'] === 'activo' && $p['terminos_version'] !== null) ? 'remunerada' : 'voluntaria';
}

/**
 * Registra el origen si la persona aún no tiene (nunca sobrescribe). Devuelve
 * true si lo creó. Sin efecto en dinero mientras relaciones_v11 esté apagado.
 */
function red11_origen_registrar(mysqli $conn, int $usuarioId, int $referenteId, string $fuente, ?string $evidencia = null, string $estado = 'vigente', ?int $actor = null): bool
{
    if ($usuarioId <= 0 || $referenteId <= 0 || $usuarioId === $referenteId) return false;
    $modalidad = red11_modalidad_de($conn, $referenteId);
    $s = $conn->prepare('INSERT IGNORE INTO comision_origenes (usuario_id,referente_id,modalidad,fuente,estado,evidencia) VALUES (?,?,?,?,?,?)');
    $s->bind_param('iissss', $usuarioId, $referenteId, $modalidad, $fuente, $estado, $evidencia);
    $s->execute();
    $nuevo = $s->affected_rows > 0;
    $s->close();
    if ($nuevo) red11_origen_historial($conn, $usuarioId, null, $referenteId, 'alta', $fuente . ' · ' . $modalidad, $evidencia, $actor);
    return $nuevo;
}

/** Referente (usuario) del enlace de referencia vigente, aunque aún no sea promotor activo (referente voluntario). */
function red11_referente_cookie(mysqli $conn, int $excluirUsuario = 0): ?int
{
    $codigo = comisiones_ref_cookie_codigo();
    if ($codigo === null) return null;
    $s = $conn->prepare("SELECT usuario_id FROM comision_promotores WHERE codigo=? AND estado IN ('activo','invitado')");
    $s->bind_param('s', $codigo);
    $s->execute();
    $id = (int) ($s->get_result()->fetch_row()[0] ?? 0);
    $s->close();
    return ($id && $id !== $excluirUsuario) ? $id : null;
}

/** Registro reciente con enlace → origen comercial (se llama desde red_asignar_desde_cookie). */
function red11_origen_desde_cookie(mysqli $conn, int $usuarioId): void
{
    $ref = red11_referente_cookie($conn, $usuarioId);
    if (!$ref || red11_origen($conn, $usuarioId)) return;
    $s = $conn->prepare('SELECT created_at >= NOW() - INTERVAL 2 DAY FROM usuarios_perfil WHERE id=?');
    $s->bind_param('i', $usuarioId);
    $s->execute();
    $nuevo = (int) ($s->get_result()->fetch_row()[0] ?? 0);
    $s->close();
    if ($nuevo) red11_origen_registrar($conn, $usuarioId, $ref, 'enlace', 'Registro con enlace de referencia ' . (comisiones_ref_cookie_codigo() ?? ''));
}

/** Clientes de la cartera de un referente (para Promueve y gana). */
function red11_cartera(mysqli $conn, int $referenteId): array
{
    $s = $conn->prepare("SELECT o.*, u.username_cache, u.email_cache FROM comision_origenes o JOIN usuarios_perfil u ON u.id=o.usuario_id WHERE o.referente_id=? ORDER BY o.created_at DESC LIMIT 300");
    $s->bind_param('i', $referenteId);
    $s->execute();
    $f = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return $f;
}

/**
 * Seguimiento de la cartera (pedido de promotores, 2026-12-10: «¿quién pagó y
 * quién no?»). Por cliente: lo que pagó, lo que empezó a pagar y no terminó,
 * transferencias en revisión, inscripciones sin pago (regalo, membresía o
 * hechas por Arjuna) y el estado de su membresía. Solo nombres de contenidos
 * y fechas, sin montos ni datos de pago.
 * Devuelve [usuario_id => [['tipo' => pagado|pendiente|revision|inscrito|membresia|vencida, 'texto' => …, 'fecha' => …], …]].
 */
function red11_cartera_seguimiento(mysqli $conn, array $usuarioIds): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $usuarioIds))));
    if (!$ids) return [];
    $in = implode(',', $ids);
    $out = array_fill_keys($ids, []);
    $nombre = "COALESCE(c.titulo, e.titulo, pr.nombre, 'Compra')";
    $pagados = []; // usuario => [clave de contenido => true]
    $filas = $conn->query("SELECT p.usuario_id, p.estado, p.metodo_pago, COALESCE(p.fecha_pago, p.created_at) fecha,
            CONCAT(IF(p.curso_id IS NOT NULL,'c',IF(p.evento_id IS NOT NULL,'e','p')), COALESCE(p.curso_id,p.evento_id,p.producto_id,0)) clave, $nombre nombre
        FROM pagos p LEFT JOIN cursos c ON c.id=p.curso_id LEFT JOIN eventos e ON e.id=p.evento_id LEFT JOIN productos pr ON pr.id=p.producto_id
        WHERE p.usuario_id IN ($in) AND p.estado IN ('confirmado','pendiente') ORDER BY fecha DESC")->fetch_all(MYSQLI_ASSOC);
    foreach ($filas as $f) if ($f['estado'] === 'confirmado') $pagados[(int) $f['usuario_id']][$f['clave']] = true;
    $vistos = [];
    foreach ($filas as $f) {
        $u = (int) $f['usuario_id'];
        $k = $u . ':' . $f['clave'];
        if (isset($vistos[$k])) continue; // la más reciente por contenido
        $vistos[$k] = true;
        if ($f['estado'] === 'confirmado') $out[$u][] = ['tipo' => 'pagado', 'texto' => 'Pagó ' . $f['nombre'], 'fecha' => $f['fecha']];
        elseif (!empty($pagados[$u][$f['clave']])) continue;
        elseif ($f['metodo_pago'] === 'transferencia') $out[$u][] = ['tipo' => 'revision', 'texto' => 'Transferencia en revisión: ' . $f['nombre'], 'fecha' => $f['fecha']];
        else $out[$u][] = ['tipo' => 'pendiente', 'texto' => 'Empezó a pagar y no terminó: ' . $f['nombre'], 'fecha' => $f['fecha']];
    }
    // Inscripciones sin un pago confirmado del mismo contenido (regalo, membresía o hechas por Arjuna).
    $insc = $conn->query("SELECT i.usuario_id, CONCAT('e', i.evento_id) clave, e.titulo nombre, i.regalo_id, i.metodo, i.created_at fecha FROM evento_inscripciones i JOIN eventos e ON e.id=i.evento_id WHERE i.usuario_id IN ($in) AND i.estado <> 'cancelado'
        UNION ALL SELECT i.usuario_id, CONCAT('c', i.curso_id), c.titulo, i.regalo_id, i.metodo, i.created_at FROM curso_inscripciones i JOIN cursos c ON c.id=i.curso_id WHERE i.usuario_id IN ($in)")->fetch_all(MYSQLI_ASSOC);
    foreach ($insc as $f) {
        $u = (int) $f['usuario_id'];
        if (!empty($pagados[$u][$f['clave']])) continue;
        $como = $f['regalo_id'] ? 'por regalo' : ($f['metodo'] === 'membresia_regular' ? 'con su membresía' : ($f['metodo'] === 'manual' ? 'por Arjuna' : ''));
        $out[$u][] = ['tipo' => 'inscrito', 'texto' => 'Inscrito(a)' . ($como !== '' ? ' ' . $como : '') . ': ' . $f['nombre'], 'fecha' => $f['fecha']];
    }
    // Membresía: solo la suscripción más reciente.
    $memb = $conn->query("SELECT s.usuario_id, s.estado, m.nombre, s.created_at fecha FROM membresia_suscripciones s JOIN membresias m ON m.id=s.membresia_id
        WHERE s.usuario_id IN ($in) AND s.id = (SELECT MAX(s2.id) FROM membresia_suscripciones s2 WHERE s2.usuario_id=s.usuario_id)")->fetch_all(MYSQLI_ASSOC);
    foreach ($memb as $f) {
        [$tipo, $txt] = match ($f['estado']) {
            'activa', 'gracia' => ['pagado', 'Membresía activa: '],
            'pendiente' => ['pendiente', 'Membresía con pago pendiente: '],
            default => ['vencida', 'Membresía ' . ($f['estado'] === 'cancelada' ? 'cancelada' : 'vencida') . ': '],
        };
        $out[(int) $f['usuario_id']][] = ['tipo' => $tipo, 'texto' => $txt . $f['nombre'], 'fecha' => $f['fecha']];
    }
    return $out;
}

/**
 * Migración (botón del admin, idempotente): crea orígenes desde la red
 * histórica solo con evidencia. Patrocinio por enlace → vigente; por admin →
 * vigente (lo decidió administración); por correo → «revision» (ambiguo: la
 * líder lo sumó, no necesariamente lo presentó). No toca patrocinios.
 */
function red11_migrar_origenes(mysqli $conn, int $adminId): array
{
    $res = ['vigente' => 0, 'revision' => 0, 'existentes' => 0];
    foreach ($conn->query('SELECT usuario_id, patrocinador_id, origen, created_at FROM red_patrocinios')->fetch_all(MYSQLI_ASSOC) as $r) {
        $estado = $r['origen'] === 'correo' ? 'revision' : 'vigente';
        $ok = red11_origen_registrar($conn, (int) $r['usuario_id'], (int) $r['patrocinador_id'], 'migracion', 'red_patrocinios.' . $r['origen'] . ' (' . $r['created_at'] . ')', $estado, $adminId);
        $ok ? $res[$estado]++ : $res['existentes']++;
    }
    comisiones_auditar($conn, $adminId, 'origenes_migrar', 'comision_origenes', null, 'Migración desde red_patrocinios', $res);
    return $res;
}

/* ───────────── Términos y estados de rol del promotor ───────────── */

function red11_terminos_texto(array $cfg): string
{
    $t = trim((string) ($cfg['terminos_texto'] ?? ''));
    return $t !== '' ? $t : "Al activar tu cuenta de promotor(a) remunerado(a) aceptas que:\n• Las comisiones se calculan sobre ventas reales efectivamente cobradas (sin IVA) y según el plan vigente al momento de cada venta.\n• No se paga por incorporar personas ni por tus propias compras.\n• Las comisiones pasan por un periodo de retención; reembolsos y contracargos las reducen o cancelan.\n• Arjuna puede suspender la cuenta ante uso indebido; lo ya devengado se conserva conforme a estos términos.\n(Texto provisional, pendiente de revisión jurídica.)";
}

function red11_aceptar_terminos(mysqli $conn, int $usuarioId): void
{
    $cfg = red11_cfg($conn);
    $p = comisiones_obtener_o_crear_promotor($conn, $usuarioId);
    if (in_array($p['estado'], ['suspendido', 'retirado', 'bloqueado'], true)) throw new RuntimeException('Tu cuenta de promotor(a) no está disponible. Escríbenos si crees que es un error.');
    $version = (string) $cfg['terminos_version'];
    $s = $conn->prepare("UPDATE comision_promotores SET terminos_version=?, terminos_aceptados_at=NOW(), estado=IF(estado='invitado','activo',estado) WHERE id=?");
    $s->bind_param('si', $version, $p['id']);
    $s->execute();
    $s->close();
    // Sus referencias previas como voluntario(a) no se vuelven remuneradas solas (no retroactivo).
    if (function_exists('red3_marcar_alta')) red3_marcar_alta($conn, $usuarioId, red_patrocinador_id($conn, $usuarioId, true) === null ? 'independiente' : 'invitacion', false);
    comisiones_auditar($conn, $usuarioId, 'terminos_aceptar', 'comision_promotores', (int) $p['id'], null, ['version' => $version]);
}

function red11_cambiar_estado_promotor(mysqli $conn, int $promotorId, string $estado, string $motivo, int $adminId): void
{
    if (!isset(RED11_ROLES_PROMOTOR[$estado])) throw new RuntimeException('Estado no válido.');
    $motivo = trim($motivo);
    if ($motivo === '') throw new RuntimeException('Escribe el motivo del cambio de estado.');
    $s = $conn->prepare('SELECT estado FROM comision_promotores WHERE id=?');
    $s->bind_param('i', $promotorId);
    $s->execute();
    $antes = $s->get_result()->fetch_row()[0] ?? null;
    $s->close();
    if ($antes === null) throw new RuntimeException('No existe ese promotor.');
    if (red3_on($conn)) {
        red3_no_propio($adminId, red3_usuario_de_promotor($conn, $promotorId), 'cambios comerciales a tu favor');
        if ($estado === 'activo' && in_array($antes, ['invitado', 'retirado'], true)) throw new RuntimeException('El alta comercial corresponde a la aceptación voluntaria de la persona, no al administrador.');
    }
    $m = mb_substr($motivo, 0, 255);
    $s = $conn->prepare('UPDATE comision_promotores SET estado=?, estado_motivo=?, estado_cambiado_por=?, estado_cambiado_at=NOW() WHERE id=?');
    $s->bind_param('ssii', $estado, $m, $adminId, $promotorId);
    $s->execute();
    $s->close();
    comisiones_auditar($conn, $adminId, 'promotor_estado', 'comision_promotores', $promotorId, $motivo, ['antes' => $antes, 'despues' => $estado]);
    if (red3_on($conn) && in_array($antes, ['suspendido', 'bloqueado'], true) && $estado === 'activo') {
        $n = red3_reserva_a_retencion($conn, $promotorId);
        if ($n) comisiones_auditar($conn, $adminId, 'reserva_a_retencion', 'comision_promotores', $promotorId, $motivo, ['movimientos' => $n]);
    }
}

/* ───────────── Rango mínimo con motivo y vencimiento ───────────── */

function red11_rango_minimo(mysqli $conn, int $promotorId, ?int $rangoId, string $motivo, ?string $vence, int $adminId): void
{
    $motivo = trim($motivo);
    if (red3_on($conn)) red3_no_propio($adminId, red3_usuario_de_promotor($conn, $promotorId), 'tu propio rango mínimo');
    if ($rangoId && $motivo === '') throw new RuntimeException('Escribe el motivo del rango mínimo.');
    $venceDt = null;
    if ($rangoId && $vence) {
        $ts = strtotime($vence . (strlen($vence) <= 10 ? ' 23:59:59' : ''));
        if (!$ts || $ts <= time()) throw new RuntimeException('La fecha de vencimiento debe ser futura.');
        $venceDt = date('Y-m-d H:i:s', $ts);
    }
    $s = $conn->prepare('SELECT rango_minimo_id FROM comision_promotores WHERE id=?');
    $s->bind_param('i', $promotorId);
    $s->execute();
    $antes = $s->get_result()->fetch_row()[0] ?? null;
    $s->close();
    $m = $rangoId ? mb_substr($motivo, 0, 255) : null;
    $por = $rangoId ? $adminId : null;
    $s = $conn->prepare('UPDATE comision_promotores SET rango_minimo_id=?, rango_minimo_motivo=?, rango_minimo_vence=?, rango_minimo_por=?, rango_minimo_at=IF(? IS NULL,NULL,NOW()) WHERE id=?');
    $s->bind_param('issiii', $rangoId, $m, $venceDt, $por, $rangoId, $promotorId);
    $s->execute();
    $s->close();
    comisiones_auditar($conn, $adminId, 'rango_minimo', 'comision_promotores', $promotorId, $motivo ?: 'Se quitó el rango mínimo', ['antes' => $antes, 'despues' => $rangoId, 'vence' => $venceDt]);
}

/* ───────────── Invitaciones al equipo (patrocinio con aceptación) ───────────── */

function red11_inv_expirar(mysqli $conn): void
{
    $conn->query("UPDATE red_invitaciones SET estado='expirada' WHERE estado='pendiente' AND expira_at<NOW()");
}

/** ¿Puede $invitado entrar al equipo de $patrocinador? Devuelve '' o el motivo (solo para uso interno/admin). */
function red11_inv_impedimento(mysqli $conn, int $patrocinadorId, int $invitadoId): string
{
    if ($invitadoId === $patrocinadorId) return 'propio';
    $s = $conn->prepare('SELECT rol, activo FROM usuarios_perfil WHERE id=?');
    $s->bind_param('i', $invitadoId);
    $s->execute();
    $u = $s->get_result()->fetch_assoc();
    $s->close();
    if (!$u || !(int) $u['activo']) return 'sin_cuenta';
    if ($u['rol'] === 'admin' && !red3_on($conn)) return 'admin';
    if (red_patrocinador_id($conn, $invitadoId, true) !== null) return 'ya_tiene_equipo';
    if (red_es_ancestro($conn, $invitadoId, $patrocinadorId)) return 'ciclo';
    return '';
}

function red11_inv_hoy(mysqli $conn, int $patrocinadorId): int
{
    $s = $conn->prepare("SELECT COUNT(*) FROM red_invitaciones WHERE patrocinador_id=? AND tipo='correo' AND padre_id IS NULL AND created_at >= NOW() - INTERVAL 1 DAY");
    $s->bind_param('i', $patrocinadorId);
    $s->execute();
    $n = (int) $s->get_result()->fetch_row()[0];
    $s->close();
    return $n;
}

/**
 * Invitación por correo EXACTO. Desde 2026-12-09 (pedido del usuario) la
 * respuesta dice claramente qué pasó: enviada, no existe esa cuenta, ya tiene
 * equipo, etc. Antes era genérica para no revelar quién está registrado; el
 * límite de 20 intentos / 24 h (que cuentan también los fallidos) acota eso.
 */
function red11_invitar_por_correo(mysqli $conn, int $patrocinadorId, string $correo): string
{
    red11_inv_expirar($conn);
    $correo = mb_strtolower(trim($correo));
    if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Escribe el correo completo de la persona.');
    if (red11_inv_hoy($conn, $patrocinadorId) >= RED_SUMAS_POR_DIA) throw new RuntimeException('Llegaste al máximo de ' . RED_SUMAS_POR_DIA . ' invitaciones en 24 horas. Intenta mañana.');
    $s = $conn->prepare('SELECT id FROM usuarios_perfil WHERE LOWER(email_cache)=? LIMIT 1');
    $s->bind_param('s', $correo);
    $s->execute();
    $invitado = (int) ($s->get_result()->fetch_row()[0] ?? 0);
    $s->close();
    $dias = max(1, (int) red11_cfg($conn)['invitacion_dias']);
    $vence = date('Y-m-d H:i:s', time() + $dias * 86400);
    $impedimento = $invitado ? red11_inv_impedimento($conn, $patrocinadorId, $invitado) : 'sin_cuenta';
    // Se registra el intento aunque no proceda (cuenta para el límite de 24 h).
    if ($impedimento !== '') {
        $s = $conn->prepare("INSERT INTO red_invitaciones (tipo,patrocinador_id,invitado_id,estado,expira_at,respondida_at,motivo) VALUES ('correo',?,NULL,'cancelada',?,NOW(),?)");
        $s->bind_param('iss', $patrocinadorId, $vence, $impedimento);
        $s->execute();
        $s->close();
        throw new RuntimeException([
            'sin_cuenta' => 'No se envió: no existe ninguna Cuenta Arjuna con el correo ' . $correo . '. Revisa que esté bien escrito o compártele tu enlace para invitar (con él se registra y queda en tu equipo).',
            'propio' => 'No se envió: ese es tu propio correo.',
            'admin' => 'No se envió: esa cuenta no puede unirse a un equipo.',
            'ya_tiene_equipo' => 'No se envió: esa persona ya forma parte de un equipo.',
            'ciclo' => 'No se envió: esa persona está arriba de ti en tu red, así que no puede unirse a tu equipo.',
        ][$impedimento] ?? 'No se envió: esa cuenta no puede recibir invitaciones a un equipo.');
    }
    // Sin solicitudes simultáneas incompatibles: una pendiente por persona.
    $s = $conn->prepare("SELECT patrocinador_id FROM red_invitaciones WHERE invitado_id=? AND estado='pendiente' LIMIT 1");
    $s->bind_param('i', $invitado);
    $s->execute();
    $pend = $s->get_result()->fetch_row();
    $s->close();
    if ($pend) {
        $s = $conn->prepare("INSERT INTO red_invitaciones (tipo,patrocinador_id,invitado_id,estado,expira_at,respondida_at,motivo) VALUES ('correo',?,NULL,'cancelada',?,NOW(),'pendiente_previa')");
        $s->bind_param('is', $patrocinadorId, $vence);
        $s->execute();
        $s->close();
        throw new RuntimeException((int) $pend[0] === $patrocinadorId
            ? 'Ya le habías enviado una invitación que sigue pendiente; la verás en «Invitaciones enviadas».'
            : 'No se envió: esa persona ya tiene otra invitación a un equipo pendiente de responder.');
    }
    $s = $conn->prepare("INSERT INTO red_invitaciones (tipo,patrocinador_id,invitado_id,estado,expira_at) VALUES ('correo',?,?,'pendiente',?)");
    $s->bind_param('iis', $patrocinadorId, $invitado, $vence);
    $s->execute();
    $s->close();
    red11_inv_avisar($conn, $invitado, $patrocinadorId, $vence);
    return 'Invitación enviada a ' . red_nombre_usuario($conn, $invitado) . ' (' . $correo . '). Le llegó un aviso en la plataforma y un correo; la verás en «Invitaciones enviadas» hasta que responda.';
}

/** Correo de una cuenta (email_cache). */
function red11_correo_de(mysqli $conn, int $usuarioId): string
{
    $s = $conn->prepare('SELECT email_cache FROM usuarios_perfil WHERE id=?');
    $s->bind_param('i', $usuarioId);
    $s->execute();
    $c = (string) ($s->get_result()->fetch_row()[0] ?? '');
    $s->close();
    return $c;
}

/**
 * Invitación por correo creada → la persona invitada recibe notificación en la
 * plataforma y un correo para confirmarla (aceptar o rechazar en su panel).
 * Un fallo de correo nunca rompe la invitación (queda en notificaciones_log).
 */
function red11_inv_avisar(mysqli $conn, int $invitadoId, int $patrocinadorId, string $vence): void
{
    $nombre = red_nombre_usuario($conn, $patrocinadorId);
    $url = BASE_URL . '/panel/dashboard.php?action=comisiones#redInvitaciones';
    if (function_exists('notificacion_crear')) {
        // El título lleva el nombre: la campana solo muestra el título (pedido 2026-12-09).
        notificacion_crear($invitadoId, 'aviso_admin', $nombre . ' te invitó a su equipo', $nombre . ' te invitó a su equipo de promotores en Arjuna. Confirma si aceptas.', $url);
    }
    try {
        require_once __DIR__ . '/mailer.php';
        $correo = red11_correo_de($conn, $invitadoId);
        if ($correo === '' || !function_exists('enviar_email')) return;
        $html = plantilla_email(
            'Te invitaron a un equipo en Arjuna',
            '<p><strong>' . htmlspecialchars($nombre, ENT_QUOTES) . '</strong> te invitó a formar parte de su equipo de promotores en Arjuna.</p>'
            . '<p>Tú decides: entra a tu panel para <strong>aceptar o rechazar</strong> la invitación. Vence el ' . date('d/m/Y', strtotime($vence)) . '.</p>'
            . '<p style="color:#666;font-size:13px;">Si no conoces a esta persona, ignora este correo: no se hará ningún cambio en tu cuenta.</p>',
            'Ver invitación',
            $url
        );
        enviar_email($invitadoId, $correo, $nombre . ' te invitó a su equipo en Arjuna', $html, 'red_invitacion');
    } catch (Throwable $e) {
        error_log('red11_inv_avisar: ' . $e->getMessage());
    }
}

/** Invitación aceptada → aviso (plataforma + correo) a quien invitó. */
function red11_inv_avisar_aceptada(mysqli $conn, int $patrocinadorId, int $invitadoId): void
{
    $nombre = red_nombre_usuario($conn, $invitadoId);
    $url = BASE_URL . '/panel/dashboard.php?action=comisiones#comisionesRed';
    if (function_exists('notificacion_crear')) {
        notificacion_crear($patrocinadorId, 'aviso_admin', 'Aceptaron tu invitación', $nombre . ' aceptó unirse a tu equipo.', $url);
    }
    try {
        require_once __DIR__ . '/mailer.php';
        $correo = red11_correo_de($conn, $patrocinadorId);
        if ($correo === '' || !function_exists('enviar_email')) return;
        $html = plantilla_email('Aceptaron tu invitación', '<p><strong>' . htmlspecialchars($nombre, ENT_QUOTES) . '</strong> aceptó unirse a tu equipo en Arjuna.</p>', 'Ver mi equipo', $url);
        enviar_email($patrocinadorId, $correo, $nombre . ' se unió a tu equipo en Arjuna', $html, 'red_invitacion_aceptada');
    } catch (Throwable $e) {
        error_log('red11_inv_avisar_aceptada: ' . $e->getMessage());
    }
}

/** Enlace de invitación comercial (distinto del de referencia): uno vigente por patrocinador. */
function red11_inv_enlace(mysqli $conn, int $patrocinadorId, bool $renovar = false): string
{
    red11_inv_expirar($conn);
    if ($renovar) {
        $s = $conn->prepare("UPDATE red_invitaciones SET estado='cancelada', respondida_at=NOW(), motivo='renovado' WHERE patrocinador_id=? AND tipo='enlace' AND padre_id IS NULL AND estado='pendiente'");
        $s->bind_param('i', $patrocinadorId);
        $s->execute();
        $s->close();
    }
    // El token solo se guarda como hash: se muestra una vez y se vuelve a generar si hace falta.
    $token = $_SESSION['red11_inv_token'][$patrocinadorId] ?? null;
    if ($token) {
        $h = hash('sha256', $token);
        $s = $conn->prepare("SELECT 1 FROM red_invitaciones WHERE token_hash=? AND estado='pendiente' AND expira_at>NOW()");
        $s->bind_param('s', $h);
        $s->execute();
        $vivo = (bool) $s->get_result()->fetch_row();
        $s->close();
        if ($vivo) return rtrim(SITE_URL, '/') . '/index.php?inv=' . $token;
    }
    $s = $conn->prepare("UPDATE red_invitaciones SET estado='cancelada', respondida_at=NOW(), motivo='reemplazado' WHERE patrocinador_id=? AND tipo='enlace' AND padre_id IS NULL AND estado='pendiente'");
    $s->bind_param('i', $patrocinadorId);
    $s->execute();
    $s->close();
    $token = bin2hex(random_bytes(16));
    $h = hash('sha256', $token);
    $vence = date('Y-m-d H:i:s', time() + max(1, (int) red11_cfg($conn)['invitacion_dias']) * 86400);
    $s = $conn->prepare("INSERT INTO red_invitaciones (tipo,token_hash,patrocinador_id,estado,expira_at) VALUES ('enlace',?,?,'pendiente',?)");
    $s->bind_param('sis', $h, $patrocinadorId, $vence);
    $s->execute();
    $s->close();
    $_SESSION['red11_inv_token'][$patrocinadorId] = $token;
    return rtrim(SITE_URL, '/') . '/index.php?inv=' . $token;
}

/** index.php?inv=TOKEN → se recuerda en sesión para mostrar la invitación al entrar. */
function red11_capturar_invitacion(): void
{
    $t = preg_replace('/[^a-f0-9]/', '', (string) ($_GET['inv'] ?? ''));
    if (strlen($t) === 32) $_SESSION['red11_inv_pendiente'] = $t;
}

/** Invitaciones pendientes que la persona puede responder (correo + enlace abierto en esta sesión). */
function red11_inv_recibidas(mysqli $conn, int $usuarioId): array
{
    red11_inv_expirar($conn);
    $s = $conn->prepare("SELECT i.*, 'correo' via FROM red_invitaciones i WHERE i.invitado_id=? AND i.estado='pendiente' AND i.tipo='correo' ORDER BY i.created_at DESC");
    $s->bind_param('i', $usuarioId);
    $s->execute();
    $lista = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    $t = $_SESSION['red11_inv_pendiente'] ?? null;
    if ($t) {
        $h = hash('sha256', $t);
        $s = $conn->prepare("SELECT i.*, 'enlace' via FROM red_invitaciones i WHERE i.token_hash=? AND i.estado='pendiente' AND i.expira_at>NOW()");
        $s->bind_param('s', $h);
        $s->execute();
        $e = $s->get_result()->fetch_assoc();
        $s->close();
        if ($e && (int) $e['patrocinador_id'] !== $usuarioId && red_patrocinador_id($conn, $usuarioId) === null) $lista[] = $e;
        elseif (!$e) unset($_SESSION['red11_inv_pendiente']);
    }
    foreach ($lista as &$i) $i['patrocinador_nombre'] = red_nombre_usuario($conn, (int) $i['patrocinador_id']);
    return $lista;
}

function red11_inv_responder(mysqli $conn, int $usuarioId, int $invId, bool $acepta): string
{
    red11_inv_expirar($conn);
    $s = $conn->prepare("SELECT * FROM red_invitaciones WHERE id=? AND estado='pendiente' AND expira_at>NOW()");
    $s->bind_param('i', $invId);
    $s->execute();
    $inv = $s->get_result()->fetch_assoc();
    $s->close();
    if (!$inv) throw new RuntimeException('Esa invitación ya no está vigente.');
    $esEnlace = $inv['tipo'] === 'enlace';
    if (!$esEnlace && (int) $inv['invitado_id'] !== $usuarioId) throw new RuntimeException('Esa invitación no es para tu cuenta.');
    if ($esEnlace && !hash_equals((string) $inv['token_hash'], hash('sha256', (string) ($_SESSION['red11_inv_pendiente'] ?? '')))) throw new RuntimeException('Abre de nuevo el enlace de invitación.');
    $patro = (int) $inv['patrocinador_id'];
    $nombre = red_nombre_usuario($conn, $patro);
    if (!$acepta) {
        if ($esEnlace) {
            unset($_SESSION['red11_inv_pendiente']);
            $s = $conn->prepare("INSERT INTO red_invitaciones (tipo,padre_id,patrocinador_id,invitado_id,estado,expira_at,respondida_at) VALUES ('enlace',?,?,?,'rechazada',NOW(),NOW())");
            $s->bind_param('iii', $inv['id'], $patro, $usuarioId);
        } else {
            $s = $conn->prepare("UPDATE red_invitaciones SET estado='rechazada', respondida_at=NOW() WHERE id=?");
            $s->bind_param('i', $invId);
        }
        $s->execute();
        $s->close();
        return 'Rechazaste la invitación de ' . $nombre . '.';
    }
    $imp = red11_inv_impedimento($conn, $patro, $usuarioId);
    if ($imp === 'ya_tiene_equipo') throw new RuntimeException('Ya formas parte de un equipo. Si necesitas cambiarte, escríbenos.');
    if ($imp !== '') throw new RuntimeException('No es posible unirte a ese equipo. Escríbenos si crees que es un error.');
    red_asignar($conn, $usuarioId, $patro, $esEnlace ? 'enlace' : 'correo', $usuarioId);
    if ($esEnlace) {
        unset($_SESSION['red11_inv_pendiente']);
        $s = $conn->prepare("INSERT INTO red_invitaciones (tipo,padre_id,patrocinador_id,invitado_id,estado,expira_at,respondida_at) VALUES ('enlace',?,?,?,'aceptada',NOW(),NOW())");
        $s->bind_param('iii', $inv['id'], $patro, $usuarioId);
    } else {
        $s = $conn->prepare("UPDATE red_invitaciones SET estado='aceptada', respondida_at=NOW() WHERE id=?");
        $s->bind_param('i', $invId);
    }
    $s->execute();
    $s->close();
    // Otras invitaciones pendientes para esta persona dejan de tener sentido.
    $s = $conn->prepare("UPDATE red_invitaciones SET estado='cancelada', respondida_at=NOW(), motivo='aceptó otra' WHERE invitado_id=? AND estado='pendiente'");
    $s->bind_param('i', $usuarioId);
    $s->execute();
    $s->close();
    red11_inv_avisar_aceptada($conn, $patro, $usuarioId);
    return 'Ya formas parte del equipo de ' . $nombre . '.';
}

function red11_inv_enviadas(mysqli $conn, int $patrocinadorId): array
{
    red11_inv_expirar($conn);
    $s = $conn->prepare("SELECT i.*, u.username_cache invitado_nombre FROM red_invitaciones i LEFT JOIN usuarios_perfil u ON u.id=i.invitado_id WHERE i.patrocinador_id=? AND i.invitado_id IS NOT NULL ORDER BY i.created_at DESC LIMIT 50");
    $s->bind_param('i', $patrocinadorId);
    $s->execute();
    $f = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return $f;
}

function red11_inv_cancelar(mysqli $conn, int $patrocinadorId, int $invId): void
{
    $s = $conn->prepare("UPDATE red_invitaciones SET estado='cancelada', respondida_at=NOW(), motivo='cancelada por quien invitó' WHERE id=? AND patrocinador_id=? AND estado='pendiente'");
    $s->bind_param('ii', $invId, $patrocinadorId);
    $s->execute();
    $s->close();
}

/* ───────────── Atribución: origen, vendedor efectivo y reparto ───────────── */

function red11_promotor_elegible(?array $p): bool
{
    return $p && ($p['estado'] ?? '') === 'activo';
}

/**
 * Quién cobra la directa de una venta. Devuelve:
 *   promotor  fila del promotor cuya cadena indirecta se usa (o null = nadie),
 *   reparto   null o ['origen' => ?promotor, 'vendedor' => promotor, 'pct_origen' => %, 'eleccion' => 'origen'|'vendedor']
 *             (con 'origen' null = porción del origen no devengada: suspendido),
 *   detalle   para la instantánea (escenario, ids, modalidad, cupón).
 * Con relaciones_v11 apagado se comporta como siempre (enlace → patrocinio),
 * salvo el cupón de promotor (que solo existe con descuentos_promotor).
 */
function comisiones_atribucion(mysqli $conn, int $compradorId, string $tipo, int $itemId, ?int $cuponId = null, bool $renovacion = false): array
{
    $cfg = comisiones_config($conn);
    $vacio = ['promotor' => null, 'reparto' => null, 'detalle' => ['escenario' => 'sin_beneficiario']];
    if (!(int) $cfg['activo']) return $vacio;
    // Vendedor efectivo: enlace vigente o cupón del promotor (nunca en renovaciones).
    $vendedor = null;
    $via = null;
    if (!$renovacion) {
        $codigo = comisiones_ref_cookie_codigo();
        if ($codigo !== null) {
            $s = $conn->prepare("SELECT * FROM comision_promotores WHERE codigo=? AND usuario_id<>?");
            $s->bind_param('si', $codigo, $compradorId);
            $s->execute();
            $vendedor = $s->get_result()->fetch_assoc() ?: null;
            $s->close();
            if ($vendedor) $via = 'enlace';
        }
        if (!$vendedor && $cuponId) {
            $s = $conn->prepare("SELECT p.* FROM cupones c JOIN comision_promotores p ON p.id=c.promotor_id WHERE c.id=? AND c.origen='promotor' AND p.usuario_id<>?");
            $s->bind_param('ii', $cuponId, $compradorId);
            $s->execute();
            $vendedor = $s->get_result()->fetch_assoc() ?: null;
            $s->close();
            if ($vendedor) $via = 'cupon';
        }
    }
    if (!(int) ($cfg['relaciones_v11'] ?? 0)) {
        // Comportamiento de siempre: el enlace (o cupón) manda; si no, cliente permanente.
        if ($vendedor && red11_promotor_elegible($vendedor)) return ['promotor' => $vendedor, 'reparto' => null, 'detalle' => ['escenario' => 'vendedor', 'via' => $via, 'vendedor_usuario_id' => (int) $vendedor['usuario_id']]];
        if ($renovacion) return $vacio;
        $p = comisiones_promotor_atribuido($conn, $compradorId);
        return $p ? ['promotor' => $p, 'reparto' => null, 'detalle' => ['escenario' => 'cliente_permanente', 'vendedor_usuario_id' => (int) $p['usuario_id']]] : $vacio;
    }
    // Origen comercial (se registra con el primer vendedor si no había).
    $origen = red11_origen($conn, $compradorId);
    if (!$origen && $vendedor && !$renovacion) {
        red11_origen_registrar($conn, $compradorId, (int) $vendedor['usuario_id'], 'compra', 'Primera compra con ' . $via);
        $origen = red11_origen($conn, $compradorId);
    }
    $origenProm = null;
    $origenElegible = false;
    $origenSuspendido = false;
    if ($origen && $origen['estado'] === 'vigente') {
        $origenProm = red11_promotor_por_usuario($conn, (int) $origen['referente_id']);
        $origenElegible = $origen['modalidad'] === 'remunerada' && red11_promotor_elegible($origenProm);
        $origenSuspendido = $origen['modalidad'] === 'remunerada' && $origenProm && in_array($origenProm['estado'], ['suspendido', 'bloqueado'], true);
    }
    // v3 (DO04): el origen suspendido sigue participando; lo que genere queda en reserva condicional.
    if ($origenSuspendido && red3_on($conn)) {
        $origenElegible = true;
        $origenSuspendido = false;
    }
    $vendedorElegible = red11_promotor_elegible($vendedor);
    $det = ['via' => $via, 'origen_usuario_id' => $origen ? (int) $origen['referente_id'] : null, 'origen_modalidad' => $origen['modalidad'] ?? null, 'origen_estado' => $origenProm['estado'] ?? null, 'vendedor_usuario_id' => $vendedor ? (int) $vendedor['usuario_id'] : null];
    $mismo = $vendedor && $origenProm && (int) $vendedor['id'] === (int) $origenProm['id'];
    if ($origenElegible && (!$vendedor || $mismo || !$vendedorElegible)) return ['promotor' => $origenProm, 'reparto' => null, 'detalle' => $det + ['escenario' => $mismo ? 'origen_y_vendedor' : 'origen_sin_enlace']];
    if ($vendedorElegible && ($origenElegible || $origenSuspendido) && red11_flag($conn, 'reparto_compartido')) {
        $eleccion = $_SESSION['reparto_eleccion'][$tipo . ':' . $itemId] ?? 'origen';
        $eleccion = $eleccion === 'vendedor' ? 'vendedor' : 'origen';
        $pctO = max(0.0, min(100.0, (float) $cfg['reparto_origen_pct']));
        if ($eleccion === 'vendedor') $pctO = 100.0 - $pctO;
        return ['promotor' => $vendedor, 'reparto' => ['origen' => $origenElegible ? $origenProm : null, 'origen_usuario_id' => (int) $origen['referente_id'], 'vendedor' => $vendedor, 'pct_origen' => $pctO, 'eleccion' => $eleccion], 'detalle' => $det + ['escenario' => $origenElegible ? 'compartida' : 'compartida_origen_suspendido', 'eleccion' => $eleccion, 'pct_origen' => $pctO]];
    }
    if ($vendedorElegible) return ['promotor' => $vendedor, 'reparto' => null, 'detalle' => $det + ['escenario' => $origen ? ($origenElegible ? 'vendedor_sin_reparto' : 'vendedor_origen_no_elegible') : 'vendedor_sin_origen']];
    return ['promotor' => null, 'reparto' => null, 'detalle' => $det + ['escenario' => $origenSuspendido ? 'origen_suspendido' : 'sin_beneficiario']];
}

/** Para el checkout: ¿hay que mostrar la elección neutral del comprador? Devuelve nombres o null. */
function red11_eleccion_checkout(mysqli $conn, int $compradorId, string $tipo, int $itemId): ?array
{
    if (!red11_flag($conn, 'reparto_compartido') || !red11_flag($conn, 'relaciones_v11')) return null;
    $o = red11_origen($conn, $compradorId);
    $codigo = comisiones_ref_cookie_codigo();
    if (!$o || $o['estado'] !== 'vigente' || $o['modalidad'] !== 'remunerada' || $codigo === null) return null;
    $s = $conn->prepare("SELECT * FROM comision_promotores WHERE codigo=? AND estado='activo' AND usuario_id<>?");
    $s->bind_param('si', $codigo, $compradorId);
    $s->execute();
    $v = $s->get_result()->fetch_assoc();
    $s->close();
    $op = red11_promotor_por_usuario($conn, (int) $o['referente_id']);
    if (!$v || !red11_promotor_elegible($op) || (int) $v['id'] === (int) $op['id']) return null;
    return ['origen' => red_nombre_usuario($conn, (int) $o['referente_id']), 'vendedor' => red_nombre_usuario($conn, (int) $v['usuario_id']), 'eleccion' => $_SESSION['reparto_eleccion'][$tipo . ':' . $itemId] ?? 'origen'];
}

/**
 * Filas de comisión directa de una venta v1.1 según la atribución.
 * Redondeo v1.1.1: c = round(base × n1 / 100, 2); origen = round(c × pct, 2);
 * vendedor = c − origen. El volumen (monto_base) se reparte igual para no
 * duplicar ventas de grupo.
 */
function red11_filas_directas(float $base, float $n1, ?array $promotor, ?array $reparto): array
{
    $c = round($base * $n1 / 100, 2);
    if ($c <= 0) return [];
    if (!$reparto) return $promotor ? [['promotor' => $promotor, 'rol' => 'unico', 'monto' => $c, 'pct' => $n1, 'base' => $base]] : [];
    $fo = (float) $reparto['pct_origen'] / 100;
    $mo = round($c * $fo, 2);
    $mv = round($c - $mo, 2);
    $bo = round($base * $fo, 2);
    $filas = [];
    if ($reparto['origen'] && $mo > 0) $filas[] = ['promotor' => $reparto['origen'], 'rol' => 'origen', 'monto' => $mo, 'pct' => round($n1 * $fo, 2), 'base' => $bo];
    if ($mv > 0) $filas[] = ['promotor' => $reparto['vendedor'], 'rol' => 'vendedor', 'monto' => $mv, 'pct' => round($n1 - $n1 * $fo, 2), 'base' => round($base - $bo, 2)];
    return $filas;
}

/* ───────────── Descuentos y becas de promotor ───────────── */

/** % máximo de descuento que un promotor puede ofrecer en un contenido (plan → general). */
function red11_descuento_max(mysqli $conn, string $tipo, int $itemId): float
{
    $cfg = comisiones_config($conn);
    $max = (float) $cfg['descuento_promotor_max_pct'];
    if (comisiones_motor_activo($conn)) {
        $res = planes_resolver($conn, $tipo, $itemId, $cfg);
        if ($res && $res['plan'] && $res['plan']['descuento_max_pct'] !== null) $max = (float) $res['plan']['descuento_max_pct'];
    }
    return max(0.0, min(100.0, $max));
}

function red11_cupo_becas(mysqli $conn, int $promotorId): array
{
    $s = $conn->prepare('SELECT * FROM comision_becas_cupo WHERE promotor_id=?');
    $s->bind_param('i', $promotorId);
    $s->execute();
    $c = $s->get_result()->fetch_assoc() ?: ['cupo' => 0, 'vigencia_hasta' => null, 'motivo' => null];
    $s->close();
    $s = $conn->prepare("SELECT COUNT(*) FROM cupones WHERE promotor_id=? AND origen='beca'");
    $s->bind_param('i', $promotorId);
    $s->execute();
    $c['emitidas'] = (int) $s->get_result()->fetch_row()[0];
    $s->close();
    $c['vigente'] = (int) $c['cupo'] > 0 && (!$c['vigencia_hasta'] || strtotime((string) $c['vigencia_hasta']) > time());
    $c['disponibles'] = $c['vigente'] ? max(0, (int) $c['cupo'] - $c['emitidas']) : 0;
    return $c;
}

/** El promotor crea un cupón de descuento (o beca 100%) para un contenido. Devuelve el código. */
function red11_cupon_crear(mysqli $conn, int $usuarioId, array $post): string
{
    if (!red11_flag($conn, 'descuentos_promotor')) throw new RuntimeException('Los descuentos de promotor no están disponibles por ahora.');
    $p = red11_promotor_por_usuario($conn, $usuarioId);
    if (!red11_promotor_elegible($p)) throw new RuntimeException('Tu cuenta de promotor(a) debe estar activa.');
    $cfg = comisiones_config($conn);
    [$tipo, $itemId] = array_pad(explode(':', (string) ($post['contenido'] ?? '')), 2, '0');
    $itemId = (int) $itemId;
    if (!in_array($tipo, ['curso', 'evento', 'producto'], true) || !$itemId || !comisiones_item_existe($conn, $tipo, $itemId)) throw new RuntimeException('Elige el contenido.');
    $beca = ($post['clase'] ?? '') === 'beca';
    $motivo = mb_substr(trim((string) ($post['motivo'] ?? '')), 0, 255);
    if ($beca) {
        $cupo = red11_cupo_becas($conn, (int) $p['id']);
        if ($cupo['disponibles'] <= 0) throw new RuntimeException('No tienes becas disponibles. Administración autoriza el cupo.');
        if ($motivo === '') throw new RuntimeException('Escribe para quién o por qué es la beca.');
        $pct = 100.0;
        $usos = 1;
        $finTs = time() + 30 * 86400;
        if ($cupo['vigencia_hasta']) $finTs = min($finTs, strtotime((string) $cupo['vigencia_hasta']));
    } else {
        $max = red11_descuento_max($conn, $tipo, $itemId);
        $pct = round((float) ($post['porcentaje'] ?? 0), 2);
        if ($max <= 0) throw new RuntimeException('Ese contenido no admite descuentos de promotor.');
        if ($pct <= 0 || $pct > $max) throw new RuntimeException('El descuento debe ser mayor a 0 y de máximo ' . rtrim(rtrim(number_format($max, 2), '0'), '.') . '% en este contenido.');
        $usos = max(1, min((int) $cfg['descuento_promotor_usos_max'], (int) ($post['usos'] ?? 1)));
        $dias = max(1, min((int) $cfg['descuento_promotor_dias_max'], (int) ($post['dias'] ?? 7)));
        $finTs = time() + $dias * 86400;
    }
    $codigo = strtoupper(preg_replace('/[^A-Z0-9]/i', '', (string) ($post['codigo'] ?? '')));
    if ($codigo === '' || strlen($codigo) < 5) $codigo = ($beca ? 'BECA' : 'ARJ') . strtoupper(substr(bin2hex(random_bytes(4)), 0, 7));
    $codigo = mb_substr($codigo, 0, 40);
    $s = $conn->prepare('SELECT 1 FROM cupones WHERE codigo=?');
    $s->bind_param('s', $codigo);
    $s->execute();
    if ($s->get_result()->fetch_row()) throw new RuntimeException('Ese código ya existe; prueba otro.');
    $s->close();
    $origen = $beca ? 'beca' : 'promotor';
    $fin = date('Y-m-d H:i:s', $finTs);
    $conn->begin_transaction();
    try {
        $s = $conn->prepare("INSERT INTO cupones (codigo,tipo_descuento,valor,fecha_inicio,fecha_fin,usos_totales,vigencia_tipo,combinable,origen,activo,promotor_id,emitido_por,motivo) VALUES (?,'porcentaje',?,NOW(),?,?,'una_vez',0,?,1,?,?,?)");
        $s->bind_param('sdsisiis', $codigo, $pct, $fin, $usos, $origen, $p['id'], $usuarioId, $motivo);
        $s->execute();
        $cuponId = $s->insert_id;
        $s->close();
        $col = $tipo . '_id';
        $s = $conn->prepare("INSERT INTO cupon_alcance (cupon_id,$col) VALUES (?,?)");
        $s->bind_param('ii', $cuponId, $itemId);
        $s->execute();
        $s->close();
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
    comisiones_auditar($conn, $usuarioId, $beca ? 'beca_emitir' : 'cupon_promotor', 'cupones', $cuponId, $motivo ?: null, ['codigo' => $codigo, 'pct' => $pct, 'tipo' => $tipo, 'item_id' => $itemId, 'usos' => $usos, 'vence' => $fin]);
    return $codigo;
}

function red11_cupones_de(mysqli $conn, int $promotorId): array
{
    $s = $conn->prepare("SELECT c.*, a.curso_id, a.evento_id, a.producto_id, COALESCE(cu.titulo, e.titulo, pr.nombre) contenido,
        (SELECT COUNT(*) FROM pagos pg WHERE pg.cupon_id=c.id AND pg.estado='confirmado') usos,
        (SELECT GROUP_CONCAT(pg.id) FROM pagos pg WHERE pg.cupon_id=c.id AND pg.estado='confirmado') pagos_ids
        FROM cupones c LEFT JOIN cupon_alcance a ON a.cupon_id=c.id LEFT JOIN cursos cu ON cu.id=a.curso_id LEFT JOIN eventos e ON e.id=a.evento_id LEFT JOIN productos pr ON pr.id=a.producto_id
        WHERE c.promotor_id=? AND c.origen IN ('promotor','beca') ORDER BY c.created_at DESC LIMIT 100");
    $s->bind_param('i', $promotorId);
    $s->execute();
    $f = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return $f;
}

function red11_cupon_desactivar(mysqli $conn, int $usuarioId, int $cuponId): void
{
    $p = red11_promotor_por_usuario($conn, $usuarioId);
    if (!$p) return;
    $s = $conn->prepare("UPDATE cupones SET activo=0 WHERE id=? AND promotor_id=? AND origen IN ('promotor','beca')");
    $s->bind_param('ii', $cuponId, $p['id']);
    $s->execute();
    $s->close();
}

/* ───────────── Recurrencia (preparada; recurrencia_activa apagada) ───────────── */

/**
 * Renovación cobrada de una membresía (invoice.paid de un ciclo, no el
 * primero): venta independiente con cobro_ref = id de la factura, atribuida
 * al ORIGEN (no a la cookie ni al vendedor puntual), plan vigente al cobro,
 * confirmada de inmediato porque el cobro ya ocurrió. Idempotente por factura.
 */
function comisiones_renovacion_membresia(mysqli $conn, int $suscripcionId, string $facturaId, float $montoCobrado): void
{
    if ($facturaId === '' || $montoCobrado <= 0 || !red11_flag($conn, 'recurrencia_activa')) return;
    $s = $conn->prepare('SELECT usuario_id, membresia_id, modo FROM membresia_suscripciones WHERE id=?');
    $s->bind_param('i', $suscripcionId);
    $s->execute();
    $sus = $s->get_result()->fetch_assoc();
    $s->close();
    if (!$sus || $sus['modo'] !== 'live') return;
    $at = comisiones_atribucion($conn, (int) $sus['usuario_id'], 'membresia', (int) $sus['membresia_id'], null, true);
    if (!$at['promotor'] && !$at['reparto']) return;
    $ref = mb_substr($facturaId, 0, 100);
    comisiones_venta_registrar_v11($conn, 'membresia_suscripcion_id', $suscripcionId, (int) $sus['usuario_id'], 'membresia', (int) $sus['membresia_id'], $montoCobrado, $at['promotor'], $at, $ref);
    $venta = comisiones_venta_por($conn, 'membresia_suscripcion_id', $suscripcionId, $ref);
    if ($venta && $venta['motor'] === 'v11') comisiones_venta_confirmar($conn, $venta);
}

/* ───────────── Rangos v1.1: nombres y logos ───────────── */

function red11_rango_logo_url(?array $rango, string $tam = '48'): ?string
{
    $logo = trim((string) ($rango['logo'] ?? ''));
    if ($logo === '') return null;
    $ext = $tam === '48' ? '-48.png' : ($tam === '192' ? '-192.webp' : '.svg');
    return BASE_URL . '/assets/img/rangos/' . rawurlencode($logo) . $ext;
}

/** Botón del admin: renombra los rangos por orden (1–5) y les pone su logo. Idempotente. */
function red11_aplicar_rangos_v11(mysqli $conn, int $adminId): int
{
    $n = 0;
    $antes = $conn->query('SELECT id,orden,nombre,logo FROM comision_rangos ORDER BY orden,id')->fetch_all(MYSQLI_ASSOC);
    foreach ($antes as $i => $r) {
        $pos = $i + 1;
        if (!isset(RED11_RANGOS_V11[$pos])) break;
        $v = RED11_RANGOS_V11[$pos];
        $s = $conn->prepare('UPDATE comision_rangos SET nombre=?, clave=?, logo=? WHERE id=?');
        $s->bind_param('sssi', $v['nombre'], $v['clave'], $v['clave'], $r['id']);
        $s->execute();
        $n += $s->affected_rows > 0 ? 1 : 0;
        $s->close();
    }
    comisiones_auditar($conn, $adminId, 'rangos_v11', 'comision_rangos', null, 'Nombres y logos v1.1', ['antes' => $antes]);
    return $n;
}

/* ───────────── Acciones del promotor (panel/dashboard.php) ───────────── */

const RED11_ACCIONES_USUARIO = ['red11_aceptar_terminos', 'red11_inv_responder', 'red11_inv_cancelar', 'red11_inv_enlace_renovar', 'red11_cupon_crear', 'red11_cupon_desactivar', 'red11_origen_confirmar'];

function red11_accion_usuario(mysqli $conn, int $usuarioId, string $accion, array $post): string
{
    switch ($accion) {
        case 'red11_aceptar_terminos':
            if (empty($post['acepto'])) throw new RuntimeException('Marca la casilla para aceptar los términos.');
            red11_aceptar_terminos($conn, $usuarioId);
            return 'Listo: tu cuenta de promotor(a) está activa.';
        case 'red11_inv_responder':
            return red11_inv_responder($conn, $usuarioId, (int) ($post['invitacion_id'] ?? 0), ($post['respuesta'] ?? '') === 'aceptar');
        case 'red11_inv_cancelar':
            red11_inv_cancelar($conn, $usuarioId, (int) ($post['invitacion_id'] ?? 0));
            return 'Invitación cancelada.';
        case 'red11_inv_enlace_renovar':
            red11_inv_enlace($conn, $usuarioId, true);
            return 'Generamos un enlace de invitación nuevo; el anterior dejó de funcionar.';
        case 'red11_cupon_crear':
            $codigo = red11_cupon_crear($conn, $usuarioId, $post);
            return 'Código creado: ' . $codigo;
        case 'red11_cupon_desactivar':
            red11_cupon_desactivar($conn, $usuarioId, (int) ($post['cupon_id'] ?? 0));
            return 'Código desactivado.';
        case 'red11_origen_confirmar':
            $o = red11_origen($conn, $usuarioId);
            if (!$o) throw new RuntimeException('No hay nada que confirmar.');
            $c = ($post['respuesta'] ?? '') === 'si' ? 'confirmado' : 'rechazado';
            $s = $conn->prepare('UPDATE comision_origenes SET consentimiento=?, consentimiento_at=NOW(), estado=IF(?="rechazado","revision",estado) WHERE usuario_id=?');
            $s->bind_param('ssi', $c, $c, $usuarioId);
            $s->execute();
            $s->close();
            red11_origen_historial($conn, $usuarioId, (int) $o['referente_id'], (int) $o['referente_id'], 'consentimiento', $c, null, $usuarioId);
            return $c === 'confirmado' ? 'Gracias por confirmarlo.' : 'Gracias. Lo revisaremos; no cambia nada de tus compras ni de tu acceso.';
    }
    throw new RuntimeException('Acción no válida.');
}

/* ───────────── Acciones del admin (panel/admin/comisiones.php) ───────────── */

function red11_admin_accion(mysqli $conn, string $accion, array $post, int $adminId): string
{
    switch ($accion) {
        case 'red11_config':
            $motivo = trim((string) ($post['motivo'] ?? ''));
            $cfg = comisiones_config($conn);
            $nuevo = [
                'relaciones_v11' => isset($post['relaciones_v11']) ? 1 : 0,
                'reparto_compartido' => isset($post['reparto_compartido']) ? 1 : 0,
                'descuentos_promotor' => isset($post['descuentos_promotor']) ? 1 : 0,
                'recurrencia_activa' => isset($post['recurrencia_activa']) ? 1 : 0,
            ];
            $encendidos = array_keys(array_filter($nuevo, fn($v, $k) => $v && !(int) $cfg[$k], ARRAY_FILTER_USE_BOTH));
            if ($encendidos && $motivo === '') throw new RuntimeException('Para encender ' . implode(', ', $encendidos) . ' escribe el motivo / la aprobación.');
            if (($nuevo['reparto_compartido'] || $nuevo['recurrencia_activa']) && !(int) $cfg['motor_planes']) throw new RuntimeException('El reparto compartido y la recurrencia necesitan el motor v1.1 encendido (sección «Planes v1.1»).');
            $pctO = max(0, min(100, (float) ($post['reparto_origen_pct'] ?? 70)));
            $dmax = max(0, min(100, (float) ($post['descuento_promotor_max_pct'] ?? 0)));
            $umax = max(1, min(1000, (int) ($post['descuento_promotor_usos_max'] ?? 20)));
            $dias = max(1, min(365, (int) ($post['descuento_promotor_dias_max'] ?? 30)));
            $invd = max(1, min(90, (int) ($post['invitacion_dias'] ?? 30)));
            $tv = mb_substr(trim((string) ($post['terminos_version'] ?? '')), 0, 20) ?: (string) $cfg['terminos_version'];
            $tt = trim((string) ($post['terminos_texto'] ?? ''));
            $tt = $tt === '' ? null : $tt;
            $s = $conn->prepare('UPDATE comision_config SET relaciones_v11=?, reparto_compartido=?, descuentos_promotor=?, recurrencia_activa=?, reparto_origen_pct=?, descuento_promotor_max_pct=?, descuento_promotor_usos_max=?, descuento_promotor_dias_max=?, invitacion_dias=?, terminos_version=?, terminos_texto=? WHERE id=1');
            $s->bind_param('iiiiddiiiss', $nuevo['relaciones_v11'], $nuevo['reparto_compartido'], $nuevo['descuentos_promotor'], $nuevo['recurrencia_activa'], $pctO, $dmax, $umax, $dias, $invd, $tv, $tt);
            $s->execute();
            $s->close();
            comisiones_auditar($conn, $adminId, 'relaciones_config', 'comision_config', 1, $motivo ?: null, $nuevo + ['reparto_origen_pct' => $pctO, 'descuento_max' => $dmax, 'terminos_version' => $tv]);
            return 'Configuración de relaciones v1.1 guardada.';
        case 'red11_migrar_origenes':
            $r = red11_migrar_origenes($conn, $adminId);
            return "Migración de orígenes: {$r['vigente']} vigentes, {$r['revision']} a revisión, {$r['existentes']} ya tenían origen.";
        case 'red11_origen_guardar':
            $usuarioId = (int) ($post['usuario_id'] ?? 0);
            if (!$usuarioId && trim((string) ($post['usuario_texto'] ?? '')) !== '') $usuarioId = (int) red_resolver_usuario($conn, trim((string) $post['usuario_texto']));
            $motivo = trim((string) ($post['motivo'] ?? ''));
            if (!$usuarioId) throw new RuntimeException('No encontramos a esa persona. Usa su correo, usuario o código.');
            if ($motivo === '') throw new RuntimeException('Escribe el motivo y la evidencia del cambio.');
            $actual = red11_origen($conn, $usuarioId);
            $texto = trim((string) ($post['referente'] ?? ''));
            if ($texto === '') {
                if (!$actual) return 'No había origen.';
                $s = $conn->prepare('DELETE FROM comision_origenes WHERE usuario_id=?');
                $s->bind_param('i', $usuarioId);
                $s->execute();
                $s->close();
                red11_origen_historial($conn, $usuarioId, (int) $actual['referente_id'], null, 'baja', null, $motivo, $adminId);
                return 'Origen quitado (queda en el historial).';
            }
            $ref = red_resolver_usuario($conn, $texto);
            if (!$ref) throw new RuntimeException('No encontramos a «' . $texto . '».');
            if ($ref === $usuarioId) throw new RuntimeException('Nadie puede ser su propio origen.');
            if (red3_on($conn) && $ref === $adminId && (!$actual || (int) $actual['referente_id'] !== $ref)) throw new RuntimeException('Conflicto de interés: otro administrador debe aprobar una atribución a tu favor.');
            $modalidad = ($post['modalidad'] ?? '') === 'remunerada' ? 'remunerada' : 'voluntaria';
            $estado = ($post['estado'] ?? '') === 'revision' ? 'revision' : 'vigente';
            $ev = mb_substr($motivo, 0, 255);
            $s = $conn->prepare("INSERT INTO comision_origenes (usuario_id,referente_id,modalidad,fuente,estado,evidencia) VALUES (?,?,?,'admin',?,?) ON DUPLICATE KEY UPDATE referente_id=VALUES(referente_id), modalidad=VALUES(modalidad), estado=VALUES(estado), evidencia=VALUES(evidencia), fuente=IF(referente_id<>VALUES(referente_id),'admin',fuente)");
            $s->bind_param('iisss', $usuarioId, $ref, $modalidad, $estado, $ev);
            $s->execute();
            $s->close();
            red11_origen_historial($conn, $usuarioId, $actual ? (int) $actual['referente_id'] : null, $ref, $actual ? 'reasignacion' : 'alta', $modalidad . ' · ' . $estado, $motivo, $adminId);
            comisiones_auditar($conn, $adminId, 'origen_guardar', 'comision_origenes', $usuarioId, $motivo, ['antes' => $actual, 'referente' => $ref, 'modalidad' => $modalidad, 'estado' => $estado]);
            return 'Origen comercial guardado (no cambia ventas pasadas).';
        case 'red11_promotor_estado':
            red11_cambiar_estado_promotor($conn, (int) ($post['promotor_id'] ?? 0), (string) ($post['estado'] ?? ''), (string) ($post['motivo'] ?? ''), $adminId);
            return 'Estado del promotor actualizado.';
        case 'red11_rango_minimo':
            red11_rango_minimo($conn, (int) ($post['promotor_id'] ?? 0), ((int) ($post['rango_minimo_id'] ?? 0)) ?: null, (string) ($post['motivo'] ?? ''), ($post['vence'] ?? '') ?: null, $adminId);
            return 'Rango mínimo actualizado.';
        case 'red11_becas_cupo':
            $promotorId = (int) ($post['promotor_id'] ?? 0);
            $texto = trim((string) ($post['promotor'] ?? ''));
            if (!$promotorId && $texto !== '') {
                $u = red_resolver_usuario($conn, $texto);
                if (!$u) throw new RuntimeException('No encontramos a «' . $texto . '».');
                $promotorId = (int) comisiones_obtener_o_crear_promotor($conn, $u)['id'];
            }
            if (!$promotorId) throw new RuntimeException('Falta el promotor.');
            $motivo = trim((string) ($post['motivo'] ?? ''));
            if ($motivo === '') throw new RuntimeException('Escribe el motivo / la autorización del cupo de becas.');
            $cupo = max(0, min(500, (int) ($post['cupo'] ?? 0)));
            $hasta = trim((string) ($post['vigencia_hasta'] ?? ''));
            $hasta = $hasta !== '' ? date('Y-m-d 23:59:59', strtotime($hasta)) : null;
            $m = mb_substr($motivo, 0, 255);
            $s = $conn->prepare('INSERT INTO comision_becas_cupo (promotor_id,cupo,vigencia_hasta,motivo,autorizado_por) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE cupo=VALUES(cupo), vigencia_hasta=VALUES(vigencia_hasta), motivo=VALUES(motivo), autorizado_por=VALUES(autorizado_por)');
            $s->bind_param('iissi', $promotorId, $cupo, $hasta, $m, $adminId);
            $s->execute();
            $s->close();
            comisiones_auditar($conn, $adminId, 'becas_cupo', 'comision_promotores', $promotorId, $motivo, ['cupo' => $cupo, 'hasta' => $hasta]);
            return 'Cupo de becas guardado.';
        case 'red11_cupon_desactivar_admin':
            $id = (int) ($post['cupon_id'] ?? 0);
            $s = $conn->prepare("UPDATE cupones SET activo=0 WHERE id=? AND origen IN ('promotor','beca')");
            $s->bind_param('i', $id);
            $s->execute();
            $s->close();
            comisiones_auditar($conn, $adminId, 'cupon_desactivar', 'cupones', $id, trim((string) ($post['motivo'] ?? '')) ?: null);
            return 'Código desactivado.';
        case 'red11_inv_cancelar_admin':
            $id = (int) ($post['invitacion_id'] ?? 0);
            $s = $conn->prepare("UPDATE red_invitaciones SET estado='cancelada', respondida_at=NOW(), motivo='cancelada por administración' WHERE id=? AND estado='pendiente'");
            $s->bind_param('i', $id);
            $s->execute();
            $s->close();
            comisiones_auditar($conn, $adminId, 'invitacion_cancelar', 'red_invitaciones', $id, trim((string) ($post['motivo'] ?? '')) ?: null);
            return 'Invitación cancelada.';
        case 'red11_rangos_v11':
            $n = red11_aplicar_rangos_v11($conn, $adminId);
            return "Rangos renombrados con sus logos ($n cambiados).";
    }
    throw new RuntimeException('Acción no válida.');
}

/**
 * El comprador cambió su elección (origen/vendedor) después de que ya se
 * creó el intento de pago: se rehace el reparto de las directas de ESA venta
 * mientras no esté confirmada (aún no se devengó nada). Idempotente.
 */
function red11_reparto_reaplicar(mysqli $conn, int $pagoId, string $eleccion): void
{
    $venta = comisiones_venta_por($conn, 'pago_id', $pagoId);
    if (!$venta || $venta['motor'] !== 'v11' || $venta['confirmada_at'] || !in_array($venta['escenario'], ['compartida', 'compartida_origen_suspendido'], true)) return;
    $inst = json_decode((string) $venta['instantanea'], true) ?: [];
    if (!isset($inst['reparto']) || ($inst['reparto']['eleccion'] ?? '') === $eleccion) return;
    $cfg = comisiones_config($conn);
    $pctO = max(0.0, min(100.0, (float) $cfg['reparto_origen_pct']));
    if ($eleccion === 'vendedor') $pctO = 100.0 - $pctO;
    $base = (float) $venta['base'];
    $n1 = (float) ($inst['plan']['n1'] ?? 0);
    $filas = red11_filas_directas($base, $n1, null, ['origen' => $inst['reparto']['origen_promotor_id'] ? ['id' => $inst['reparto']['origen_promotor_id']] : null, 'vendedor' => ['id' => $inst['reparto']['vendedor_promotor_id']], 'pct_origen' => $pctO]);
    $porRol = [];
    foreach ($filas as $f) $porRol[$f['rol']] = $f;
    foreach (['origen', 'vendedor'] as $rol) {
        $f = $porRol[$rol] ?? ['monto' => 0, 'pct' => 0, 'base' => 0];
        $s = $conn->prepare("UPDATE comisiones SET monto_comision=?, porcentaje=?, monto_base=? WHERE venta_id=? AND reparto_rol=? AND nivel=1 AND estado='esperando_pago'");
        $s->bind_param('dddis', $f['monto'], $f['pct'], $f['base'], $venta['id'], $rol);
        $s->execute();
        $s->close();
    }
    $inst['reparto']['eleccion'] = $eleccion;
    $inst['reparto']['pct_origen'] = $pctO;
    $inst['atribucion']['eleccion'] = $eleccion;
    $inst['atribucion']['pct_origen'] = $pctO;
    $json = json_encode($inst, JSON_UNESCAPED_UNICODE);
    $s = $conn->prepare('UPDATE comision_ventas SET eleccion_comprador=?, instantanea=? WHERE id=? AND confirmada_at IS NULL');
    $s->bind_param('ssi', $eleccion, $json, $venta['id']);
    $s->execute();
    $s->close();
}

require_once __DIR__ . '/red_v3.php';
