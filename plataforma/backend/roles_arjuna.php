<?php
/**
 * Arquitectura Red Arjuna v1.1.1 — P2: roles, asignaciones y paneles.
 *
 * Una persona = un usuario Arjuna con cero, uno o varios roles simultáneos,
 * cada uno con su estado (invitado, activo, suspendido, retirado). El acceso
 * se decide por ROL y ALCANCE (la asignación), nunca por rango comercial.
 *
 *   facilitador        Facilitación: muchos a muchos con curso / evento / grupo.
 *                      Ve solo sus grupos: participantes y asistencia.
 *   mentor             Mentoría formativa: una asignación principal vigente por
 *                      participante y programa (curso/evento/grupo/ruta), con
 *                      suplente y consentimiento del participante. Ve avance
 *                      solo con consentimiento; notas privadas (mentor + admin).
 *   mentor_promotores  Mentoría comercial: un responsable vigente por promotor
 *                      (excepción pionera documentada). Ve productividad
 *                      comercial, nunca datos pedagógicos. No altera comisiones.
 *   creador            Propone contenido (cursos/eventos) con permiso por
 *                      contenido: borrador → revisión → aprobado → publicado.
 *                      Edita pero NO publica; publica administración.
 *
 * Nada aparece si administración no asigna roles: no hay interruptor.
 * Todo cambio queda en comision_auditoria (actor, motivo, fecha).
 */

const ROLES_ARJUNA = ['facilitador' => 'Facilitador(a) Arjuna', 'mentor' => 'Mentor(a) Arjuna', 'mentor_promotores' => 'Mentor(a) de promotores', 'creador' => 'Creador(a) de contenidos'];
const ROLES_ESTADOS = ['invitado' => 'Invitado', 'activo' => 'Activo', 'suspendido' => 'Suspendido', 'retirado' => 'Retirado'];
const ROLES_PROGRAMAS = ['curso' => 'Curso', 'evento' => 'Evento', 'grupo' => 'Grupo', 'ruta' => 'Ruta'];
const ROLES_PROPUESTA_ESTADOS = ['borrador' => 'Borrador', 'revision' => 'En revisión', 'aprobado' => 'Aprobado', 'publicado' => 'Publicado', 'rechazado' => 'Con cambios pedidos'];

function roles_asegurar_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;
    $listo = true;
    $t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $sql = [
        "CREATE TABLE IF NOT EXISTS usuario_roles (usuario_id INT UNSIGNED NOT NULL, rol ENUM('facilitador','mentor','mentor_promotores','creador') NOT NULL, estado ENUM('invitado','activo','suspendido','retirado') NOT NULL DEFAULT 'activo', motivo VARCHAR(255) NULL, asignado_por INT UNSIGNED NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, PRIMARY KEY (usuario_id,rol), KEY idx_roles_rol (rol,estado), CONSTRAINT fk_roles_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil(id) ON DELETE CASCADE) $t",
        "CREATE TABLE IF NOT EXISTS rol_facilitacion (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, facilitador_id INT UNSIGNED NOT NULL, tipo ENUM('curso','evento','grupo') NOT NULL, ref_id INT UNSIGNED NOT NULL, alcance VARCHAR(160) NULL, desde DATE NULL, hasta DATE NULL, estado ENUM('vigente','finalizada') NOT NULL DEFAULT 'vigente', motivo VARCHAR(255) NULL, asignado_por INT UNSIGNED NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, KEY idx_fac_ref (tipo,ref_id), KEY idx_fac_persona (facilitador_id,estado), CONSTRAINT fk_fac_usuario FOREIGN KEY (facilitador_id) REFERENCES usuarios_perfil(id) ON DELETE CASCADE) $t",
        "CREATE TABLE IF NOT EXISTS rol_mentoria (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, mentor_id INT UNSIGNED NOT NULL, suplente_id INT UNSIGNED NULL, participante_id INT UNSIGNED NOT NULL, programa_tipo ENUM('curso','evento','grupo','ruta') NOT NULL, programa_id INT UNSIGNED NOT NULL, desde DATE NULL, hasta DATE NULL, consentimiento ENUM('pendiente','aceptado','rechazado') NOT NULL DEFAULT 'pendiente', consentimiento_at DATETIME NULL, estado ENUM('vigente','finalizada') NOT NULL DEFAULT 'vigente', motivo VARCHAR(255) NULL, asignado_por INT UNSIGNED NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, KEY idx_men_part (participante_id,programa_tipo,programa_id,estado), KEY idx_men_mentor (mentor_id,estado), CONSTRAINT fk_men_part FOREIGN KEY (participante_id) REFERENCES usuarios_perfil(id) ON DELETE CASCADE, CONSTRAINT fk_men_mentor FOREIGN KEY (mentor_id) REFERENCES usuarios_perfil(id) ON DELETE CASCADE) $t",
        "CREATE TABLE IF NOT EXISTS rol_mentoria_comercial (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, mentor_id INT UNSIGNED NOT NULL, promotor_usuario_id INT UNSIGNED NOT NULL, desde DATE NULL, hasta DATE NULL, estado ENUM('vigente','finalizada') NOT NULL DEFAULT 'vigente', excepcion_pionera TINYINT(1) NOT NULL DEFAULT 0, motivo VARCHAR(255) NULL, asignado_por INT UNSIGNED NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, KEY idx_mc_prom (promotor_usuario_id,estado), KEY idx_mc_mentor (mentor_id,estado), CONSTRAINT fk_mc_prom FOREIGN KEY (promotor_usuario_id) REFERENCES usuarios_perfil(id) ON DELETE CASCADE, CONSTRAINT fk_mc_mentor FOREIGN KEY (mentor_id) REFERENCES usuarios_perfil(id) ON DELETE CASCADE) $t",
        "CREATE TABLE IF NOT EXISTS rol_mentoria_notas (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, asignacion_id INT UNSIGNED NOT NULL, autor_id INT UNSIGNED NOT NULL, nota TEXT NOT NULL, proximo_contacto DATE NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_notas_asig (asignacion_id), CONSTRAINT fk_notas_asig FOREIGN KEY (asignacion_id) REFERENCES rol_mentoria(id) ON DELETE CASCADE) $t",
        "CREATE TABLE IF NOT EXISTS rol_asistencia (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, tipo ENUM('curso','evento','grupo') NOT NULL, ref_id INT UNSIGNED NOT NULL, usuario_id INT UNSIGNED NOT NULL, fecha DATE NOT NULL, presente TINYINT(1) NOT NULL DEFAULT 1, marcado_por INT UNSIGNED NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uq_asistencia (tipo,ref_id,usuario_id,fecha), CONSTRAINT fk_asis_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil(id) ON DELETE CASCADE) $t",
        "CREATE TABLE IF NOT EXISTS rol_solicitudes (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, usuario_id INT UNSIGNED NOT NULL, tipo ENUM('mentor','facilitador','origen','mentor_comercial','otro') NOT NULL, referencia VARCHAR(190) NULL, mensaje TEXT NOT NULL, estado ENUM('abierta','atendida','rechazada') NOT NULL DEFAULT 'abierta', respuesta TEXT NULL, atendida_por INT UNSIGNED NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, KEY idx_sol_estado (estado), CONSTRAINT fk_sol_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil(id) ON DELETE CASCADE) $t",
        "CREATE TABLE IF NOT EXISTS contenido_permisos (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, usuario_id INT UNSIGNED NOT NULL, tipo ENUM('curso','evento') NOT NULL, contenido_id INT UNSIGNED NOT NULL DEFAULT 0, activo TINYINT(1) NOT NULL DEFAULT 1, motivo VARCHAR(255) NULL, otorgado_por INT UNSIGNED NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uq_permiso (usuario_id,tipo,contenido_id), CONSTRAINT fk_perm_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil(id) ON DELETE CASCADE) $t",
        "CREATE TABLE IF NOT EXISTS contenido_propuestas (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, usuario_id INT UNSIGNED NOT NULL, tipo ENUM('curso','evento') NOT NULL, contenido_id INT UNSIGNED NULL, titulo VARCHAR(150) NOT NULL, descripcion MEDIUMTEXT NULL, contenido MEDIUMTEXT NULL, estado ENUM('borrador','revision','aprobado','publicado','rechazado') NOT NULL DEFAULT 'borrador', notas_revision TEXT NULL, enviado_at DATETIME NULL, revisado_por INT UNSIGNED NULL, revisado_at DATETIME NULL, publicado_por INT UNSIGNED NULL, publicado_at DATETIME NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, KEY idx_prop_estado (estado), KEY idx_prop_usuario (usuario_id), CONSTRAINT fk_prop_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil(id) ON DELETE CASCADE) $t",
    ];
    foreach ($sql as $q) if (!$conn->query($q)) throw new RuntimeException('No se pudieron preparar los roles: ' . $conn->error);
    // v3 (DO06): acreditación verificada por función especializada.
    $conn->query("ALTER TABLE usuario_roles ADD COLUMN IF NOT EXISTS acreditado TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS acreditacion_nota VARCHAR(255) NULL");
}

/** Con el modelo v3 encendido, un rol solo cuenta si además está acreditado (DO06). */
function roles_v3(mysqli $conn): bool
{
    return function_exists('red3_on') && red3_on($conn);
}

function roles_auditar(mysqli $conn, ?int $actor, string $accion, string $entidad, ?int $id, ?string $motivo = null, $detalle = null): void
{
    if (function_exists('comisiones_auditar')) comisiones_auditar($conn, $actor, $accion, $entidad, $id, $motivo, $detalle);
}

/** Roles activos de una persona: ['facilitador' => true, ...] (caché por petición). */
function roles_de(mysqli $conn, int $usuarioId, bool $refrescar = false): array
{
    static $cache = [];
    if ($refrescar) unset($cache[$usuarioId]);
    if (isset($cache[$usuarioId])) return $cache[$usuarioId];
    roles_asegurar_esquema($conn);
    $s = $conn->prepare("SELECT rol FROM usuario_roles WHERE usuario_id=? AND estado='activo'" . (roles_v3($conn) ? ' AND acreditado=1' : ''));
    $s->bind_param('i', $usuarioId);
    $s->execute();
    $r = [];
    foreach ($s->get_result() as $f) $r[$f['rol']] = true;
    $s->close();
    return $cache[$usuarioId] = $r;
}

function roles_tiene(mysqli $conn, int $usuarioId, string $rol): bool
{
    return isset(roles_de($conn, $usuarioId)[$rol]);
}

function roles_nombre(mysqli $conn, ?int $usuarioId): string
{
    if (!$usuarioId) return '';
    $s = $conn->prepare('SELECT username_cache FROM usuarios_perfil WHERE id=?');
    $s->bind_param('i', $usuarioId);
    $s->execute();
    $n = (string) ($s->get_result()->fetch_row()[0] ?? '');
    $s->close();
    return $n;
}

function roles_programa_titulo(mysqli $conn, string $tipo, int $id): string
{
    $q = match ($tipo) {
        'curso' => 'SELECT titulo FROM cursos WHERE id=?',
        'evento' => 'SELECT titulo FROM eventos WHERE id=?',
        'grupo' => 'SELECT nombre FROM grupos WHERE id=?',
        'ruta' => 'SELECT titulo FROM rutas_aprendizaje WHERE id=?',
        default => null,
    };
    if (!$q) return '';
    $s = $conn->prepare($q);
    $s->bind_param('i', $id);
    $s->execute();
    $t = (string) ($s->get_result()->fetch_row()[0] ?? '');
    $s->close();
    return $t;
}

function roles_programas(mysqli $conn): array
{
    return [
        'curso' => $conn->query('SELECT id, titulo nombre FROM cursos ORDER BY activo DESC, titulo')->fetch_all(MYSQLI_ASSOC),
        'evento' => $conn->query('SELECT id, titulo nombre FROM eventos ORDER BY activo DESC, fecha_inicio DESC')->fetch_all(MYSQLI_ASSOC),
        'grupo' => $conn->query('SELECT id, nombre FROM grupos ORDER BY activo DESC, nombre')->fetch_all(MYSQLI_ASSOC),
        'ruta' => $conn->query('SELECT id, titulo nombre FROM rutas_aprendizaje ORDER BY titulo')->fetch_all(MYSQLI_ASSOC),
    ];
}

/** Participantes de un curso/evento/grupo (para facilitación y validar mentorías). */
function roles_participantes(mysqli $conn, string $tipo, int $id): array
{
    $sql = match ($tipo) {
        'evento' => "SELECT u.id, u.username_cache, u.email_cache, i.estado FROM evento_inscripciones i JOIN usuarios_perfil u ON u.id=i.usuario_id WHERE i.evento_id=? AND i.estado<>'cancelado'",
        'grupo' => "SELECT u.id, u.username_cache, u.email_cache, 'miembro' estado FROM grupo_usuarios g JOIN usuarios_perfil u ON u.id=g.usuario_id WHERE g.grupo_id=?",
        'curso' => "SELECT u.id, u.username_cache, u.email_cache, 'inscrito' estado FROM usuarios_perfil u WHERE u.id IN (SELECT usuario_id FROM curso_inscripciones WHERE curso_id=? UNION SELECT usuario_id FROM pagos WHERE curso_id=? AND estado='confirmado' UNION SELECT gu.usuario_id FROM grupo_usuarios gu JOIN grupo_acceso_contenido ga ON ga.grupo_id=gu.grupo_id WHERE ga.tipo_contenido='curso' AND ga.contenido_id=?)",
        default => null,
    };
    if (!$sql) return [];
    $s = $conn->prepare($sql . ' ORDER BY u.username_cache LIMIT 500');
    if ($tipo === 'curso') $s->bind_param('iii', $id, $id, $id);
    else $s->bind_param('i', $id);
    $s->execute();
    $f = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return $f;
}

/* ───────────── Roles ───────────── */

function roles_asignar(mysqli $conn, int $usuarioId, string $rol, string $estado, string $motivo, int $adminId, ?bool $acreditado = null): void
{
    roles_asegurar_esquema($conn);
    if (!isset(ROLES_ARJUNA[$rol])) throw new RuntimeException('Rol no válido.');
    if (!isset(ROLES_ESTADOS[$estado])) throw new RuntimeException('Estado no válido.');
    $motivo = trim($motivo);
    if ($motivo === '') throw new RuntimeException('Escribe el motivo (nombramiento, acreditación o cambio).');
    if (roles_v3($conn)) {
        // DO06: activar una función especializada exige acreditación verificada; DO03: nadie se nombra a sí mismo.
        if ($estado === 'activo' && $usuarioId === $adminId) throw new RuntimeException('Otro responsable debe autorizar tu propio nombramiento.');
        if ($estado === 'activo' && !$acreditado) {
            $s = $conn->prepare('SELECT acreditado FROM usuario_roles WHERE usuario_id=? AND rol=?');
            $s->bind_param('is', $usuarioId, $rol);
            $s->execute();
            $ya = (int) ($s->get_result()->fetch_row()[0] ?? 0);
            $s->close();
            if (!$ya) throw new RuntimeException('Para activar una función especializada marca que la formación y acreditación están verificadas.');
        }
    }
    $m = mb_substr($motivo, 0, 255);
    $acr = $acreditado ? 1 : 0;
    $s = $conn->prepare('INSERT INTO usuario_roles (usuario_id,rol,estado,motivo,asignado_por,acreditado,acreditacion_nota) VALUES (?,?,?,?,?,?,IF(?=1,?,NULL)) ON DUPLICATE KEY UPDATE estado=VALUES(estado), motivo=VALUES(motivo), asignado_por=VALUES(asignado_por), acreditado=GREATEST(acreditado,VALUES(acreditado)), acreditacion_nota=COALESCE(VALUES(acreditacion_nota),acreditacion_nota)');
    $s->bind_param('isssiiis', $usuarioId, $rol, $estado, $m, $adminId, $acr, $acr, $m);
    $s->execute();
    $s->close();
    roles_de($conn, $usuarioId, true);
    roles_auditar($conn, $adminId, 'rol_' . $estado, 'usuario_roles', $usuarioId, $motivo, ['rol' => $rol]);
}

/* ───────────── Asignaciones ───────────── */

function roles_fecha(?string $f): ?string
{
    $f = trim((string) $f);
    return $f !== '' && strtotime($f) ? date('Y-m-d', strtotime($f)) : null;
}

function roles_facilitacion_asignar(mysqli $conn, array $d, int $adminId): void
{
    $fac = (int) ($d['facilitador_id'] ?? 0);
    $tipo = (string) ($d['tipo'] ?? '');
    $ref = (int) ($d['ref_id'] ?? 0);
    if (!$fac || !in_array($tipo, ['curso', 'evento', 'grupo'], true) || !$ref) throw new RuntimeException('Elige facilitador(a) y el curso, evento o grupo.');
    if (!roles_tiene($conn, $fac, 'facilitador')) throw new RuntimeException('Esa persona no tiene el rol de facilitador(a) activo.');
    if (roles_programa_titulo($conn, $tipo, $ref) === '') throw new RuntimeException('Ese contenido no existe.');
    $alcance = mb_substr(trim((string) ($d['alcance'] ?? '')), 0, 160) ?: null;
    $desde = roles_fecha($d['desde'] ?? null);
    $hasta = roles_fecha($d['hasta'] ?? null);
    $motivo = mb_substr(trim((string) ($d['motivo'] ?? '')), 0, 255) ?: null;
    $s = $conn->prepare("SELECT id FROM rol_facilitacion WHERE facilitador_id=? AND tipo=? AND ref_id=? AND estado='vigente'");
    $s->bind_param('isi', $fac, $tipo, $ref);
    $s->execute();
    if ($s->get_result()->fetch_row()) throw new RuntimeException('Esa persona ya facilita ese contenido.');
    $s->close();
    $s = $conn->prepare('INSERT INTO rol_facilitacion (facilitador_id,tipo,ref_id,alcance,desde,hasta,motivo,asignado_por) VALUES (?,?,?,?,?,?,?,?)');
    $s->bind_param('isissssi', $fac, $tipo, $ref, $alcance, $desde, $hasta, $motivo, $adminId);
    $s->execute();
    $id = $s->insert_id;
    $s->close();
    roles_auditar($conn, $adminId, 'facilitacion_asignar', 'rol_facilitacion', $id, $motivo, compact('fac', 'tipo', 'ref', 'alcance', 'desde', 'hasta'));
}

/** Mentoría formativa: una principal vigente por participante + programa. */
function roles_mentoria_asignar(mysqli $conn, array $d, int $adminId): void
{
    $mentor = (int) ($d['mentor_id'] ?? 0);
    $part = (int) ($d['participante_id'] ?? 0);
    $tipo = (string) ($d['programa_tipo'] ?? '');
    $prog = (int) ($d['programa_id'] ?? 0);
    $sup = (int) ($d['suplente_id'] ?? 0) ?: null;
    if (!$mentor || !$part || !isset(ROLES_PROGRAMAS[$tipo]) || !$prog) throw new RuntimeException('Elige mentor(a), participante y programa.');
    if ($mentor === $part) throw new RuntimeException('Nadie puede ser su propio(a) mentor(a).');
    if (!roles_tiene($conn, $mentor, 'mentor')) throw new RuntimeException('Esa persona no tiene el rol de mentor(a) activo.');
    if ($sup && (!roles_tiene($conn, $sup, 'mentor') || $sup === $mentor || $sup === $part)) throw new RuntimeException('El suplente debe ser otro(a) mentor(a) activo(a).');
    if (roles_programa_titulo($conn, $tipo, $prog) === '') throw new RuntimeException('Ese programa no existe.');
    $motivo = trim((string) ($d['motivo'] ?? ''));
    $desde = roles_fecha($d['desde'] ?? null) ?? date('Y-m-d');
    $hasta = roles_fecha($d['hasta'] ?? null);
    $conn->begin_transaction();
    try {
        $s = $conn->prepare("SELECT id, mentor_id FROM rol_mentoria WHERE participante_id=? AND programa_tipo=? AND programa_id=? AND estado='vigente' FOR UPDATE");
        $s->bind_param('isi', $part, $tipo, $prog);
        $s->execute();
        $previa = $s->get_result()->fetch_assoc();
        $s->close();
        if ($previa) {
            if ($motivo === '') throw new RuntimeException('Ya tiene mentor(a) principal en ese programa: escribe el motivo del cambio.');
            $s = $conn->prepare("UPDATE rol_mentoria SET estado='finalizada', hasta=CURDATE() WHERE id=?");
            $s->bind_param('i', $previa['id']);
            $s->execute();
            $s->close();
        }
        $m = mb_substr($motivo, 0, 255) ?: null;
        $s = $conn->prepare('INSERT INTO rol_mentoria (mentor_id,suplente_id,participante_id,programa_tipo,programa_id,desde,hasta,motivo,asignado_por) VALUES (?,?,?,?,?,?,?,?,?)');
        $s->bind_param('iiisisssi', $mentor, $sup, $part, $tipo, $prog, $desde, $hasta, $m, $adminId);
        $s->execute();
        $id = $s->insert_id;
        $s->close();
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
    roles_auditar($conn, $adminId, 'mentoria_asignar', 'rol_mentoria', $id, $motivo ?: null, compact('mentor', 'sup', 'part', 'tipo', 'prog') + ['reemplaza' => $previa['id'] ?? null]);
    if (function_exists('notificacion_crear')) {
        notificacion_crear($part, 'aviso_admin', 'Tienes mentor(a) en ' . roles_programa_titulo($conn, $tipo, $prog), roles_nombre($conn, $mentor) . ' te acompañará. Confirma si estás de acuerdo en «Mi acompañamiento».', BASE_URL . '/panel/dashboard.php?action=acompanamiento');
    }
}

/** Mentoría comercial: un responsable vigente por promotor. No toca la genealogía ni comisiones. */
function roles_mentoria_comercial_asignar(mysqli $conn, array $d, int $adminId): void
{
    $mentor = (int) ($d['mentor_id'] ?? 0);
    $prom = (int) ($d['promotor_usuario_id'] ?? 0);
    $pionera = !empty($d['excepcion_pionera']) ? 1 : 0;
    $motivo = trim((string) ($d['motivo'] ?? ''));
    if (!$prom) throw new RuntimeException('Elige al promotor(a).');
    if ($pionera) {
        if ($motivo === '') throw new RuntimeException('Documenta la excepción pionera (motivo).');
        $mentor = 0;
    } else {
        if (!$mentor || $mentor === $prom) throw new RuntimeException('Elige un(a) mentor(a) de promotores distinto(a) del promotor(a).');
        if (!roles_tiene($conn, $mentor, 'mentor_promotores')) throw new RuntimeException('Esa persona no tiene el rol de mentor(a) de promotores activo.');
    }
    $conn->begin_transaction();
    try {
        $s = $conn->prepare("SELECT id FROM rol_mentoria_comercial WHERE promotor_usuario_id=? AND estado='vigente' FOR UPDATE");
        $s->bind_param('i', $prom);
        $s->execute();
        $previa = $s->get_result()->fetch_assoc();
        $s->close();
        if ($previa) {
            if ($motivo === '') throw new RuntimeException('Ya tiene responsable vigente: escribe el motivo del cambio.');
            $conn->query("UPDATE rol_mentoria_comercial SET estado='finalizada', hasta=CURDATE() WHERE id=" . (int) $previa['id']);
        }
        $m = mb_substr($motivo, 0, 255) ?: null;
        $desde = date('Y-m-d');
        $mentorDb = $mentor ?: $prom; // pionera: se registra sin mentor externo (mentor = la misma persona, marcada)
        $s = $conn->prepare('INSERT INTO rol_mentoria_comercial (mentor_id,promotor_usuario_id,desde,excepcion_pionera,motivo,asignado_por) VALUES (?,?,?,?,?,?)');
        $s->bind_param('iisisi', $mentorDb, $prom, $desde, $pionera, $m, $adminId);
        $s->execute();
        $id = $s->insert_id;
        $s->close();
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
    if ($pionera && function_exists('red3_marcar_alta')) red3_marcar_alta($conn, $prom, 'pionero'); // líder pionero(a): nunca se retira como automático
    roles_auditar($conn, $adminId, 'mentoria_comercial_asignar', 'rol_mentoria_comercial', $id, $motivo ?: null, ['mentor' => $mentor ?: null, 'promotor' => $prom, 'pionera' => $pionera, 'reemplaza' => $previa['id'] ?? null]);
}

function roles_finalizar(mysqli $conn, string $tabla, int $id, string $motivo, int $adminId): void
{
    if (!in_array($tabla, ['rol_facilitacion', 'rol_mentoria', 'rol_mentoria_comercial'], true)) throw new RuntimeException('No válido.');
    if (trim($motivo) === '') throw new RuntimeException('Escribe el motivo.');
    $conn->query("UPDATE $tabla SET estado='finalizada', hasta=COALESCE(hasta,CURDATE()) WHERE id=" . (int) $id . " AND estado='vigente'");
    roles_auditar($conn, $adminId, 'asignacion_finalizar', $tabla, $id, $motivo);
}

/* ───────────── Panel de facilitación ───────────── */

function roles_mis_facilitaciones(mysqli $conn, int $usuarioId): array
{
    $s = $conn->prepare("SELECT * FROM rol_facilitacion WHERE facilitador_id=? AND estado='vigente' AND (hasta IS NULL OR hasta>=CURDATE()) ORDER BY tipo, ref_id");
    $s->bind_param('i', $usuarioId);
    $s->execute();
    $f = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    foreach ($f as &$a) {
        $a['titulo'] = roles_programa_titulo($conn, $a['tipo'], (int) $a['ref_id']);
        $s = $conn->prepare("SELECT f.facilitador_id FROM rol_facilitacion f WHERE f.tipo=? AND f.ref_id=? AND f.estado='vigente' AND f.facilitador_id<>?");
        $s->bind_param('sii', $a['tipo'], $a['ref_id'], $usuarioId);
        $s->execute();
        $a['cofacilitadores'] = array_map(fn($r) => roles_nombre($conn, (int) $r['facilitador_id']), $s->get_result()->fetch_all(MYSQLI_ASSOC));
        $s->close();
    }
    return $f;
}

/** ¿Puede este usuario ver/registrar la asistencia de ese contenido? (solo facilitadores asignados o admin) */
function roles_facilita(mysqli $conn, int $usuarioId, string $tipo, int $ref): bool
{
    $s = $conn->prepare("SELECT 1 FROM rol_facilitacion WHERE facilitador_id=? AND tipo=? AND ref_id=? AND estado='vigente' AND (hasta IS NULL OR hasta>=CURDATE())");
    $s->bind_param('isi', $usuarioId, $tipo, $ref);
    $s->execute();
    $ok = (bool) $s->get_result()->fetch_row();
    $s->close();
    return $ok && roles_tiene($conn, $usuarioId, 'facilitador');
}

function roles_asistencia_guardar(mysqli $conn, int $usuarioId, array $d): int
{
    $tipo = (string) ($d['tipo'] ?? '');
    $ref = (int) ($d['ref_id'] ?? 0);
    if (!roles_facilita($conn, $usuarioId, $tipo, $ref)) throw new RuntimeException('No tienes asignado ese grupo.');
    $fecha = roles_fecha($d['fecha'] ?? null) ?? date('Y-m-d');
    $validos = array_column(roles_participantes($conn, $tipo, $ref), 'id');
    $presentes = array_map('intval', (array) ($d['presente'] ?? []));
    $n = 0;
    foreach ($validos as $uid) {
        $uid = (int) $uid;
        $p = in_array($uid, $presentes, true) ? 1 : 0;
        $s = $conn->prepare('INSERT INTO rol_asistencia (tipo,ref_id,usuario_id,fecha,presente,marcado_por) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE presente=VALUES(presente), marcado_por=VALUES(marcado_por)');
        $s->bind_param('siisii', $tipo, $ref, $uid, $fecha, $p, $usuarioId);
        $s->execute();
        $s->close();
        $n += $p;
    }
    return $n;
}

function roles_asistencia_de(mysqli $conn, string $tipo, int $ref, string $fecha): array
{
    $s = $conn->prepare('SELECT usuario_id, presente FROM rol_asistencia WHERE tipo=? AND ref_id=? AND fecha=?');
    $s->bind_param('sis', $tipo, $ref, $fecha);
    $s->execute();
    $r = [];
    foreach ($s->get_result() as $f) $r[(int) $f['usuario_id']] = (int) $f['presente'];
    $s->close();
    return $r;
}

/* ───────────── Panel de mentoría formativa ───────────── */

function roles_mis_mentoreados(mysqli $conn, int $mentorId): array
{
    $s = $conn->prepare("SELECT m.*, IF(m.mentor_id=?, 'principal', 'suplente') papel FROM rol_mentoria m WHERE (m.mentor_id=? OR m.suplente_id=?) AND m.estado='vigente' ORDER BY m.programa_tipo, m.programa_id");
    $s->bind_param('iii', $mentorId, $mentorId, $mentorId);
    $s->execute();
    $f = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    foreach ($f as &$a) {
        $a['participante'] = roles_nombre($conn, (int) $a['participante_id']);
        $a['programa'] = roles_programa_titulo($conn, $a['programa_tipo'], (int) $a['programa_id']);
        // Avance solo con consentimiento: datos mínimos necesarios.
        $a['avance'] = $a['consentimiento'] === 'aceptado' ? roles_avance($conn, (int) $a['participante_id'], $a['programa_tipo'], (int) $a['programa_id']) : null;
        $s = $conn->prepare('SELECT n.*, u.username_cache autor FROM rol_mentoria_notas n LEFT JOIN usuarios_perfil u ON u.id=n.autor_id WHERE n.asignacion_id=? ORDER BY n.id DESC LIMIT 5');
        $s->bind_param('i', $a['id']);
        $s->execute();
        $a['notas'] = $s->get_result()->fetch_all(MYSQLI_ASSOC);
        $s->close();
    }
    return $f;
}

function roles_avance(mysqli $conn, int $usuarioId, string $tipo, int $id): ?string
{
    if ($tipo === 'curso') {
        $s = $conn->prepare("SELECT (SELECT COUNT(*) FROM lecciones WHERE curso_id=?) total, (SELECT COUNT(*) FROM progreso WHERE usuario_id=? AND curso_id=? AND completado=1) hechas, (SELECT MAX(ultimo_acceso) FROM progreso WHERE usuario_id=? AND curso_id=?) ultimo");
        $s->bind_param('iiiii', $id, $usuarioId, $id, $usuarioId, $id);
        $s->execute();
        $f = $s->get_result()->fetch_assoc();
        $s->close();
        return (int) $f['hechas'] . ' de ' . (int) $f['total'] . ' lecciones' . ($f['ultimo'] ? ' · último acceso ' . date('d/m/Y', strtotime((string) $f['ultimo'])) : '');
    }
    if ($tipo === 'evento') {
        $s = $conn->prepare("SELECT (SELECT estado FROM evento_inscripciones WHERE usuario_id=? AND evento_id=? ORDER BY id DESC LIMIT 1) insc, (SELECT COUNT(*) FROM rol_asistencia WHERE tipo='evento' AND ref_id=? AND usuario_id=? AND presente=1) asis");
        $s->bind_param('iiii', $usuarioId, $id, $id, $usuarioId);
        $s->execute();
        $f = $s->get_result()->fetch_assoc();
        $s->close();
        return ($f['insc'] ? 'Inscripción: ' . $f['insc'] : 'Sin inscripción') . ' · asistencias registradas: ' . (int) $f['asis'];
    }
    if ($tipo === 'ruta') {
        $s = $conn->prepare('SELECT estado, ultimo_acceso_at FROM usuario_rutas WHERE usuario_id=? AND ruta_id=?');
        $s->bind_param('ii', $usuarioId, $id);
        $s->execute();
        $f = $s->get_result()->fetch_assoc();
        $s->close();
        return $f ? 'Ruta ' . str_replace('_', ' ', $f['estado']) . ($f['ultimo_acceso_at'] ? ' · último acceso ' . date('d/m/Y', strtotime((string) $f['ultimo_acceso_at'])) : '') : 'Aún no inicia la ruta';
    }
    $s = $conn->prepare("SELECT COUNT(*) FROM rol_asistencia WHERE tipo='grupo' AND ref_id=? AND usuario_id=? AND presente=1");
    $s->bind_param('ii', $id, $usuarioId);
    $s->execute();
    $n = (int) $s->get_result()->fetch_row()[0];
    $s->close();
    return 'Asistencias registradas: ' . $n;
}

function roles_nota_agregar(mysqli $conn, int $mentorId, array $d): void
{
    $id = (int) ($d['asignacion_id'] ?? 0);
    $s = $conn->prepare("SELECT 1 FROM rol_mentoria WHERE id=? AND (mentor_id=? OR suplente_id=?) AND estado='vigente' AND consentimiento='aceptado'");
    $s->bind_param('iii', $id, $mentorId, $mentorId);
    $s->execute();
    $ok = (bool) $s->get_result()->fetch_row();
    $s->close();
    if (!$ok || !roles_tiene($conn, $mentorId, 'mentor')) throw new RuntimeException('Solo puedes dar seguimiento a participantes asignados que aceptaron el acompañamiento.');
    $nota = trim((string) ($d['nota'] ?? ''));
    if ($nota === '') throw new RuntimeException('Escribe la nota de seguimiento.');
    $prox = roles_fecha($d['proximo_contacto'] ?? null);
    $s = $conn->prepare('INSERT INTO rol_mentoria_notas (asignacion_id,autor_id,nota,proximo_contacto) VALUES (?,?,?,?)');
    $s->bind_param('iiss', $id, $mentorId, $nota, $prox);
    $s->execute();
    $s->close();
}

/* ───────────── Panel de mentoría comercial ───────────── */

function roles_mis_promotores(mysqli $conn, int $mentorId): array
{
    $s = $conn->prepare("SELECT * FROM rol_mentoria_comercial WHERE mentor_id=? AND estado='vigente' AND excepcion_pionera=0 ORDER BY id");
    $s->bind_param('i', $mentorId);
    $s->execute();
    $f = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    foreach ($f as &$a) {
        $uid = (int) $a['promotor_usuario_id'];
        $a['nombre'] = roles_nombre($conn, $uid);
        $p = function_exists('red11_promotor_por_usuario') ? red11_promotor_por_usuario($conn, $uid) : null;
        $a['estado_promotor'] = $p['estado'] ?? 'sin cuenta';
        $a['rango'] = function_exists('red_rango') ? red_rango($conn, $uid) : null;
        $a['clientes'] = (int) $conn->query('SELECT COUNT(*) FROM comision_origenes WHERE referente_id=' . $uid)->fetch_row()[0];
    }
    return $f;
}

/* ───────────── Mi acompañamiento (participante) ───────────── */

function roles_mi_acompanamiento(mysqli $conn, int $usuarioId): array
{
    roles_asegurar_esquema($conn);
    $res = ['mentorias' => [], 'facilitadores' => [], 'origen' => null, 'mentor_comercial' => null, 'solicitudes' => []];
    $s = $conn->prepare("SELECT * FROM rol_mentoria WHERE participante_id=? AND estado='vigente' ORDER BY id DESC");
    $s->bind_param('i', $usuarioId);
    $s->execute();
    foreach ($s->get_result()->fetch_all(MYSQLI_ASSOC) as $m) {
        $m['mentor'] = roles_nombre($conn, (int) $m['mentor_id']);
        $m['suplente'] = roles_nombre($conn, $m['suplente_id'] ? (int) $m['suplente_id'] : null);
        $m['programa'] = roles_programa_titulo($conn, $m['programa_tipo'], (int) $m['programa_id']);
        $res['mentorias'][] = $m;
    }
    $s->close();
    // Facilitadores de los cursos/eventos/grupos donde participa.
    $s = $conn->prepare("SELECT f.tipo, f.ref_id, f.facilitador_id FROM rol_facilitacion f WHERE f.estado='vigente' AND (f.hasta IS NULL OR f.hasta>=CURDATE()) AND (
        (f.tipo='evento' AND EXISTS (SELECT 1 FROM evento_inscripciones i WHERE i.evento_id=f.ref_id AND i.usuario_id=? AND i.estado<>'cancelado'))
        OR (f.tipo='grupo' AND EXISTS (SELECT 1 FROM grupo_usuarios g WHERE g.grupo_id=f.ref_id AND g.usuario_id=?))
        OR (f.tipo='curso' AND (EXISTS (SELECT 1 FROM curso_inscripciones c WHERE c.curso_id=f.ref_id AND c.usuario_id=?) OR EXISTS (SELECT 1 FROM pagos p WHERE p.curso_id=f.ref_id AND p.usuario_id=? AND p.estado='confirmado'))))");
    $s->bind_param('iiii', $usuarioId, $usuarioId, $usuarioId, $usuarioId);
    $s->execute();
    foreach ($s->get_result()->fetch_all(MYSQLI_ASSOC) as $f) {
        $clave = $f['tipo'] . ':' . $f['ref_id'];
        $res['facilitadores'][$clave]['programa'] = roles_programa_titulo($conn, $f['tipo'], (int) $f['ref_id']);
        $res['facilitadores'][$clave]['tipo'] = $f['tipo'];
        $res['facilitadores'][$clave]['personas'][] = roles_nombre($conn, (int) $f['facilitador_id']);
    }
    $s->close();
    if (function_exists('red11_origen')) {
        $o = red11_origen($conn, $usuarioId);
        if ($o) $res['origen'] = $o + ['nombre' => roles_nombre($conn, (int) $o['referente_id'])];
    }
    $s = $conn->prepare("SELECT * FROM rol_mentoria_comercial WHERE promotor_usuario_id=? AND estado='vigente' LIMIT 1");
    $s->bind_param('i', $usuarioId);
    $s->execute();
    $mc = $s->get_result()->fetch_assoc();
    $s->close();
    if ($mc) $res['mentor_comercial'] = $mc + ['nombre' => $mc['excepcion_pionera'] ? '' : roles_nombre($conn, (int) $mc['mentor_id'])];
    $s = $conn->prepare('SELECT * FROM rol_solicitudes WHERE usuario_id=? ORDER BY id DESC LIMIT 10');
    $s->bind_param('i', $usuarioId);
    $s->execute();
    $res['solicitudes'] = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return $res;
}

function roles_hay_acompanamiento(mysqli $conn, int $usuarioId): bool
{
    $a = roles_mi_acompanamiento($conn, $usuarioId);
    // El origen comercial solo se muestra con Relaciones v1.1 encendido (antes no decide nada).
    return $a['mentorias'] || $a['facilitadores'] || $a['mentor_comercial'] || $a['solicitudes'] || ($a['origen'] && red11_flag($conn, 'relaciones_v11'));
}

/* ───────────── Creación de contenidos ───────────── */

function roles_creador_permisos(mysqli $conn, int $usuarioId): array
{
    $s = $conn->prepare("SELECT p.*, CASE WHEN p.contenido_id=0 THEN NULL WHEN p.tipo='curso' THEN (SELECT titulo FROM cursos WHERE id=p.contenido_id) ELSE (SELECT titulo FROM eventos WHERE id=p.contenido_id) END titulo FROM contenido_permisos p WHERE p.usuario_id=? AND p.activo=1 ORDER BY p.tipo, p.contenido_id");
    $s->bind_param('i', $usuarioId);
    $s->execute();
    $f = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return $f;
}

function roles_creador_puede(mysqli $conn, int $usuarioId, string $tipo, int $contenidoId): bool
{
    if (!roles_tiene($conn, $usuarioId, 'creador')) return false;
    $s = $conn->prepare('SELECT 1 FROM contenido_permisos WHERE usuario_id=? AND tipo=? AND contenido_id=? AND activo=1');
    $s->bind_param('isi', $usuarioId, $tipo, $contenidoId);
    $s->execute();
    $ok = (bool) $s->get_result()->fetch_row();
    $s->close();
    return $ok;
}

function roles_propuestas_de(mysqli $conn, int $usuarioId): array
{
    $s = $conn->prepare('SELECT * FROM contenido_propuestas WHERE usuario_id=? ORDER BY updated_at DESC LIMIT 50');
    $s->bind_param('i', $usuarioId);
    $s->execute();
    $f = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return $f;
}

/** El creador guarda (y opcionalmente envía a revisión) una propuesta. Nunca publica. */
function roles_propuesta_guardar(mysqli $conn, int $usuarioId, array $d): string
{
    $id = (int) ($d['propuesta_id'] ?? 0);
    $tipo = ($d['tipo'] ?? '') === 'evento' ? 'evento' : 'curso';
    $contenidoId = (int) ($d['contenido_id'] ?? 0);
    if ($id) {
        $s = $conn->prepare('SELECT * FROM contenido_propuestas WHERE id=? AND usuario_id=?');
        $s->bind_param('ii', $id, $usuarioId);
        $s->execute();
        $p = $s->get_result()->fetch_assoc();
        $s->close();
        if (!$p) throw new RuntimeException('Esa propuesta no existe.');
        if (!in_array($p['estado'], ['borrador', 'rechazado'], true)) throw new RuntimeException('Esta propuesta ya está en revisión o aprobada; no se puede editar.');
        $tipo = $p['tipo'];
        $contenidoId = (int) $p['contenido_id'];
    }
    if (!roles_creador_puede($conn, $usuarioId, $tipo, $contenidoId)) throw new RuntimeException($contenidoId ? 'No tienes permiso para editar ese contenido.' : 'No tienes permiso para proponer contenido nuevo de ese tipo.');
    $titulo = mb_substr(trim((string) ($d['titulo'] ?? '')), 0, 150);
    if ($titulo === '') throw new RuntimeException('Escribe el título.');
    $desc = trim((string) ($d['descripcion'] ?? ''));
    $cont = trim((string) ($d['contenido'] ?? ''));
    $enviar = !empty($d['enviar']);
    $estado = $enviar ? 'revision' : 'borrador';
    $cid = $contenidoId ?: null;
    if ($id) {
        $s = $conn->prepare('UPDATE contenido_propuestas SET titulo=?, descripcion=?, contenido=?, estado=?, enviado_at=IF(?="revision",NOW(),enviado_at) WHERE id=?');
        $s->bind_param('sssssi', $titulo, $desc, $cont, $estado, $estado, $id);
    } else {
        $s = $conn->prepare('INSERT INTO contenido_propuestas (usuario_id,tipo,contenido_id,titulo,descripcion,contenido,estado,enviado_at) VALUES (?,?,?,?,?,?,?,IF(?="revision",NOW(),NULL))');
        $s->bind_param('isisssss', $usuarioId, $tipo, $cid, $titulo, $desc, $cont, $estado, $estado);
    }
    $s->execute();
    $s->close();
    return $enviar ? 'Propuesta enviada a revisión.' : 'Borrador guardado.';
}

/**
 * Administración revisa: aprobar, pedir cambios o publicar. Publicar aplica
 * la propuesta: en un contenido existente cambia título/descripción (y el
 * contenido del evento); una propuesta nueva crea el curso/evento OCULTO
 * (activo=0) para que administración complete precio, fechas y acceso.
 */
function roles_propuesta_revisar(mysqli $conn, int $id, string $accion, string $notas, int $adminId): string
{
    $s = $conn->prepare('SELECT * FROM contenido_propuestas WHERE id=?');
    $s->bind_param('i', $id);
    $s->execute();
    $p = $s->get_result()->fetch_assoc();
    $s->close();
    if (!$p) throw new RuntimeException('La propuesta ya no existe.');
    if ((int) $p['usuario_id'] === $adminId) throw new RuntimeException('Separación de funciones: quien creó la propuesta no la revisa ni la publica.');
    if ($accion === 'rechazar') {
        if (trim($notas) === '') throw new RuntimeException('Escribe qué cambios pides.');
        $s = $conn->prepare("UPDATE contenido_propuestas SET estado='rechazado', notas_revision=?, revisado_por=?, revisado_at=NOW() WHERE id=? AND estado IN ('revision','aprobado')");
        $s->bind_param('sii', $notas, $adminId, $id);
        $s->execute();
        $s->close();
        roles_auditar($conn, $adminId, 'propuesta_cambios', 'contenido_propuestas', $id, $notas);
        if (function_exists('notificacion_crear')) notificacion_crear((int) $p['usuario_id'], 'aviso_admin', 'Tu propuesta necesita cambios', '«' . $p['titulo'] . '»: ' . $notas, BASE_URL . '/panel/dashboard.php?action=creador');
        return 'Se pidieron cambios a quien la propuso.';
    }
    if ($accion === 'aprobar') {
        if ($p['estado'] !== 'revision') throw new RuntimeException('Solo se aprueban propuestas en revisión.');
        $s = $conn->prepare("UPDATE contenido_propuestas SET estado='aprobado', notas_revision=NULLIF(?,''), revisado_por=?, revisado_at=NOW() WHERE id=?");
        $s->bind_param('sii', $notas, $adminId, $id);
        $s->execute();
        $s->close();
        roles_auditar($conn, $adminId, 'propuesta_aprobar', 'contenido_propuestas', $id, $notas ?: null);
        return 'Propuesta aprobada. Falta publicarla.';
    }
    if ($accion === 'publicar') {
        if ($p['estado'] !== 'aprobado') throw new RuntimeException('Primero aprueba la propuesta.');
        $tabla = $p['tipo'] === 'evento' ? 'eventos' : 'cursos';
        $contenidoId = (int) $p['contenido_id'];
        $conn->begin_transaction();
        try {
            if ($contenidoId) {
                if ($p['tipo'] === 'evento' && $p['contenido'] !== null && $p['contenido'] !== '') {
                    $s = $conn->prepare('UPDATE eventos SET titulo=?, descripcion=?, contenido=? WHERE id=?');
                    $s->bind_param('sssi', $p['titulo'], $p['descripcion'], $p['contenido'], $contenidoId);
                } else {
                    $s = $conn->prepare("UPDATE $tabla SET titulo=?, descripcion=? WHERE id=?");
                    $s->bind_param('ssi', $p['titulo'], $p['descripcion'], $contenidoId);
                }
                $s->execute();
                $s->close();
            } else {
                require_once __DIR__ . '/slug.php';
                $slug = ra_slug_unico($conn, $tabla, ra_slug($p['titulo'], $p['tipo']));
                if ($p['tipo'] === 'evento') {
                    // Fecha provisional (oculto): administración pone la real antes de publicarlo.
                    $s = $conn->prepare("INSERT INTO eventos (titulo,slug,descripcion,contenido,tipo,fecha_inicio,precio,activo) VALUES (?,?,?,?,'online',DATE_ADD(CURDATE(), INTERVAL 30 DAY),0,0)");
                    $s->bind_param('ssss', $p['titulo'], $slug, $p['descripcion'], $p['contenido']);
                } else {
                    $s = $conn->prepare('INSERT INTO cursos (titulo,slug,descripcion,precio,activo) VALUES (?,?,?,0,0)');
                    $s->bind_param('sss', $p['titulo'], $slug, $p['descripcion']);
                }
                $s->execute();
                $contenidoId = (int) $s->insert_id;
                $s->close();
                // El creador conserva permiso de proponer cambios sobre lo que creó.
                $s = $conn->prepare('INSERT IGNORE INTO contenido_permisos (usuario_id,tipo,contenido_id,motivo,otorgado_por) VALUES (?,?,?,?,?)');
                $m = 'Autor(a) de la propuesta #' . $id;
                $s->bind_param('isisi', $p['usuario_id'], $p['tipo'], $contenidoId, $m, $adminId);
                $s->execute();
                $s->close();
            }
            $s = $conn->prepare("UPDATE contenido_propuestas SET estado='publicado', contenido_id=?, publicado_por=?, publicado_at=NOW() WHERE id=?");
            $s->bind_param('iii', $contenidoId, $adminId, $id);
            $s->execute();
            $s->close();
            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            throw $e;
        }
        roles_auditar($conn, $adminId, 'propuesta_publicar', 'contenido_propuestas', $id, $notas ?: null, ['tipo' => $p['tipo'], 'contenido_id' => $contenidoId, 'nuevo' => !(int) $p['contenido_id']]);
        if (function_exists('notificacion_crear')) notificacion_crear((int) $p['usuario_id'], 'aviso_admin', 'Tu propuesta se publicó', '«' . $p['titulo'] . '» ya se aplicó en la plataforma.', BASE_URL . '/panel/dashboard.php?action=creador');
        return (int) $p['contenido_id'] ? 'Cambios publicados en el contenido.' : 'Contenido creado OCULTO: complétalo (precio, fechas, acceso) y publícalo desde su editor.';
    }
    throw new RuntimeException('Acción no válida.');
}

/* ───────────── Acciones ───────────── */

const ROLES_ACCIONES_USUARIO = ['rol_asistencia', 'rol_nota', 'rol_consentimiento', 'rol_solicitud', 'rol_propuesta', 'rol_origen'];

function roles_accion_usuario(mysqli $conn, int $usuarioId, string $accion, array $d): string
{
    roles_asegurar_esquema($conn);
    switch ($accion) {
        case 'rol_asistencia':
            $n = roles_asistencia_guardar($conn, $usuarioId, $d);
            return "Asistencia guardada ($n presente" . ($n === 1 ? '' : 's') . ').';
        case 'rol_nota':
            roles_nota_agregar($conn, $usuarioId, $d);
            return 'Seguimiento guardado.';
        case 'rol_consentimiento':
            $id = (int) ($d['asignacion_id'] ?? 0);
            $c = ($d['respuesta'] ?? '') === 'aceptar' ? 'aceptado' : 'rechazado';
            $s = $conn->prepare("UPDATE rol_mentoria SET consentimiento=?, consentimiento_at=NOW() WHERE id=? AND participante_id=? AND estado='vigente'");
            $s->bind_param('sii', $c, $id, $usuarioId);
            $s->execute();
            $ok = $s->affected_rows > 0;
            $s->close();
            if (!$ok) throw new RuntimeException('No encontramos ese acompañamiento.');
            roles_auditar($conn, $usuarioId, 'mentoria_consentimiento', 'rol_mentoria', $id, null, ['consentimiento' => $c]);
            return $c === 'aceptado' ? 'Gracias: tu mentor(a) podrá acompañarte.' : 'Entendido. Tu mentor(a) no verá tu avance; si quieres otro(a), solicita el cambio.';
        case 'rol_solicitud':
            $tipo = (string) ($d['tipo'] ?? 'otro');
            if (!in_array($tipo, ['mentor', 'facilitador', 'origen', 'mentor_comercial', 'otro'], true)) $tipo = 'otro';
            $msg = trim((string) ($d['mensaje'] ?? ''));
            if ($msg === '') throw new RuntimeException('Cuéntanos qué necesitas.');
            $s = $conn->prepare("SELECT COUNT(*) FROM rol_solicitudes WHERE usuario_id=? AND estado='abierta'");
            $s->bind_param('i', $usuarioId);
            $s->execute();
            if ((int) $s->get_result()->fetch_row()[0] >= 3) throw new RuntimeException('Ya tienes solicitudes abiertas; espera a que las atendamos.');
            $s->close();
            $ref = mb_substr(trim((string) ($d['referencia'] ?? '')), 0, 190) ?: null;
            $s = $conn->prepare('INSERT INTO rol_solicitudes (usuario_id,tipo,referencia,mensaje) VALUES (?,?,?,?)');
            $s->bind_param('isss', $usuarioId, $tipo, $ref, $msg);
            $s->execute();
            $s->close();
            return 'Recibimos tu solicitud. Te responderemos aquí mismo.';
        case 'rol_propuesta':
            return roles_propuesta_guardar($conn, $usuarioId, $d);
        case 'rol_origen':
            // Confirmar (o no) quién le presentó Arjuna: no crea cuenta de promotor.
            return red11_accion_usuario($conn, $usuarioId, 'red11_origen_confirmar', $d);
    }
    throw new RuntimeException('Acción no válida.');
}

function roles_admin_accion(mysqli $conn, string $accion, array $d, int $adminId): string
{
    roles_asegurar_esquema($conn);
    $persona = static function (string $campo) use ($conn, $d): int {
        $id = (int) ($d[$campo . '_id'] ?? 0);
        if ($id) return $id;
        $t = trim((string) ($d[$campo] ?? ''));
        if ($t === '') return 0;
        $u = function_exists('red_resolver_usuario') ? red_resolver_usuario($conn, $t) : null;
        if (!$u) throw new RuntimeException('No encontramos a «' . $t . '». Usa su correo, usuario o código.');
        return (int) $u;
    };
    switch ($accion) {
        case 'rol_asignar':
            $u = $persona('usuario');
            if (!$u) throw new RuntimeException('Elige a la persona.');
            roles_asignar($conn, $u, (string) ($d['rol'] ?? ''), (string) ($d['estado'] ?? 'activo'), (string) ($d['motivo'] ?? ''), $adminId, !empty($d['acreditado']));
            return 'Rol guardado.';
        case 'rol_facilitacion':
            $d['facilitador_id'] = $persona('facilitador');
            [$d['tipo'], $d['ref_id']] = array_pad(explode(':', (string) ($d['programa'] ?? '')), 2, 0);
            roles_facilitacion_asignar($conn, $d, $adminId);
            return 'Facilitación asignada.';
        case 'rol_mentoria':
            $d['mentor_id'] = $persona('mentor');
            $d['participante_id'] = $persona('participante');
            $d['suplente_id'] = $persona('suplente');
            [$d['programa_tipo'], $d['programa_id']] = array_pad(explode(':', (string) ($d['programa'] ?? '')), 2, 0);
            roles_mentoria_asignar($conn, $d, $adminId);
            return 'Mentoría asignada. La persona confirmará en «Mi acompañamiento».';
        case 'rol_mentoria_comercial':
            $d['mentor_id'] = $persona('mentor');
            $d['promotor_usuario_id'] = $persona('promotor') ?: (int) ($d['promotor_usuario_id'] ?? 0);
            roles_mentoria_comercial_asignar($conn, $d, $adminId);
            return 'Mentoría comercial asignada (no cambia la red ni comisiones).';
        case 'rol_finalizar':
            roles_finalizar($conn, (string) ($d['tabla'] ?? ''), (int) ($d['id'] ?? 0), (string) ($d['motivo'] ?? ''), $adminId);
            return 'Asignación finalizada (queda en el historial).';
        case 'rol_permiso':
            $u = $persona('usuario');
            $tipo = ($d['tipo'] ?? '') === 'evento' ? 'evento' : 'curso';
            $cid = (int) ($d['contenido_id'] ?? 0);
            $motivo = trim((string) ($d['motivo'] ?? ''));
            if (!$u || $motivo === '') throw new RuntimeException('Elige a la persona y escribe el motivo.');
            if (!roles_tiene($conn, $u, 'creador')) throw new RuntimeException('Primero dale el rol de creador(a) de contenidos.');
            $activo = ($d['activo'] ?? '1') === '0' ? 0 : 1;
            $m = mb_substr($motivo, 0, 255);
            $s = $conn->prepare('INSERT INTO contenido_permisos (usuario_id,tipo,contenido_id,activo,motivo,otorgado_por) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE activo=VALUES(activo), motivo=VALUES(motivo), otorgado_por=VALUES(otorgado_por)');
            $s->bind_param('isiisi', $u, $tipo, $cid, $activo, $m, $adminId);
            $s->execute();
            $s->close();
            roles_auditar($conn, $adminId, $activo ? 'permiso_otorgar' : 'permiso_quitar', 'contenido_permisos', $u, $motivo, ['tipo' => $tipo, 'contenido_id' => $cid]);
            return $activo ? 'Permiso otorgado.' : 'Permiso retirado.';
        case 'rol_propuesta_revisar':
            return roles_propuesta_revisar($conn, (int) ($d['propuesta_id'] ?? 0), (string) ($d['decision'] ?? ''), trim((string) ($d['notas'] ?? '')), $adminId);
        case 'rol_solicitud_atender':
            $id = (int) ($d['solicitud_id'] ?? 0);
            $estado = ($d['estado'] ?? '') === 'rechazada' ? 'rechazada' : 'atendida';
            $resp = trim((string) ($d['respuesta'] ?? ''));
            if ($resp === '') throw new RuntimeException('Escribe la respuesta para la persona.');
            $s = $conn->prepare("UPDATE rol_solicitudes SET estado=?, respuesta=?, atendida_por=? WHERE id=? AND estado='abierta'");
            $s->bind_param('ssii', $estado, $resp, $adminId, $id);
            $s->execute();
            $s->close();
            $uid = (int) ($conn->query('SELECT usuario_id FROM rol_solicitudes WHERE id=' . $id)->fetch_row()[0] ?? 0);
            if ($uid && function_exists('notificacion_crear')) notificacion_crear($uid, 'aviso_admin', 'Respondimos tu solicitud', $resp, BASE_URL . '/panel/dashboard.php?action=acompanamiento');
            roles_auditar($conn, $adminId, 'solicitud_' . $estado, 'rol_solicitudes', $id, $resp);
            return 'Solicitud respondida.';
    }
    throw new RuntimeException('Acción no válida.');
}
