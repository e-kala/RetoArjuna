<?php
/**
 * Red Arjuna · Wireframe de roles v3.0.1 (decisiones DO01–DO06).
 *
 * Todo vive detrás de comision_config.red_v3 (apagado por defecto). Con el
 * interruptor apagado nada de este archivo cambia el comportamiento previo.
 *
 *  DO01  Alta voluntaria al aceptar términos (ya existía en v1.1) + orientación
 *        básica obligatoria posterior (4 temas) y formación continua voluntaria.
 *  DO02  Regala ≠ Promueve y gana: regular regala lo que adquirió (sin comisión);
 *        promotor activo regala lo habilitado sin haberlo comprado. Aceptar un
 *        regalo registra el origen (voluntario/remunerado) sin sobrescribir.
 *        Migración: retira la condición comercial de perfiles automáticos sin red
 *        y conserva saldos, compras e historial.
 *  DO03  Un administrador también puede ser promotor; nunca resuelve beneficios
 *        propios (retiros, estado, origen, rango mínimo, rol, reserva, controversia).
 *  DO04  Suspensión: lo anterior se conserva; las participaciones elegibles
 *        generadas durante la suspensión van a «reserva condicional». Reincorporar
 *        → retención ordinaria; plazo vencido → Fondo de Incentivos y Desarrollo.
 *        Controversias: se retiene solo el importe identificado.
 *  DO05  Raíces libres; se pueden seguir varios mentores de promotores sin
 *        patrocinio. Vinculación de raíz con consentimiento mutuo y anticiclos.
 *  DO06  Roles especializados con acreditación verificada; nadie se nombra a sí mismo.
 */

const RED3_ORIENTACION = [
    ['Conoce Academia Arjuna y sus productos', 'Identifica los cursos, eventos y membresías elegibles. Ofrece información exacta de contenidos, precios y condiciones. No prometas resultados personales ni económicos.'],
    ['Condiciones, comisiones y responsabilidades', 'Las comisiones proceden de cobros reales, conforme al plan y la atribución. No hay pago por reclutar ni por compras propias. La membresía no es requisito.'],
    ['Cómo regalar y compartir con respeto', 'Regala solo contenidos habilitados y dentro de los cupos. Como promotor(a) activo(a) no necesitas haberlos adquirido. No prometas comisión por un regalo: las compras futuras elegibles siguen el origen.'],
    ['Cartera, equipo y buenas prácticas comerciales', 'Cartera y patrocinio son relaciones diferentes. Puedes aprender con varios mentores, participar de forma independiente y vincularte por consentimiento. Respeta la privacidad y la elección del cliente.'],
];

/** Tutorial guiado (slug en Admin → Tutoriales) que abre «Iniciar tutorial» en cada tema de RED3_ORIENTACION. */
const RED3_ORIENTACION_TUTORIAL = ['promueve-y-gana', 'pyg-ganancias', 'pyg-regalos', 'mi-red'];

const RED3_REGALO_TUTORIAL = [
    ['Elige qué regalar', 'Puedes regalar acceso completo o un descuento, según lo que esté habilitado y los cupos disponibles.'],
    ['Genera tu enlace', 'Cada enlace tiene sus condiciones y vigencia. Generar el enlace no genera comisión.'],
    ['Comparte con alguien', 'La persona decide si acepta; puede iniciar sesión o crear su cuenta Arjuna. Si ya alguien le presentó Arjuna, eso no cambia.'],
    ['Consulta el estado', 'Como usuario(a) regular tu recomendación es voluntaria y no genera comisiones. Como promotor(a) activo(a), las compras futuras elegibles de esa persona pueden beneficiarte según el origen y el plan.'],
];

function red3_asegurar_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;
    $listo = true;
    $t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $sql = [
        "ALTER TABLE comision_config ADD COLUMN IF NOT EXISTS red_v3 TINYINT(1) NOT NULL DEFAULT 0",
        "ALTER TABLE comisiones MODIFY estado ENUM('esperando_pago','pendiente','disponible','solicitada','pagada','cancelada','reserva','fondo','controversia') NOT NULL DEFAULT 'esperando_pago'",
        "ALTER TABLE comisiones ADD COLUMN IF NOT EXISTS controversia_motivo VARCHAR(255) NULL, ADD COLUMN IF NOT EXISTS dividida_de_id BIGINT UNSIGNED NULL",
        "ALTER TABLE comision_origenes MODIFY fuente ENUM('enlace','compra','correo','admin','migracion','regalo','registro') NOT NULL DEFAULT 'enlace'",
        "ALTER TABLE red_invitaciones MODIFY tipo ENUM('correo','enlace','vinculo') NOT NULL DEFAULT 'correo'",
        "ALTER TABLE red_patrocinios MODIFY origen ENUM('enlace','correo','admin','vinculo','registro') NOT NULL DEFAULT 'enlace'",
        "ALTER TABLE red_patrocinios_historial MODIFY origen ENUM('enlace','correo','admin','vinculo','registro') NOT NULL",
        "ALTER TABLE comision_promotores ADD COLUMN IF NOT EXISTS migracion VARCHAR(30) NULL",
        "CREATE TABLE IF NOT EXISTS promotor_orientacion (promotor_id INT UNSIGNED NOT NULL, tema TINYINT UNSIGNED NOT NULL, completado_at DATETIME NOT NULL, PRIMARY KEY (promotor_id,tema), CONSTRAINT fk_orient_promotor FOREIGN KEY (promotor_id) REFERENCES comision_promotores(id) ON DELETE CASCADE) $t",
        "CREATE TABLE IF NOT EXISTS promotor_mentores_seguidos (usuario_id INT UNSIGNED NOT NULL, mentor_id INT UNSIGNED NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (usuario_id,mentor_id), KEY idx_seguidos_mentor (mentor_id), CONSTRAINT fk_seguidos_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil(id) ON DELETE CASCADE, CONSTRAINT fk_seguidos_mentor FOREIGN KEY (mentor_id) REFERENCES usuarios_perfil(id) ON DELETE CASCADE) $t",
        "CREATE TABLE IF NOT EXISTS comision_fondo (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, comision_id BIGINT UNSIGNED NOT NULL, promotor_id INT UNSIGNED NOT NULL, monto DECIMAL(10,2) NOT NULL, motivo VARCHAR(255) NOT NULL, admin_id INT UNSIGNED NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_fondo_comision (comision_id), KEY idx_fondo_promotor (promotor_id)) $t",
        // La orientación la registra un promotor certificado (mentor de promotores acreditado), no el propio promotor.
        "ALTER TABLE promotor_orientacion ADD COLUMN IF NOT EXISTS registrado_por INT UNSIGNED NULL",
        // Registro «Solicitar unirme al programa» (2026-12-09): una fila por cada alta.
        "CREATE TABLE IF NOT EXISTS promotor_solicitudes (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, usuario_id INT UNSIGNED NOT NULL, promotor_id INT UNSIGNED NOT NULL, nombre VARCHAR(150) NOT NULL, whatsapp VARCHAR(20) NOT NULL, ciudad VARCHAR(100) NOT NULL, estado_region VARCHAR(100) NOT NULL, motivo TEXT NOT NULL, invito_id INT UNSIGNED NULL, contacto_whatsapp TINYINT(1) NOT NULL DEFAULT 0, mayor_edad TINYINT(1) NOT NULL DEFAULT 0, compromiso TINYINT(1) NOT NULL DEFAULT 0, terminos_version VARCHAR(20) NOT NULL, ip VARCHAR(45) NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_solicitud_usuario (usuario_id), KEY idx_solicitud_fecha (created_at), CONSTRAINT fk_solicitud_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil(id) ON DELETE CASCADE) $t",
        // Cómo se dio de alta (2026-12-09): 'independiente' = se registró sin que nadie lo invitara (inicia su
        // propia red), 'pionero' = líder pionero(a) reconocido por el admin, 'invitacion' = entró por invitación.
        // Los independientes y pioneros quedan protegidos: la migración nunca les retira la condición.
        "ALTER TABLE comision_promotores ADD COLUMN IF NOT EXISTS alta_tipo VARCHAR(20) NULL",
        // Un(a) promotor(a) registra a una persona desde su cuenta (2026-12-09): como consumidor(a)
        // (queda en su cartera) o como promotor(a) (además entra a su equipo y acepta términos al entrar).
        "CREATE TABLE IF NOT EXISTS promotor_registros (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, promotor_usuario_id INT UNSIGNED NOT NULL, usuario_id INT UNSIGNED NOT NULL, tipo ENUM('consumidor','promotor') NOT NULL, nombre VARCHAR(150) NOT NULL, whatsapp VARCHAR(20) NOT NULL, ciudad VARCHAR(100) NULL, estado_region VARCHAR(100) NULL, correos_enviados TINYINT UNSIGNED NOT NULL DEFAULT 1, ultimo_correo_at DATETIME NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_registro_usuario (usuario_id), KEY idx_registro_promotor (promotor_usuario_id,created_at), CONSTRAINT fk_registro_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil(id) ON DELETE CASCADE, CONSTRAINT fk_registro_promotor FOREIGN KEY (promotor_usuario_id) REFERENCES usuarios_perfil(id) ON DELETE CASCADE) $t",
    ];
    foreach ($sql as $q) $conn->query($q);
    // Equipo de quien se une sin invitación (2026-12-10): en vez de quedar como líder pionero(a)
    // (raíz propia) entra al equipo de esta persona. NULL = sin configurar (se toma Srivas una vez);
    // 0 = nadie (cada quien inicia su red). Se cambia en Admin → Comisiones → Roles v3.
    if (!$conn->query("SHOW COLUMNS FROM comision_config LIKE 'red_equipo_default'")->num_rows) {
        $conn->query('ALTER TABLE comision_config ADD COLUMN red_equipo_default INT UNSIGNED NULL');
        $conn->query("UPDATE comision_config SET red_equipo_default=COALESCE((SELECT id FROM usuarios_perfil WHERE username_cache='Srivas' LIMIT 1),0) WHERE id=1");
    }
    // Relleno de quienes ya se activaron voluntariamente antes de existir la columna (solo toca filas sin dato).
    try {
        $conn->query("UPDATE comision_promotores p LEFT JOIN red_patrocinios rp ON rp.usuario_id=p.usuario_id
            SET p.alta_tipo=IF(rp.patrocinador_id IS NULL,'independiente','invitacion')
            WHERE p.alta_tipo IS NULL AND p.terminos_version IS NOT NULL AND p.terminos_version<>'legado'");
        $conn->query("UPDATE comision_promotores p JOIN rol_mentoria_comercial m ON m.promotor_usuario_id=p.usuario_id AND m.estado='vigente' AND m.excepcion_pionera=1
            SET p.alta_tipo='pionero' WHERE p.alta_tipo IS NULL OR p.alta_tipo='independiente'");
    } catch (Throwable $e) {
        // rol_mentoria_comercial puede no existir aún; no bloquea.
    }
}

/** Usuario a cuyo equipo entra quien se une sin invitación (promotor activo), o null si no hay. */
function red3_equipo_default(mysqli $conn): ?int
{
    red3_asegurar_esquema($conn);
    $id = (int) ($conn->query('SELECT red_equipo_default FROM comision_config WHERE id=1')->fetch_row()[0] ?? 0);
    if ($id <= 0) return null;
    return red3_promotor_activo(red11_promotor_por_usuario($conn, $id)) ? $id : null;
}

/** Guarda cómo se dio de alta el promotor(a) (ver alta_tipo en red3_asegurar_esquema). */
function red3_marcar_alta(mysqli $conn, int $usuarioId, string $tipo, bool $sobrescribir = true): void
{
    red3_asegurar_esquema($conn);
    $sql = 'UPDATE comision_promotores SET alta_tipo=? WHERE usuario_id=?' . ($sobrescribir ? " AND (alta_tipo IS NULL OR alta_tipo<>'pionero')" : ' AND alta_tipo IS NULL');
    $s = $conn->prepare($sql);
    $s->bind_param('si', $tipo, $usuarioId);
    $s->execute();
    $s->close();
}

function red3_on(mysqli $conn): bool
{
    return red11_flag($conn, 'red_v3');
}

function red3_es_admin(mysqli $conn, int $usuarioId): bool
{
    $s = $conn->prepare('SELECT rol FROM usuarios_perfil WHERE id=?');
    $s->bind_param('i', $usuarioId);
    $s->execute();
    $r = (string) ($s->get_result()->fetch_row()[0] ?? '');
    $s->close();
    return $r === 'admin';
}

/** DO03: nadie resuelve beneficios propios. */
function red3_no_propio(int $adminId, int $beneficiarioUsuarioId, string $que): void
{
    if ($adminId > 0 && $adminId === $beneficiarioUsuarioId) {
        throw new RuntimeException('Conflicto de interés: otro administrador debe resolver ' . $que . '.');
    }
}

function red3_usuario_de_promotor(mysqli $conn, int $promotorId): int
{
    $s = $conn->prepare('SELECT usuario_id FROM comision_promotores WHERE id=?');
    $s->bind_param('i', $promotorId);
    $s->execute();
    $u = (int) ($s->get_result()->fetch_row()[0] ?? 0);
    $s->close();
    return $u;
}

function red3_promotor_activo(?array $p): bool
{
    return $p && ($p['estado'] ?? '') === 'activo' && $p['terminos_version'] !== null;
}

function red3_avisar(int $usuarioId, string $titulo, string $mensaje, string $url, string $tipoCorreo = ''): void
{
    global $conn;
    if (function_exists('notificacion_crear')) notificacion_crear($usuarioId, 'aviso_admin', $titulo, $mensaje, $url);
    if ($tipoCorreo === '') return;
    try {
        require_once __DIR__ . '/mailer.php';
        $correo = red11_correo_de($conn, $usuarioId);
        if ($correo !== '' && function_exists('enviar_email')) {
            enviar_email($usuarioId, $correo, $titulo, plantilla_email($titulo, '<p>' . htmlspecialchars($mensaje, ENT_QUOTES) . '</p>', 'Abrir Arjuna', $url), $tipoCorreo);
        }
    } catch (Throwable $e) {
        error_log('red3_avisar: ' . $e->getMessage());
    }
}

/* ───────────── DO01 · Orientación y formación continua ───────────── */

function red3_orientacion(mysqli $conn, int $promotorId): array
{
    $s = $conn->prepare('SELECT tema, completado_at FROM promotor_orientacion WHERE promotor_id=?');
    $s->bind_param('i', $promotorId);
    $s->execute();
    $out = [];
    foreach ($s->get_result() as $r) $out[(int) $r['tema']] = $r['completado_at'];
    $s->close();
    return $out;
}

/** tema => ['fecha' => ..., 'por' => nombre de quien la registró o ''] */
function red3_orientacion_detalle(mysqli $conn, int $promotorId): array
{
    $s = $conn->prepare('SELECT o.tema, o.completado_at, u.username_cache por FROM promotor_orientacion o LEFT JOIN usuarios_perfil u ON u.id=o.registrado_por WHERE o.promotor_id=?');
    $s->bind_param('i', $promotorId);
    $s->execute();
    $out = [];
    foreach ($s->get_result() as $r) $out[(int) $r['tema']] = ['fecha' => $r['completado_at'], 'por' => (string) ($r['por'] ?? '')];
    $s->close();
    return $out;
}

/**
 * Un promotor certificado (rol mentor_promotores; con v3, acreditado) registra
 * los temas de orientación que impartió a otro promotor activo. Nadie registra
 * su propia orientación. La orientación no bloquea herramientas (decisión 2026-12-09).
 */
function red3_orientacion_registrar(mysqli $conn, int $mentorId, string $destino, array $temas): string
{
    if (!function_exists('roles_tiene') || !roles_tiene($conn, $mentorId, 'mentor_promotores')) throw new RuntimeException('Solo un promotor certificado puede registrar orientaciones.');
    $p = red3_buscar_promotor($conn, $destino);
    if (!$p) throw new RuntimeException('No encontramos a ese promotor(a). Usa su correo, usuario o código.');
    if ((int) $p['usuario_id'] === $mentorId) throw new RuntimeException('Tu propia orientación debe registrarla otro promotor certificado.');
    if (!red3_promotor_activo($p)) throw new RuntimeException('La orientación es para promotores activos.');
    $temas = array_values(array_unique(array_filter(array_map('intval', $temas), fn($t) => isset(RED3_ORIENTACION[$t]))));
    if (!$temas) throw new RuntimeException('Marca al menos un tema impartido.');
    $s = $conn->prepare('INSERT IGNORE INTO promotor_orientacion (promotor_id,tema,completado_at,registrado_por) VALUES (?,?,NOW(),?)');
    $n = 0;
    foreach ($temas as $t) {
        $s->bind_param('iii', $p['id'], $t, $mentorId);
        $s->execute();
        $n += max(0, $s->affected_rows);
    }
    $s->close();
    $nombre = red_nombre_usuario($conn, (int) $p['usuario_id']);
    if ($n === 0) return $nombre . ' ya tenía registrados esos temas.';
    comisiones_auditar($conn, $mentorId, 'orientacion_registrada', 'comision_promotores', (int) $p['id'], null, ['temas' => $temas]);
    $hechos = count(red3_orientacion($conn, (int) $p['id']));
    $total = count(RED3_ORIENTACION);
    red3_avisar((int) $p['usuario_id'], 'Orientación registrada', red_nombre_usuario($conn, $mentorId) . " registró $n tema(s) de tu orientación básica. Llevas $hechos de $total.", BASE_URL . '/panel/dashboard.php?action=comisiones#pyg-formacion');
    return "Registraste $n tema(s) a $nombre ($hechos de $total).";
}

/** Mentores de promotores acreditados y activos (DO05/DO06). */
function red3_mentores_promotores(mysqli $conn, int $excluir = 0): array
{
    $r = $conn->query("SHOW TABLES LIKE 'usuario_roles'")->fetch_row();
    if (!$r) return [];
    $s = $conn->prepare("SELECT u.id, u.username_cache nombre FROM usuario_roles r JOIN usuarios_perfil u ON u.id=r.usuario_id WHERE r.rol='mentor_promotores' AND r.estado='activo' AND r.acreditado=1 AND u.id<>? ORDER BY u.username_cache");
    $s->bind_param('i', $excluir);
    $s->execute();
    $f = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return $f;
}

function red3_seguidos(mysqli $conn, int $usuarioId): array
{
    $s = $conn->prepare('SELECT mentor_id FROM promotor_mentores_seguidos WHERE usuario_id=?');
    $s->bind_param('i', $usuarioId);
    $s->execute();
    $ids = array_map('intval', array_column($s->get_result()->fetch_all(MYSQLI_ASSOC), 'mentor_id'));
    $s->close();
    return $ids;
}

function red3_seguidores(mysqli $conn, int $mentorId): array
{
    $s = $conn->prepare('SELECT u.id, u.username_cache nombre, p.id promotor_id, rp.patrocinador_id FROM promotor_mentores_seguidos f JOIN usuarios_perfil u ON u.id=f.usuario_id LEFT JOIN comision_promotores p ON p.usuario_id=u.id LEFT JOIN red_patrocinios rp ON rp.usuario_id=u.id WHERE f.mentor_id=? ORDER BY u.username_cache');
    $s->bind_param('i', $mentorId);
    $s->execute();
    $f = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    foreach ($f as &$x) $x['orientacion'] = $x['promotor_id'] ? count(red3_orientacion($conn, (int) $x['promotor_id'])) : 0;
    return $f;
}

function red3_seguir_mentor(mysqli $conn, int $usuarioId, int $mentorId): string
{
    if (!red3_promotor_activo(red11_promotor_por_usuario($conn, $usuarioId))) throw new RuntimeException('Necesitas ser promotor(a) activo(a).');
    if (in_array($mentorId, red3_seguidos($conn, $usuarioId), true)) {
        $s = $conn->prepare('DELETE FROM promotor_mentores_seguidos WHERE usuario_id=? AND mentor_id=?');
        $s->bind_param('ii', $usuarioId, $mentorId);
        $s->execute();
        $s->close();
        comisiones_auditar($conn, $usuarioId, 'mentor_dejar', 'usuarios_perfil', $mentorId, null, null);
        return 'Dejaste de seguir a ' . red_nombre_usuario($conn, $mentorId) . '.';
    }
    if ($mentorId === $usuarioId) throw new RuntimeException('No puedes seguirte a ti mismo(a).');
    if (!red3_promotor_activo(red11_promotor_por_usuario($conn, $mentorId))) throw new RuntimeException('Solo puedes seguir a promotores activos.');
    $s = $conn->prepare('INSERT IGNORE INTO promotor_mentores_seguidos (usuario_id,mentor_id) VALUES (?,?)');
    $s->bind_param('ii', $usuarioId, $mentorId);
    $s->execute();
    $s->close();
    comisiones_auditar($conn, $usuarioId, 'mentor_seguir', 'usuarios_perfil', $mentorId, 'Sin patrocinio ni derechos económicos', null);
    return 'Ahora sigues a ' . red_nombre_usuario($conn, $mentorId) . '. Esto no crea patrocinio.';
}

/* ───────────── DO05 · Vinculación de raíz con consentimiento mutuo ───────────── */

/** Correo, usuario o código de promotor → usuario promotor activo. */
function red3_buscar_promotor(mysqli $conn, string $q): ?array
{
    $q = trim($q);
    if ($q === '') return null;
    $s = $conn->prepare('SELECT p.* FROM comision_promotores p JOIN usuarios_perfil u ON u.id=p.usuario_id WHERE LOWER(u.email_cache)=LOWER(?) OR LOWER(u.username_cache)=LOWER(?) OR p.codigo=? LIMIT 1');
    $s->bind_param('sss', $q, $q, $q);
    $s->execute();
    $p = $s->get_result()->fetch_assoc();
    $s->close();
    return $p ?: null;
}

function red3_vinculo_solicitar(mysqli $conn, int $usuarioId, string $destino, bool $consiente): string
{
    red11_inv_expirar($conn);
    if (!$consiente) throw new RuntimeException('Confirma que entiendes los efectos y solicitas la vinculación.');
    if (!red3_promotor_activo(red11_promotor_por_usuario($conn, $usuarioId))) throw new RuntimeException('Necesitas ser promotor(a) activo(a).');
    if (red_patrocinador_id($conn, $usuarioId, true) !== null) throw new RuntimeException('La vinculación se solicita desde una raíz independiente (sin patrocinador).');
    $p = red3_buscar_promotor($conn, $destino);
    $generica = 'No es posible enviar esa solicitud. Verifica el correo o código de la persona.';
    if (!$p || !red3_promotor_activo($p)) throw new RuntimeException($generica);
    $padre = (int) $p['usuario_id'];
    if ($padre === $usuarioId || red_es_ancestro($conn, $usuarioId, $padre)) throw new RuntimeException('Esa vinculación crearía un ciclo en la red.');
    $s = $conn->prepare("SELECT 1 FROM red_invitaciones WHERE tipo='vinculo' AND invitado_id=? AND estado='pendiente' LIMIT 1");
    $s->bind_param('i', $usuarioId);
    $s->execute();
    $ya = $s->get_result()->fetch_row();
    $s->close();
    if ($ya) throw new RuntimeException('Ya tienes una solicitud de vinculación pendiente.');
    $vence = date('Y-m-d H:i:s', time() + max(1, (int) red11_cfg($conn)['invitacion_dias']) * 86400);
    // patrocinador_id = quien quedaría arriba (y debe aceptar); invitado_id = la raíz que solicita.
    $s = $conn->prepare("INSERT INTO red_invitaciones (tipo,patrocinador_id,invitado_id,estado,expira_at) VALUES ('vinculo',?,?,'pendiente',?)");
    $s->bind_param('iis', $padre, $usuarioId, $vence);
    $s->execute();
    $s->close();
    comisiones_auditar($conn, $usuarioId, 'vinculo_solicitud', 'usuarios_perfil', $padre, 'Consentimiento de la raíz', null);
    red3_avisar($padre, 'Solicitud de vinculación de red', red_nombre_usuario($conn, $usuarioId) . ' solicita integrar su red a la tuya. Aceptar conserva su árbol interno y solo afecta ventas futuras.', BASE_URL . '/panel/dashboard.php?action=comisiones#redVinculos', 'red_vinculo');
    return 'Solicitud enviada. Falta que ' . red_nombre_usuario($conn, $padre) . ' la acepte.';
}

function red3_vinculos_recibidos(mysqli $conn, int $usuarioId): array
{
    red11_inv_expirar($conn);
    $s = $conn->prepare("SELECT i.*, u.username_cache solicitante FROM red_invitaciones i JOIN usuarios_perfil u ON u.id=i.invitado_id WHERE i.tipo='vinculo' AND i.patrocinador_id=? AND i.estado='pendiente' ORDER BY i.created_at");
    $s->bind_param('i', $usuarioId);
    $s->execute();
    $f = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return $f;
}

function red3_vinculos_enviados(mysqli $conn, int $usuarioId): array
{
    $s = $conn->prepare("SELECT i.*, u.username_cache destino FROM red_invitaciones i JOIN usuarios_perfil u ON u.id=i.patrocinador_id WHERE i.tipo='vinculo' AND i.invitado_id=? ORDER BY i.created_at DESC LIMIT 10");
    $s->bind_param('i', $usuarioId);
    $s->execute();
    $f = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return $f;
}

function red3_vinculo_responder(mysqli $conn, int $usuarioId, int $invId, bool $acepta): string
{
    red11_inv_expirar($conn);
    $s = $conn->prepare("SELECT * FROM red_invitaciones WHERE id=? AND tipo='vinculo' AND estado='pendiente' AND patrocinador_id=?");
    $s->bind_param('ii', $invId, $usuarioId);
    $s->execute();
    $inv = $s->get_result()->fetch_assoc();
    $s->close();
    if (!$inv) throw new RuntimeException('Esa solicitud ya no está vigente.');
    $raiz = (int) $inv['invitado_id'];
    if (!$acepta) {
        $conn->query("UPDATE red_invitaciones SET estado='rechazada', respondida_at=NOW() WHERE id=" . (int) $invId);
        red3_avisar($raiz, 'Solicitud de vinculación no aceptada', red_nombre_usuario($conn, $usuarioId) . ' no aceptó la vinculación. Tu red sigue independiente.', BASE_URL . '/panel/dashboard.php?action=comisiones#comisionesRed');
        return 'Solicitud rechazada.';
    }
    if (!red3_promotor_activo(red11_promotor_por_usuario($conn, $usuarioId))) throw new RuntimeException('Necesitas ser promotor(a) activo(a) para aceptar.');
    if (red_patrocinador_id($conn, $raiz, true) !== null || red_es_ancestro($conn, $raiz, $usuarioId)) {
        $conn->query("UPDATE red_invitaciones SET estado='cancelada', respondida_at=NOW(), motivo='ya no es raíz o crearía ciclo' WHERE id=" . (int) $invId);
        throw new RuntimeException('Vinculación no válida: esa red ya tiene patrocinio o se crearía un ciclo.');
    }
    red_asignar($conn, $raiz, $usuarioId, 'vinculo', $usuarioId);
    $conn->query("UPDATE red_invitaciones SET estado='aceptada', respondida_at=NOW() WHERE id=" . (int) $invId);
    $s = $conn->prepare("UPDATE red_invitaciones SET estado='cancelada', respondida_at=NOW(), motivo='aceptó otra' WHERE invitado_id=? AND estado='pendiente'");
    $s->bind_param('i', $raiz);
    $s->execute();
    $s->close();
    comisiones_auditar($conn, $usuarioId, 'vinculo_aceptado', 'usuarios_perfil', $raiz, 'Consentimiento mutuo; solo ventas futuras', null);
    red3_avisar($raiz, 'Vinculación aceptada', red_nombre_usuario($conn, $usuarioId) . ' aceptó integrar tu red. Tu árbol interno se conserva y las ventas anteriores no cambian.', BASE_URL . '/panel/dashboard.php?action=comisiones#comisionesRed', 'red_vinculo_aceptado');
    return 'Integraste la red de ' . red_nombre_usuario($conn, $raiz) . ' a tu equipo. Sus ventas anteriores no cambian.';
}

/* ───────────── DO02 · Regalos ───────────── */

/** ¿Adquirió el contenido (pago confirmado o inscripción que no vino de un regalo)? */
function red3_adquirio(mysqli $conn, int $usuarioId, ?int $cursoId, ?int $eventoId): bool
{
    $col = $cursoId ? 'curso_id' : 'evento_id';
    $id = (int) ($cursoId ?: $eventoId);
    $s = $conn->prepare("SELECT 1 FROM pagos WHERE usuario_id=? AND $col=? AND estado='confirmado' LIMIT 1");
    $s->bind_param('ii', $usuarioId, $id);
    $s->execute();
    $ok = (bool) $s->get_result()->fetch_row();
    $s->close();
    if ($ok) return true;
    $tabla = $cursoId ? 'curso_inscripciones' : 'evento_inscripciones';
    $s = $conn->prepare("SELECT 1 FROM $tabla WHERE usuario_id=? AND $col=? AND regalo_id IS NULL LIMIT 1");
    $s->bind_param('ii', $usuarioId, $id);
    $s->execute();
    $ok = (bool) $s->get_result()->fetch_row();
    $s->close();
    return $ok;
}

/**
 * Quién puede regalar un curso/evento. Sin v3: quien tiene acceso (como siempre).
 * Con v3: promotor activo (aunque no lo haya adquirido) o quien lo adquirió.
 */
function red3_puede_regalar(mysqli $conn, int $usuarioId, ?int $cursoId, ?int $eventoId, bool $tieneAcceso): bool
{
    if (!$usuarioId) return false;
    // 2026-12-09: todos (también promotores activos) deben tener el curso o
    // estar inscritos al evento para regalarlo.
    if (!$tieneAcceso) return false;
    if (!red3_on($conn)) return true;
    if (red3_promotor_activo(red11_promotor_por_usuario($conn, $usuarioId))) return true;
    return red3_adquirio($conn, $usuarioId, $cursoId, $eventoId);
}

/** Aceptar un regalo registra el origen (nunca sobrescribe). Sin comisión ni alta comercial. */
function red3_regalo_origen(mysqli $conn, array $regalo, int $receptorId): void
{
    if (!red3_on($conn)) return;
    $dador = (int) ($regalo['usuario_da_id'] ?? 0);
    if ($dador && $dador !== $receptorId) red11_origen_registrar($conn, $receptorId, $dador, 'regalo', 'Regalo ' . ($regalo['codigo'] ?? ''), 'vigente', $receptorId);
}

/** Cursos y eventos con regalo habilitado, con los cupos que le quedan al usuario. */
function red3_regalos_habilitados(mysqli $conn, int $usuarioId): array
{
    require_once __DIR__ . '/regalos.php';
    $out = [];
    $filas = $conn->query("SELECT rc.curso_id, rc.evento_id, COALESCE(c.titulo,e.titulo) titulo, COALESCE(c.slug,e.slug) slug FROM regalo_configuracion rc LEFT JOIN cursos c ON c.id=rc.curso_id LEFT JOIN eventos e ON e.id=rc.evento_id WHERE rc.activo=1 AND (rc.activo_acceso=1 OR rc.activo_descuento=1) AND (c.activo=1 OR e.activo=1) ORDER BY titulo")->fetch_all(MYSQLI_ASSOC);
    foreach ($filas as $f) {
        $cid = $f['curso_id'] !== null ? (int) $f['curso_id'] : null;
        $eid = $f['evento_id'] !== null ? (int) $f['evento_id'] : null;
        $cfg = regalo_configuracion_publica($cid, $eid);
        if (!$cfg) continue;
        // Solo lo que el usuario ya tiene (curso) o en lo que está inscrito (evento).
        $tiene = $cid !== null
            ? (function_exists('usuario_tiene_acceso_curso') && usuario_tiene_acceso_curso($usuarioId, $cid))
            : (function_exists('usuario_esta_inscrito_evento') && usuario_esta_inscrito_evento($usuarioId, (int) $eid));
        if (!$tiene) continue;
        $acceso = 0;
        $descuento = 0;
        foreach (regalo_opciones_usuario($cfg, $usuarioId) as $o) {
            if ($o['tipo'] === 'acceso') $acceso += (int) $o['estado']['disponibles'];
            else $descuento += (int) $o['estado']['disponibles'];
        }
        $out[] = $f + ['acceso' => $acceso, 'descuento' => $descuento, 'url' => rtrim(SITE_URL, '/') . '/index.php?action=' . ($cid ? 'curso' : 'evento') . '&slug=' . urlencode((string) $f['slug']) . ''];
    }
    return $out;
}

/* ───────────── DO02 · Migración de promotores existentes ───────────── */

/** Clasifica: red (tiene patrocinador), raíz (sin patrocinador con equipo o con términos nuevos), automático (resto). */
function red3_migracion_clasificar(mysqli $conn): array
{
    red3_asegurar_esquema($conn);
    $sql = "SELECT p.id, p.usuario_id, p.estado, p.terminos_version, p.migracion, p.alta_tipo, u.username_cache nombre, u.email_cache correo,
              rp.patrocinador_id, (SELECT COUNT(*) FROM red_patrocinios h WHERE h.patrocinador_id=p.usuario_id) hijos,
              (SELECT COALESCE(SUM(monto_comision),0) FROM comisiones c WHERE c.promotor_id=p.id AND c.estado='disponible') disponible,
              (SELECT COALESCE(SUM(monto_comision),0) FROM comisiones c WHERE c.promotor_id=p.id AND c.estado IN ('pendiente','esperando_pago','reserva')) por_liberar
            FROM comision_promotores p JOIN usuarios_perfil u ON u.id=p.usuario_id LEFT JOIN red_patrocinios rp ON rp.usuario_id=p.usuario_id
            WHERE p.migracion IS NULL OR p.migracion<>'retirado_automatico' ORDER BY u.username_cache";
    $out = [];
    foreach ($conn->query($sql) as $r) {
        if ($r['patrocinador_id'] !== null) $r['clase'] = 'red';
        elseif (in_array($r['alta_tipo'], ['independiente', 'pionero'], true)) $r['clase'] = 'independiente';
        elseif ((int) $r['hijos'] > 0 || ($r['terminos_version'] !== null && $r['terminos_version'] !== 'legado')) $r['clase'] = 'raiz';
        elseif ($r['estado'] === 'activo') $r['clase'] = 'automatico';
        else $r['clase'] = 'sin_condicion';
        $out[] = $r;
    }
    return $out;
}

/** Retira la condición comercial de los automáticos elegidos; conserva saldos, compras, orígenes e historial. */
function red3_migracion_aplicar(mysqli $conn, array $promotorIds, string $motivo, int $adminId): int
{
    if (trim($motivo) === '') throw new RuntimeException('Escribe el motivo de la migración.');
    $porId = [];
    foreach (red3_migracion_clasificar($conn) as $r) $porId[(int) $r['id']] = $r;
    $n = 0;
    foreach ($porId as $id => $r) {
        if (in_array($r['clase'], ['red', 'raiz', 'independiente'], true)) {
            $s = $conn->prepare('UPDATE comision_promotores SET migracion=? WHERE id=? AND migracion IS NULL');
            $s->bind_param('si', $r['clase'], $id);
            $s->execute();
            $s->close();
        }
    }
    foreach (array_unique(array_map('intval', $promotorIds)) as $id) {
        $r = $porId[$id] ?? null;
        if (!$r || $r['clase'] !== 'automatico') continue;
        if ((int) $r['usuario_id'] === $adminId) continue; // DO03: no sobre sí mismo
        $m = mb_substr('Migración v3: automático sin red · ' . trim($motivo), 0, 255);
        $s = $conn->prepare("UPDATE comision_promotores SET estado='invitado', terminos_version=NULL, terminos_aceptados_at=NULL, migracion='retirado_automatico', estado_motivo=?, estado_cambiado_por=?, estado_cambiado_at=NOW() WHERE id=? AND estado='activo'");
        $s->bind_param('sii', $m, $adminId, $id);
        $s->execute();
        if ($s->affected_rows) {
            $n++;
            comisiones_auditar($conn, $adminId, 'migracion_v3', 'comision_promotores', $id, $motivo, ['antes' => 'activo', 'despues' => 'sin rol comercial', 'saldo_disponible' => $r['disponible']]);
        }
        $s->close();
    }
    return $n;
}

/* ───────────── DO04 · Reserva, fondo y controversias ───────────── */

/**
 * Participaciones generadas DURANTE la suspensión → reserva condicional.
 * Lo anterior a la suspensión sigue su curso normal (se conserva).
 */
function red3_aplicar_reserva(mysqli $conn, ?int $promotorId = null): void
{
    if (!red3_on($conn)) return;
    $filtro = $promotorId ? ' AND c.promotor_id=' . (int) $promotorId : '';
    $conn->query("UPDATE comisiones c JOIN comision_promotores p ON p.id=c.promotor_id SET c.estado='reserva' WHERE p.estado='suspendido' AND c.estado='pendiente' AND c.movimiento='comision' AND p.estado_cambiado_at IS NOT NULL AND c.created_at>=p.estado_cambiado_at$filtro");
}

/** Reincorporación: la reserva pasa a retención ordinaria (no se paga sola). */
function red3_reserva_a_retencion(mysqli $conn, int $promotorId): int
{
    $dias = max(0, (int) comisiones_config($conn)['dias_retencion']);
    $s = $conn->prepare("UPDATE comisiones SET estado='pendiente', disponible_at=DATE_ADD(NOW(), INTERVAL ? DAY) WHERE promotor_id=? AND estado='reserva'");
    $s->bind_param('ii', $dias, $promotorId);
    $s->execute();
    $n = $s->affected_rows;
    $s->close();
    return $n;
}

function red3_reserva_fondo(mysqli $conn, int $promotorId, string $motivo, bool $confirmo, int $adminId): float
{
    $motivo = trim($motivo);
    if ($motivo === '' || !$confirmo) throw new RuntimeException('Se requiere resolución documentada y confirmar que el plazo venció sin regularización.');
    $s = $conn->prepare('SELECT usuario_id, estado FROM comision_promotores WHERE id=?');
    $s->bind_param('i', $promotorId);
    $s->execute();
    $p = $s->get_result()->fetch_assoc();
    $s->close();
    if (!$p || $p['estado'] !== 'suspendido') throw new RuntimeException('Solo aplica a promotores suspendidos.');
    red3_no_propio($adminId, (int) $p['usuario_id'], 'una reserva a tu nombre');
    $total = 0.0;
    $conn->begin_transaction();
    try {
        $filas = $conn->query("SELECT id, monto_comision FROM comisiones WHERE promotor_id=" . (int) $promotorId . " AND estado='reserva' FOR UPDATE")->fetch_all(MYSQLI_ASSOC);
        $m = mb_substr($motivo, 0, 255);
        foreach ($filas as $c) {
            $conn->query("UPDATE comisiones SET estado='fondo' WHERE id=" . (int) $c['id']);
            $s = $conn->prepare('INSERT IGNORE INTO comision_fondo (comision_id,promotor_id,monto,motivo,admin_id) VALUES (?,?,?,?,?)');
            $s->bind_param('iidsi', $c['id'], $promotorId, $c['monto_comision'], $m, $adminId);
            $s->execute();
            $s->close();
            $total += (float) $c['monto_comision'];
        }
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
    comisiones_auditar($conn, $adminId, 'reserva_fondo', 'comision_promotores', $promotorId, $motivo, ['monto' => round($total, 2)]);
    return round($total, 2);
}

/** Retiene SOLO el importe identificado de una comisión disponible/en retención. */
function red3_controversia_abrir(mysqli $conn, int $comisionId, float $monto, string $motivo, int $adminId): void
{
    $motivo = trim($motivo);
    $monto = round($monto, 2);
    if ($motivo === '' || $monto <= 0) throw new RuntimeException('Indica el importe y la causa documentada.');
    $c = $conn->query("SELECT c.*, p.usuario_id promotor_usuario FROM comisiones c JOIN comision_promotores p ON p.id=c.promotor_id WHERE c.id=" . (int) $comisionId)->fetch_assoc();
    if (!$c || !in_array($c['estado'], ['disponible', 'pendiente'], true) || (float) $c['monto_comision'] <= 0) throw new RuntimeException('Esa comisión no está disponible ni en retención.');
    red3_no_propio($adminId, (int) $c['promotor_usuario'], 'una controversia sobre tus comisiones');
    $orig = (float) $c['monto_comision'];
    if ($monto > $orig + 0.001) throw new RuntimeException('El importe supera la comisión ($' . number_format($orig, 2) . ').');
    $m = mb_substr($motivo, 0, 255);
    if (abs($monto - $orig) < 0.005) {
        $s = $conn->prepare("UPDATE comisiones SET estado='controversia', controversia_motivo=? WHERE id=?");
        $s->bind_param('si', $m, $comisionId);
        $s->execute();
        $s->close();
    } else {
        // Se divide: la fila original conserva el resto; la nueva (sin pago_id para no chocar con la llave única) lleva el importe retenido.
        $baseParte = $orig != 0.0 ? round((float) $c['monto_base'] * $monto / $orig, 2) : 0.0;
        $conn->begin_transaction();
        $s = $conn->prepare('UPDATE comisiones SET monto_comision=monto_comision-?, monto_base=monto_base-? WHERE id=?');
        $s->bind_param('ddi', $monto, $baseParte, $comisionId);
        $s->execute();
        $s->close();
        $s = $conn->prepare("INSERT INTO comisiones (promotor_id,nivel,origen_promotor_id,comprador_id,tipo,item_id,monto_base,porcentaje,monto_comision,estado,disponible_at,venta_id,movimiento,reparto_rol,cobro_ref,controversia_motivo,dividida_de_id) VALUES (?,?,?,?,?,?,?,?,?,'controversia',?,?,'comision',?,?,?,?)");
        $s->bind_param('iiiisidddsisssi', $c['promotor_id'], $c['nivel'], $c['origen_promotor_id'], $c['comprador_id'], $c['tipo'], $c['item_id'], $baseParte, $c['porcentaje'], $monto, $c['disponible_at'], $c['venta_id'], $c['reparto_rol'], $c['cobro_ref'], $m, $comisionId);
        $s->execute();
        $s->close();
        $conn->commit();
    }
    comisiones_auditar($conn, $adminId, 'controversia_abrir', 'comisiones', $comisionId, $motivo, ['monto' => $monto]);
}

function red3_controversia_resolver(mysqli $conn, int $comisionId, string $resultado, string $motivo, int $adminId): void
{
    $motivo = trim($motivo);
    if ($motivo === '') throw new RuntimeException('Escribe la resolución documentada.');
    $c = $conn->query("SELECT c.id, c.estado, p.usuario_id promotor_usuario FROM comisiones c JOIN comision_promotores p ON p.id=c.promotor_id WHERE c.id=" . (int) $comisionId)->fetch_assoc();
    if (!$c || $c['estado'] !== 'controversia') throw new RuntimeException('Esa controversia ya fue resuelta.');
    red3_no_propio($adminId, (int) $c['promotor_usuario'], 'una controversia sobre tus comisiones');
    $estado = $resultado === 'anular' ? 'cancelada' : 'disponible';
    $ref = $estado === 'cancelada' ? 'controversia' : null;
    $s = $conn->prepare('UPDATE comisiones SET estado=?, cancelada_ref=? WHERE id=?');
    $s->bind_param('ssi', $estado, $ref, $comisionId);
    $s->execute();
    $s->close();
    comisiones_auditar($conn, $adminId, 'controversia_' . ($estado === 'cancelada' ? 'anulada' : 'liberada'), 'comisiones', $comisionId, $motivo, null);
}

/* ───────────── DO01 · «Solicitar unirme al programa» ───────────── */

const RED3_COMPROMISO = 'Me comprometo a completar la orientación básica con un(a) promotor(a) certificado(a), a dar información veraz sobre los contenidos, precios y condiciones, a no prometer resultados personales ni económicos y a respetar la privacidad y la decisión de cada persona.';

/** Última solicitud registrada del usuario, o null. */
function red3_solicitud_de(mysqli $conn, int $usuarioId): ?array
{
    red3_asegurar_esquema($conn);
    $s = $conn->prepare('SELECT * FROM promotor_solicitudes WHERE usuario_id=? ORDER BY id DESC LIMIT 1');
    $s->bind_param('i', $usuarioId);
    $s->execute();
    $r = $s->get_result()->fetch_assoc();
    $s->close();
    return $r ?: null;
}

/**
 * Registro de alta al programa. Activación inmediata (sin aprobación): valida,
 * guarda la solicitud, datos bancarios opcionales, acepta términos y, si dijo
 * quién lo invitó, acepta esa invitación pendiente o le pide unirse a su equipo
 * (esa persona debe aceptar).
 */
function red3_solicitud_enviar(mysqli $conn, int $usuarioId, array $d): string
{
    red3_asegurar_esquema($conn);
    $txt = static fn($k, $max) => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($d[$k] ?? ''))), 0, $max);
    $nombre = $txt('nombre', 150);
    $ciudad = $txt('ciudad', 100);
    $region = $txt('estado_region', 100);
    $motivo = mb_substr(trim((string) ($d['motivo'] ?? '')), 0, 2000);
    $wa = preg_replace('/\D+/', '', (string) ($d['whatsapp'] ?? ''));
    if (mb_strlen($nombre) < 3) throw new RuntimeException('Escribe tu nombre completo.');
    if (strlen($wa) < 10 || strlen($wa) > 15) throw new RuntimeException('Escribe tu WhatsApp con lada (10 dígitos o más).');
    if (strlen($wa) === 10) $wa = '52' . $wa; // México por defecto
    if ($ciudad === '' || $region === '') throw new RuntimeException('Escribe tu ciudad y tu estado.');
    if (mb_strlen($motivo) < 20) throw new RuntimeException('Cuéntanos con un poco más de detalle por qué quieres unirte (mínimo 20 caracteres).');
    if (empty($d['mayor_edad'])) throw new RuntimeException('Para unirte debes ser mayor de 18 años.');
    if (empty($d['compromiso'])) throw new RuntimeException('Marca tu compromiso como promotor(a).');
    if (empty($d['acepto'])) throw new RuntimeException('Acepta los términos y condiciones del programa.');

    $p = comisiones_obtener_o_crear_promotor($conn, $usuarioId);
    if (in_array($p['estado'], ['suspendido', 'retirado', 'bloqueado'], true)) throw new RuntimeException('Tu cuenta de promotor(a) no está disponible. Escríbenos si crees que es un error.');
    if (red3_promotor_activo($p)) throw new RuntimeException('Tu cuenta de promotor(a) ya está activa.');

    // Quién lo invitó (opcional).
    $invito = null;
    $invTxt = trim((string) ($d['invito'] ?? ''));
    if ($invTxt !== '') {
        $ip = red3_buscar_promotor($conn, $invTxt);
        if (!$ip || !red3_promotor_activo($ip) || (int) $ip['usuario_id'] === $usuarioId) throw new RuntimeException('No encontramos a un(a) promotor(a) activo(a) con ese correo, usuario o código. Puedes dejarlo vacío.');
        $invito = (int) $ip['usuario_id'];
    }

    // Datos bancarios (opcionales; si se llenan, completos).
    $titular = $txt('titular', 180);
    $banco = $txt('banco', 120);
    $clabe = preg_replace('/\D+/', '', (string) ($d['clabe'] ?? ''));
    $hayBanco = $titular !== '' || $banco !== '' || $clabe !== '';
    if ($hayBanco && ($titular === '' || $banco === '' || strlen($clabe) !== 18)) throw new RuntimeException('Si capturas tus datos bancarios, completa titular, banco y una CLABE de 18 dígitos (o déjalos vacíos para después).');

    $conn->begin_transaction();
    try {
        $version = (string) red11_cfg($conn)['terminos_version'];
        $contacto = empty($d['contacto_whatsapp']) ? 0 : 1;
        $ipCliente = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
        $s = $conn->prepare('INSERT INTO promotor_solicitudes (usuario_id,promotor_id,nombre,whatsapp,ciudad,estado_region,motivo,invito_id,contacto_whatsapp,mayor_edad,compromiso,terminos_version,ip) VALUES (?,?,?,?,?,?,?,?,?,1,1,?,?)');
        $s->bind_param('iisssssiiss', $usuarioId, $p['id'], $nombre, $wa, $ciudad, $region, $motivo, $invito, $contacto, $version, $ipCliente);
        $s->execute();
        $s->close();
        if ($hayBanco) {
            $cif = comisiones_cifrar($clabe);
            $ult = substr($clabe, -4);
            $s = $conn->prepare('UPDATE comision_promotores SET titular=?,banco=?,clabe_cifrada=?,clabe_ultimos4=?,datos_validados_at=NULL,datos_validados_por=NULL WHERE id=?');
            $s->bind_param('ssssi', $titular, $banco, $cif, $ult, $p['id']);
            $s->execute();
            $s->close();
        }
        // El WhatsApp también queda en su perfil si aún no tenía teléfono.
        $s = $conn->prepare("UPDATE usuarios_perfil SET telefono=? WHERE id=? AND (telefono IS NULL OR telefono='')");
        $s->bind_param('si', $wa, $usuarioId);
        $s->execute();
        $s->close();
        red11_aceptar_terminos($conn, $usuarioId);
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }

    // Sin invitación ni equipo (2026-12-10): entra al equipo configurado (Srivas) en vez de iniciar su propia red.
    $msgDefault = '';
    if ($invito === null && red_patrocinador_id($conn, $usuarioId, true) === null && !red11_inv_recibidas($conn, $usuarioId)
        && (int) comisiones_config($conn)['red_activa']) {
        $def = red3_equipo_default($conn);
        if ($def && $def !== $usuarioId) {
            try {
                red_asignar($conn, $usuarioId, $def, 'admin', null);
                red11_inv_avisar_aceptada($conn, $def, $usuarioId);
                $msgDefault = ' Ya formas parte del equipo de ' . red_nombre_usuario($conn, $def) . '.';
            } catch (Throwable $e) {
                // Si no procede (p. ej. círculo en la red), queda como raíz propia, igual que antes.
            }
        }
    }
    // Queda registrado desde el alta si entró sin invitación, para que nunca se le retire como «automático».
    red3_marcar_alta($conn, $usuarioId, $invito !== null || red_patrocinador_id($conn, $usuarioId, true) !== null ? 'invitacion' : 'independiente');
    $msg = '¡Bienvenido(a) a Promueve y gana! Tu cuenta de promotor(a) ya está activa.' . $msgDefault;
    if ($invito !== null && (int) ($cfg = comisiones_config($conn))['red_activa'] && red_patrocinador_id($conn, $usuarioId, true) === null) {
        try {
            $pend = null;
            foreach (red11_inv_recibidas($conn, $usuarioId) as $inv) if ((int) $inv['patrocinador_id'] === $invito) { $pend = $inv; break; }
            $reg = red3_registro_de($conn, $usuarioId);
            if ($reg && (int) $reg['promotor_usuario_id'] === $invito) {
                // Quien lo registró desde su cuenta: entra directo a su equipo (decisión del 2026-12-09).
                red_asignar($conn, $usuarioId, $invito, 'registro', $usuarioId);
                red11_inv_avisar_aceptada($conn, $invito, $usuarioId);
                $msg .= ' Ya formas parte del equipo de ' . red_nombre_usuario($conn, $invito) . '.';
            } elseif ($pend) {
                red11_inv_responder($conn, $usuarioId, (int) $pend['id'], true);
                $msg .= ' Ya formas parte del equipo de ' . red_nombre_usuario($conn, $invito) . '.';
            } else {
                red3_vinculo_solicitar($conn, $usuarioId, (string) red11_promotor_por_usuario($conn, $invito)['codigo'], true);
                $msg .= ' Enviamos tu solicitud para unirte al equipo de ' . red_nombre_usuario($conn, $invito) . '; falta que la acepte.';
            }
        } catch (Throwable $e) {
            $msg .= ' No pudimos unirte al equipo de quien te invitó: ' . $e->getMessage();
        }
    }
    comisiones_auditar($conn, $usuarioId, 'solicitud_promotor', 'comision_promotores', (int) $p['id'], null, ['invito' => $invito, 'contacto_whatsapp' => !empty($d['contacto_whatsapp'])]);
    return $msg . ' Un(a) promotor(a) certificado(a) te acompañará en tu orientación básica.';
}

/** Promotores activos con orientación incompleta que autorizaron contacto por WhatsApp (para certificados y admins). */
function red3_pendientes_orientacion(mysqli $conn, int $excluir = 0): array
{
    red3_asegurar_esquema($conn);
    $total = count(RED3_ORIENTACION);
    $s = $conn->prepare("SELECT s.usuario_id, s.nombre, s.whatsapp, s.ciudad, s.estado_region, s.created_at,
               (SELECT COUNT(*) FROM promotor_orientacion o WHERE o.promotor_id=p.id) temas
        FROM promotor_solicitudes s
        JOIN (SELECT usuario_id, MAX(id) id FROM promotor_solicitudes GROUP BY usuario_id) u ON u.id=s.id
        JOIN comision_promotores p ON p.usuario_id=s.usuario_id AND p.estado='activo'
        WHERE s.contacto_whatsapp=1 AND s.usuario_id<>?
        HAVING temas < ? ORDER BY s.created_at DESC LIMIT 100");
    $s->bind_param('ii', $excluir, $total);
    $s->execute();
    $f = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return $f;
}

/** Últimas solicitudes (admin). */
function red3_solicitudes_recientes(mysqli $conn, int $limite = 200): array
{
    red3_asegurar_esquema($conn);
    $s = $conn->prepare("SELECT s.*, u.email_cache correo, iu.username_cache invito_nombre, p.estado estado_promotor,
               (SELECT COUNT(*) FROM promotor_orientacion o WHERE o.promotor_id=s.promotor_id) temas
        FROM promotor_solicitudes s JOIN usuarios_perfil u ON u.id=s.usuario_id
        LEFT JOIN usuarios_perfil iu ON iu.id=s.invito_id LEFT JOIN comision_promotores p ON p.id=s.promotor_id
        ORDER BY s.id DESC LIMIT ?");
    $s->bind_param('i', $limite);
    $s->execute();
    $f = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return $f;
}

/* ───────────── Acciones ───────────── */

/** Registro que hizo un(a) promotor(a) de esta persona (o null). */
function red3_registro_de(mysqli $conn, int $usuarioId): ?array
{
    red3_asegurar_esquema($conn);
    $s = $conn->prepare('SELECT * FROM promotor_registros WHERE usuario_id=?');
    $s->bind_param('i', $usuarioId);
    $s->execute();
    $r = $s->get_result()->fetch_assoc();
    $s->close();
    return $r ?: null;
}

/** Personas que registró un(a) promotor(a), con si ya entraron y su estado como promotor(a). */
function red3_registrados_por(mysqli $conn, int $promotorUid): array
{
    red3_asegurar_esquema($conn);
    $s = $conn->prepare("SELECT r.*, u.email_cache correo, (u.password_hash IS NOT NULL OR u.google_id IS NOT NULL OR u.ultimo_login IS NOT NULL) entro,
            p.estado estado_promotor, p.terminos_version
        FROM promotor_registros r JOIN usuarios_perfil u ON u.id=r.usuario_id LEFT JOIN comision_promotores p ON p.usuario_id=r.usuario_id
        WHERE r.promotor_usuario_id=? ORDER BY r.created_at DESC LIMIT 200");
    $s->bind_param('i', $promotorUid);
    $s->execute();
    $f = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return $f;
}

/** Correo de bienvenida con enlace (7 días, un solo uso) para que la persona cree su contraseña. */
function red3_registro_correo(mysqli $conn, int $usuarioId, int $promotorUid, string $tipo): void
{
    require_once __DIR__ . '/mailer.php';
    $token = bin2hex(random_bytes(32));
    $hash = hash('sha256', $token);
    $expira = date('Y-m-d H:i:s', time() + 7 * 86400);
    $s = $conn->prepare('INSERT INTO password_resets (usuario_id, token_hash, expira_en) VALUES (?, ?, ?)');
    $s->bind_param('iss', $usuarioId, $hash, $expira);
    $s->execute();
    $s->close();
    $correo = red11_correo_de($conn, $usuarioId);
    if ($correo === '' || !function_exists('enviar_email')) return;
    $quien = htmlspecialchars(red_nombre_usuario($conn, $promotorUid), ENT_QUOTES);
    $enlace = SITE_URL . '/index.php?action=restablecer_contrasena&bienvenida=1&token=' . $token;
    $extra = $tipo === 'promotor'
        ? '<p>' . $quien . ' te sumó a su equipo de <strong>Promueve y gana</strong>. Al entrar, completa tu registro y acepta los términos del programa para activarte como promotor(a).</p>'
        : '<p>' . $quien . ' será quien te acompañe en Academia Arjuna. Si algún día quieres compartir Arjuna y ganar comisiones, podrás unirte a Promueve y gana desde tu cuenta.</p>';
    $html = plantilla_email('Tu Cuenta Arjuna ya está lista',
        '<p>' . $quien . ' creó tu Cuenta Arjuna con este correo.</p>' . $extra
        . '<p>Crea tu contraseña con el botón (el enlace vence en 7 días). También puedes entrar con Google usando este mismo correo.</p>'
        . '<p style="font-size:13px;color:#666">Si no conoces a esta persona o no pediste la cuenta, ignora este correo o escríbenos.</p>',
        'Crear mi contraseña', $enlace);
    enviar_email($usuarioId, $correo, 'Tu Cuenta Arjuna ya está lista', $html, 'registro_por_promotor');
}

/**
 * Un(a) promotor(a) activo(a) registra a una persona: crea su cuenta (sin
 * contraseña; le llega un correo para crearla), la deja en su cartera (sus
 * compras elegibles le generan comisión) y, si eligió «promotor», además la
 * suma a su equipo: la persona activa su alta aceptando ella misma los términos
 * (red3_solicitud_enviar, con el formulario ya prellenado).
 */
function red3_registrar_persona(mysqli $conn, int $promotorUid, array $d): string
{
    red3_asegurar_esquema($conn);
    if (!red3_promotor_activo(red11_promotor_por_usuario($conn, $promotorUid))) throw new RuntimeException('Necesitas ser promotor(a) activo(a) para registrar personas.');
    $txt = static fn($k, $max) => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($d[$k] ?? ''))), 0, $max);
    $nombre = $txt('nombre', 150);
    $correo = mb_strtolower($txt('correo', 190));
    $ciudad = $txt('ciudad', 100);
    $region = $txt('estado_region', 100);
    $tipo = ($d['tipo'] ?? '') === 'promotor' ? 'promotor' : (($d['tipo'] ?? '') === 'consumidor' ? 'consumidor' : '');
    $wa = preg_replace('/\D+/', '', (string) ($d['whatsapp'] ?? ''));
    if (mb_strlen($nombre) < 3) throw new RuntimeException('Escribe el nombre completo de la persona.');
    if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Escribe un correo válido: ahí le llegará el enlace para crear su contraseña.');
    if (strlen($wa) < 10 || strlen($wa) > 15) throw new RuntimeException('Escribe su WhatsApp con lada (10 dígitos o más).');
    if (strlen($wa) === 10) $wa = '52' . $wa;
    if ($tipo === '') throw new RuntimeException('Elige si la registras como consumidor(a) o como promotor(a).');
    if (empty($d['autorizo'])) throw new RuntimeException('Confirma que la persona te autorizó a registrarla con estos datos.');
    $s = $conn->prepare('SELECT COUNT(*) FROM promotor_registros WHERE promotor_usuario_id=? AND created_at >= NOW() - INTERVAL 1 DAY');
    $s->bind_param('i', $promotorUid);
    $s->execute();
    $hoy = (int) $s->get_result()->fetch_row()[0];
    $s->close();
    if ($hoy >= RED_SUMAS_POR_DIA) throw new RuntimeException('Llegaste al máximo de ' . RED_SUMAS_POR_DIA . ' registros en 24 horas. Intenta mañana.');
    $s = $conn->prepare('SELECT 1 FROM usuarios_perfil WHERE LOWER(email_cache)=? LIMIT 1');
    $s->bind_param('s', $correo);
    $s->execute();
    $existe = (bool) $s->get_result()->fetch_row();
    $s->close();
    if ($existe) throw new RuntimeException('No se pudo registrar con ese correo: es posible que ya tenga una Cuenta Arjuna. Compártele tu enlace de promotor(a) o invítala a tu equipo por correo.');
    // Nombre de usuario único a partir del nombre.
    $usuario = $nombre;
    for ($i = 2; $i < 200; $i++) {
        $s = $conn->prepare('SELECT 1 FROM usuarios_perfil WHERE LOWER(username_cache)=LOWER(?) LIMIT 1');
        $s->bind_param('s', $usuario);
        $s->execute();
        $ocupado = (bool) $s->get_result()->fetch_row();
        $s->close();
        if (!$ocupado) break;
        $usuario = $nombre . ' ' . $i;
    }
    $conn->begin_transaction();
    try {
        $s = $conn->prepare("INSERT INTO usuarios_perfil (username_cache, email_cache, password_hash, telefono, rol, activo) VALUES (?, ?, NULL, ?, 'estudiante', 1)");
        $s->bind_param('sss', $usuario, $correo, $wa);
        $s->execute();
        $nuevoId = (int) $s->insert_id;
        $s->close();
        $s = $conn->prepare('INSERT INTO promotor_registros (promotor_usuario_id, usuario_id, tipo, nombre, whatsapp, ciudad, estado_region, ultimo_correo_at) VALUES (?,?,?,?,?,?,?,NOW())');
        $ciudadDb = $ciudad ?: null;
        $regionDb = $region ?: null;
        $s->bind_param('iisssss', $promotorUid, $nuevoId, $tipo, $nombre, $wa, $ciudadDb, $regionDb);
        $s->execute();
        $s->close();
        red11_origen_registrar($conn, $nuevoId, $promotorUid, 'registro', 'Registrado por su promotor(a) como ' . $tipo, 'vigente', $promotorUid);
        if ($tipo === 'promotor') {
            red_asignar($conn, $nuevoId, $promotorUid, 'registro', $promotorUid);
            comisiones_obtener_o_crear_promotor($conn, $nuevoId); // queda «sin activar» hasta que acepte términos
            red3_marcar_alta($conn, $nuevoId, 'invitacion');
        }
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
    comisiones_auditar($conn, $promotorUid, 'registro_persona', 'usuarios_perfil', $nuevoId, null, ['tipo' => $tipo]);
    try {
        red3_registro_correo($conn, $nuevoId, $promotorUid, $tipo);
    } catch (Throwable $e) {
        error_log('red3_registrar_persona correo: ' . $e->getMessage());
    }
    if ($tipo === 'promotor' && function_exists('notificacion_crear')) {
        notificacion_crear($nuevoId, 'aviso_admin', 'Completa tu registro en Promueve y gana', red_nombre_usuario($conn, $promotorUid) . ' te sumó a su equipo. Acepta los términos para activarte como promotor(a).', BASE_URL . '/panel/dashboard.php?action=comisiones#pyg-solicitud');
    }
    return 'Listo: registraste a ' . $nombre . ' como ' . ($tipo === 'promotor' ? 'promotor(a) de tu equipo' : 'consumidor(a) de tu cartera')
        . '. Le enviamos un correo a ' . $correo . ' para que cree su contraseña.';
}

/** Reenvía el correo para crear contraseña (si aún no entra). Máximo 3 envíos, uno por hora. */
function red3_registro_reenviar(mysqli $conn, int $promotorUid, int $registroId): string
{
    red3_asegurar_esquema($conn);
    $r = null;
    foreach (red3_registrados_por($conn, $promotorUid) as $x) if ((int) $x['id'] === $registroId) $r = $x;
    if (!$r) throw new RuntimeException('No encontramos ese registro.');
    if ((int) $r['entro']) throw new RuntimeException($r['nombre'] . ' ya entró a su cuenta.');
    if ((int) $r['correos_enviados'] >= 3) throw new RuntimeException('Ya se enviaron 3 correos. Pídele que use «¿Olvidaste tu contraseña?» con su correo o que entre con Google.');
    if ($r['ultimo_correo_at'] && strtotime((string) $r['ultimo_correo_at']) > time() - 3600) throw new RuntimeException('Espera una hora antes de reenviar el correo.');
    red3_registro_correo($conn, (int) $r['usuario_id'], $promotorUid, (string) $r['tipo']);
    $s = $conn->prepare('UPDATE promotor_registros SET correos_enviados=correos_enviados+1, ultimo_correo_at=NOW() WHERE id=?');
    $s->bind_param('i', $registroId);
    $s->execute();
    $s->close();
    return 'Reenviamos el correo a ' . $r['correo'] . '.';
}

require_once __DIR__ . '/red_ventas_sin_enlace.php';

const RED3_ACCIONES_USUARIO = ['red3_vse_solicitar', 'red3_registrar_persona', 'red3_registro_reenviar', 'red3_solicitud', 'red3_orientacion_registrar', 'red3_seguir_mentor', 'red3_seguir', 'red3_vinculo_solicitar', 'red3_vinculo_responder'];

function red3_accion_usuario(mysqli $conn, int $usuarioId, string $accion, array $post): string
{
    if (!red3_on($conn)) throw new RuntimeException('Esta función no está disponible por ahora.');
    switch ($accion) {
        case 'red3_vse_solicitar':
            return red3_vse_solicitar($conn, $usuarioId, $post);
        case 'red3_registrar_persona':
            return red3_registrar_persona($conn, $usuarioId, $post);
        case 'red3_registro_reenviar':
            return red3_registro_reenviar($conn, $usuarioId, (int) ($post['registro_id'] ?? 0));
        case 'red3_solicitud':
            return red3_solicitud_enviar($conn, $usuarioId, $post);
        case 'red3_orientacion_registrar':
            return red3_orientacion_registrar($conn, $usuarioId, (string) ($post['destino'] ?? ''), (array) ($post['temas'] ?? []));
        case 'red3_seguir_mentor':
            return red3_seguir_mentor($conn, $usuarioId, (int) ($post['mentor_id'] ?? 0));
        case 'red3_seguir':
            $p = red3_buscar_promotor($conn, (string) ($post['destino'] ?? ''));
            if (!$p) throw new RuntimeException('No encontramos a ese promotor(a). Usa su correo, usuario o código.');
            if (in_array((int) $p['usuario_id'], red3_seguidos($conn, $usuarioId), true)) return 'Ya sigues a ' . red_nombre_usuario($conn, (int) $p['usuario_id']) . '.';
            return red3_seguir_mentor($conn, $usuarioId, (int) $p['usuario_id']);
        case 'red3_vinculo_solicitar':
            return red3_vinculo_solicitar($conn, $usuarioId, (string) ($post['destino'] ?? ''), !empty($post['consiento']));
        case 'red3_vinculo_responder':
            return red3_vinculo_responder($conn, $usuarioId, (int) ($post['invitacion_id'] ?? 0), ($post['respuesta'] ?? '') === 'aceptar');
    }
    throw new RuntimeException('Acción no válida.');
}

function red3_admin_accion(mysqli $conn, string $accion, array $post, int $adminId): string
{
    red3_asegurar_esquema($conn);
    switch ($accion) {
        case 'red3_config':
            $nuevo = isset($post['red_v3']) ? 1 : 0;
            $antes = (int) (comisiones_config($conn)['red_v3'] ?? 0);
            $motivo = trim((string) ($post['motivo'] ?? ''));
            if ($nuevo !== $antes && $motivo === '') throw new RuntimeException('Escribe el motivo / la aprobación para cambiar el interruptor v3.');
            $conn->query('UPDATE comision_config SET red_v3=' . $nuevo . ' WHERE id=1');
            comisiones_auditar($conn, $adminId, 'red_v3', 'comision_config', 1, $motivo ?: null, ['antes' => $antes, 'despues' => $nuevo]);
            $extra = '';
            if (array_key_exists('equipo_default', $post)) {
                $q = trim((string) $post['equipo_default']);
                $nuevoDef = 0;
                if ($q !== '') {
                    $pd = red3_buscar_promotor($conn, $q);
                    if (!red3_promotor_activo($pd)) throw new RuntimeException('No encontramos a un(a) promotor(a) activo(a) con ese correo, usuario o código para el equipo por defecto.');
                    $nuevoDef = (int) $pd['usuario_id'];
                }
                $antesDef = (int) ($conn->query('SELECT red_equipo_default FROM comision_config WHERE id=1')->fetch_row()[0] ?? 0);
                if ($nuevoDef !== $antesDef) {
                    $conn->query('UPDATE comision_config SET red_equipo_default=' . $nuevoDef . ' WHERE id=1');
                    comisiones_auditar($conn, $adminId, 'red_equipo_default', 'comision_config', 1, $motivo ?: null, ['antes' => $antesDef, 'despues' => $nuevoDef]);
                    $extra = $nuevoDef ? ' Quien se una sin invitación entrará al equipo de ' . red_nombre_usuario($conn, $nuevoDef) . '.' : ' Quien se una sin invitación iniciará su propia red.';
                }
            }
            return ($nuevo ? 'Modelo de roles v3 encendido.' : 'Modelo de roles v3 apagado.') . $extra;
        case 'red3_migracion':
            if (empty($post['revisado'])) throw new RuntimeException('Confirma que revisaste la clasificación.');
            $n = red3_migracion_aplicar($conn, (array) ($post['retirar'] ?? []), (string) ($post['motivo'] ?? ''), $adminId);
            return $n . ' condición(es) comercial(es) automática(s) retirada(s). Saldos, compras e historial se conservan.';
        case 'red3_fondo':
            $t = red3_reserva_fondo($conn, (int) ($post['promotor_id'] ?? 0), (string) ($post['motivo'] ?? ''), !empty($post['confirmo']), $adminId);
            return '$' . number_format($t, 2) . ' transferidos de la reserva al Fondo de Incentivos y Desarrollo.';
        case 'red3_vse_resolver':
            return red3_vse_resolver($conn, (int) ($post['solicitud_id'] ?? 0), $adminId, $post);
        case 'red3_controversia':
            red3_controversia_abrir($conn, (int) ($post['comision_id'] ?? 0), (float) ($post['monto'] ?? 0), (string) ($post['motivo'] ?? ''), $adminId);
            return 'Se retuvo exclusivamente el importe identificado.';
        case 'red3_controversia_resolver':
            red3_controversia_resolver($conn, (int) ($post['comision_id'] ?? 0), (string) ($post['resultado'] ?? 'liberar'), (string) ($post['motivo'] ?? ''), $adminId);
            return ($post['resultado'] ?? '') === 'anular' ? 'Importe anulado.' : 'Importe liberado: vuelve a estar disponible.';
    }
    throw new RuntimeException('Acción no válida.');
}
