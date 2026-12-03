<?php
// «Ver como cuenta de prueba» (2026-12-03, por ahora solo pruebas): un admin
// entra a una cuenta marcada es_prueba sin cerrar su sesión ni teclear
// contraseñas, cambia entre cuentas de prueba desde la barra y vuelve a su
// admin con un clic.
//
// Cómo funciona: $_SESSION['ver_como'] guarda quién es el admin original
// (admin_id), desde cuándo, a qué página de admin volver y el id de la
// bitácora. Entrar/cambiar/volver usan login_user() (único punto de entrada a
// la sesión, backend/auth.php) sobre una sesión LIMPIA — solo sobreviven el
// token CSRF y 'ver_como' — para que nada del admin (contraseña temporal de
// usuarios.php, borradores, cupón pendiente…) pase a la cuenta de prueba ni
// al revés.
//
// Candados: solo cuentas es_prueba=1 y que no sean admin (validado en el
// servidor), solo lo inicia un admin, la cuenta de prueba NO gana permisos de
// admin, caduca a las VER_COMO_HORAS y todo queda en admin_ver_como_log.
// Endpoint: backend/ver_como_accion.php. Barra: content/_barra_ver_como.php.
// Selector: panel/admin/ver_como.php.

const VER_COMO_HORAS = 4;

function ver_como_asegurar_esquema(mysqli $conn): void
{
    static $hecho = false;
    if ($hecho) return;
    $hecho = true;
    $conn->query("CREATE TABLE IF NOT EXISTS admin_ver_como_log (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        admin_id INT UNSIGNED NOT NULL,
        usuario_id INT UNSIGNED NOT NULL,
        inicio DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        fin DATETIME NULL,
        motivo_fin ENUM('volvio','cambio','caduco','salio') NULL,
        ip VARCHAR(45) NULL,
        KEY idx_ver_como_admin (admin_id, inicio),
        KEY idx_ver_como_usuario (usuario_id, inicio)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function ver_como_activo(): bool
{
    return !empty($_SESSION['ver_como']['admin_id']) && is_logged_in();
}

/** Cuentas a las que se puede entrar: es_prueba=1 y nunca admin. */
function ver_como_cuentas(mysqli $conn): array
{
    return $conn->query(
        "SELECT u.id, u.username_cache, u.email_cache, u.stripe_modo_prueba,
                EXISTS(SELECT 1 FROM membresia_suscripciones s WHERE s.usuario_id = u.id
                       AND ((s.estado = 'activa' AND (s.periodo_actual_fin IS NULL OR s.periodo_actual_fin >= NOW()))
                            OR (s.estado = 'gracia' AND s.periodo_actual_fin >= DATE_SUB(NOW(), INTERVAL 2 DAY)))) AS con_membresia,
                (SELECT COUNT(*) FROM curso_inscripciones ci WHERE ci.usuario_id = u.id) AS cursos,
                (SELECT COUNT(*) FROM evento_inscripciones ei WHERE ei.usuario_id = u.id AND ei.estado <> 'cancelado') AS eventos,
                (SELECT COUNT(*) FROM pagos p WHERE p.usuario_id = u.id AND p.estado = 'confirmado') AS compras
         FROM usuarios_perfil u
         WHERE u.es_prueba = 1 AND u.rol <> 'admin'
         ORDER BY u.username_cache"
    )->fetch_all(MYSQLI_ASSOC);
}

function ver_como_cuenta_valida(mysqli $conn, int $usuarioId): ?array
{
    $s = $conn->prepare("SELECT id, username_cache FROM usuarios_perfil WHERE id = ? AND es_prueba = 1 AND rol <> 'admin'");
    $s->bind_param('i', $usuarioId);
    $s->execute();
    $fila = $s->get_result()->fetch_assoc();
    $s->close();
    return $fila ?: null;
}

/** Deja la sesión solo con el token CSRF y (opcional) el estado de ver_como. */
function ver_como_sesion_limpia(?array $verComo): void
{
    $csrf = $_SESSION['csrf_token'] ?? null;
    $_SESSION = [];
    if ($csrf) $_SESSION['csrf_token'] = $csrf;
    if ($verComo) $_SESSION['ver_como'] = $verComo;
}

function ver_como_cerrar_log(mysqli $conn, string $motivo): void
{
    $logId = (int) ($_SESSION['ver_como']['log_id'] ?? 0);
    if (!$logId) return;
    $s = $conn->prepare('UPDATE admin_ver_como_log SET fin = NOW(), motivo_fin = ? WHERE id = ? AND fin IS NULL');
    $s->bind_param('si', $motivo, $logId);
    $s->execute();
    $s->close();
}

/**
 * Entrar (o cambiar) a una cuenta de prueba. Lo puede pedir un admin con su
 * sesión normal, o quien ya está «viendo como» (para cambiar de cuenta).
 * Lanza RuntimeException con un mensaje claro si no procede.
 */
function ver_como_entrar(mysqli $conn, int $usuarioId, string $volverAdmin = ''): void
{
    ver_como_asegurar_esquema($conn);
    if (ver_como_activo()) {
        $adminId = (int) $_SESSION['ver_como']['admin_id'];
        $estado = $_SESSION['ver_como'];
    } elseif (is_logged_in() && ($_SESSION['rol'] ?? '') === 'admin') {
        $adminId = (int) $_SESSION['usuario_perfil_id'];
        $estado = ['admin_id' => $adminId, 'desde' => time(), 'volver_admin' => $volverAdmin];
    } else {
        throw new RuntimeException('Solo un administrador puede usar «Ver como».');
    }
    if (!ver_como_admin_sigue_siendo_admin($conn, $adminId)) {
        throw new RuntimeException('Tu cuenta ya no es administradora.');
    }
    $cuenta = ver_como_cuenta_valida($conn, $usuarioId);
    if (!$cuenta) {
        throw new RuntimeException('Solo se puede entrar a cuentas marcadas como de prueba (y que no sean admin).');
    }
    if (ver_como_activo()) ver_como_cerrar_log($conn, 'cambio');

    $ip = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    $s = $conn->prepare('INSERT INTO admin_ver_como_log (admin_id, usuario_id, ip) VALUES (?, ?, ?)');
    $s->bind_param('iis', $adminId, $usuarioId, $ip);
    $s->execute();
    $estado['log_id'] = (int) $s->insert_id;
    $s->close();

    ver_como_sesion_limpia($estado);
    login_user($usuarioId);
}

function ver_como_admin_sigue_siendo_admin(mysqli $conn, int $adminId): bool
{
    $s = $conn->prepare("SELECT 1 FROM usuarios_perfil WHERE id = ? AND rol = 'admin'");
    $s->bind_param('i', $adminId);
    $s->execute();
    $ok = (bool) $s->get_result()->fetch_row();
    $s->close();
    return $ok;
}

/** Vuelve al admin original. Devuelve la URL de admin a la que regresar. */
function ver_como_salir(mysqli $conn, string $motivo = 'volvio'): string
{
    ver_como_asegurar_esquema($conn);
    $estado = $_SESSION['ver_como'] ?? null;
    $adminId = (int) ($estado['admin_id'] ?? 0);
    ver_como_cerrar_log($conn, $motivo);
    $volver = (string) ($estado['volver_admin'] ?? '');
    if ($adminId && ver_como_admin_sigue_siendo_admin($conn, $adminId)) {
        ver_como_sesion_limpia(null);
        login_user($adminId);
        return $volver !== '' ? $volver : BASE_URL . '/panel/index.php';
    }
    logout_user(); // el admin original ya no es admin: no se le devuelve nada
    return BASE_URL . '/index.php?action=ingreso';
}

/** Si pasó el tiempo límite, regresa solo al admin y devuelve a dónde ir; null si sigue vigente. */
function ver_como_caducar_si_toca(mysqli $conn): ?string
{
    if (!ver_como_activo()) return null;
    if (time() - (int) ($_SESSION['ver_como']['desde'] ?? 0) < VER_COMO_HORAS * 3600) return null;
    return ver_como_salir($conn, 'caduco');
}

/** Ruta de admin «segura» para volver (misma regla anti open-redirect que volver_validado). */
function ver_como_volver_admin(string $url): string
{
    $url = trim($url);
    if ($url === '' || $url[0] !== '/' || str_starts_with($url, '//') || str_contains($url, '://')) return '';
    return str_contains((string) parse_url($url, PHP_URL_PATH), '/panel/') ? $url : '';
}
