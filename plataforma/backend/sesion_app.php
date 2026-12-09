<?php
// Sesión permanente en la app Android (2026-12-09).
//
// La cookie de sesión de PHP es «de sesión» (lifetime 0): Android la borra
// cuando cierra la app, y el servidor también descarta la sesión tras un
// rato sin uso. La app (MainActivity.kt) registra su token de notificaciones
// en cada página llamando a push_token_registrar.php, que exige sesión; sin
// sesión, un token nuevo de Firebase nunca llegaba al servidor y las
// notificaciones podían dejar de llegar.
//
// Solución sin cambiar la app: en el WebView de la app (User-Agent con
// «AcademiaArjunaApp/», que pone la propia app; no basta «; wv)» porque
// también lo llevan los navegadores internos de Instagram/Facebook) se emite
// una cookie persistente «selector:validador» de 1 año. En la base solo se
// guarda el hash del validador. Si llega una petición sin sesión pero con esa
// cookie válida, se reabre la sesión con login_user().
//
// - No se emite durante «Ver como» (suplantación de admin).
// - logout_user() la revoca y borra la cookie.
// - Cambiar o restablecer la contraseña revoca todas las del usuario.
// - Se renueva (1 año más) como máximo una vez al día.

const SESION_APP_COOKIE = 'ra_app_sesion';
const SESION_APP_DIAS = 365;

function sesion_app_es_app(): bool
{
    return stripos((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 'AcademiaArjunaApp/') !== false;
}

function sesion_app_asegurar_esquema(mysqli $conn): void
{
    static $hecho = false;
    if ($hecho) return;
    $hecho = true;
    $conn->query(
        "CREATE TABLE IF NOT EXISTS sesiones_app (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            usuario_id INT UNSIGNED NOT NULL,
            selector CHAR(24) NOT NULL,
            validador_hash CHAR(64) NOT NULL,
            app_version VARCHAR(40) NULL,
            creado_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            ultimo_uso_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            expira_at DATETIME NOT NULL,
            revocado_at DATETIME NULL,
            UNIQUE KEY uq_sesion_app_selector (selector),
            KEY idx_sesion_app_usuario (usuario_id),
            CONSTRAINT fk_sesion_app_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

function sesion_app_poner_cookie(string $valor, int $expira): void
{
    if (headers_sent()) return;
    setcookie(SESION_APP_COOKIE, $valor, [
        'expires' => $expira,
        'path' => '/',
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']),
        'samesite' => 'Lax',
    ]);
    if ($valor === '') unset($_COOKIE[SESION_APP_COOKIE]);
    else $_COOKIE[SESION_APP_COOKIE] = $valor;
}

/** [selector, validador] de la cookie, o null si no viene o está mal formada. */
function sesion_app_leer_cookie(): ?array
{
    $v = (string) ($_COOKIE[SESION_APP_COOKIE] ?? '');
    if (!preg_match('/^([a-f0-9]{24}):([a-f0-9]{64})$/', $v, $m)) return null;
    return [$m[1], $m[2]];
}

/** Fila vigente que corresponde a la cookie (validador comprobado), o null. */
function sesion_app_fila_valida(mysqli $conn): ?array
{
    $c = sesion_app_leer_cookie();
    if (!$c) return null;
    sesion_app_asegurar_esquema($conn);
    $s = $conn->prepare('SELECT id, usuario_id, validador_hash, ultimo_uso_at FROM sesiones_app WHERE selector=? AND revocado_at IS NULL AND expira_at > NOW()');
    $s->bind_param('s', $c[0]);
    $s->execute();
    $fila = $s->get_result()->fetch_assoc();
    $s->close();
    if (!$fila || !hash_equals($fila['validador_hash'], hash('sha256', $c[1]))) return null;
    return $fila;
}

function sesion_app_emitir(mysqli $conn, int $usuarioId): void
{
    sesion_app_asegurar_esquema($conn);
    $selector = bin2hex(random_bytes(12));
    $validador = bin2hex(random_bytes(32));
    $hash = hash('sha256', $validador);
    $dias = SESION_APP_DIAS;
    $version = null;
    if (preg_match('~AcademiaArjunaApp/([^\s;)]{1,40})~', (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), $m)) $version = $m[1];
    $s = $conn->prepare("INSERT INTO sesiones_app (usuario_id, selector, validador_hash, app_version, expira_at) VALUES (?, ?, ?, ?, NOW() + INTERVAL $dias DAY)");
    $s->bind_param('isss', $usuarioId, $selector, $hash, $version);
    $s->execute();
    $s->close();
    sesion_app_poner_cookie($selector . ':' . $validador, time() + $dias * 86400);
}

function sesion_app_revocar_actual(mysqli $conn): void
{
    $c = sesion_app_leer_cookie();
    if ($c) {
        sesion_app_asegurar_esquema($conn);
        $s = $conn->prepare('UPDATE sesiones_app SET revocado_at=NOW() WHERE selector=? AND revocado_at IS NULL');
        $s->bind_param('s', $c[0]);
        $s->execute();
        $s->close();
    }
    if (isset($_COOKIE[SESION_APP_COOKIE])) sesion_app_poner_cookie('', time() - 42000);
}

/** Cierra todas las sesiones permanentes del usuario (p. ej. al cambiar la contraseña). */
function sesion_app_revocar_usuario(mysqli $conn, int $usuarioId): void
{
    sesion_app_asegurar_esquema($conn);
    $s = $conn->prepare('UPDATE sesiones_app SET revocado_at=NOW() WHERE usuario_id=? AND revocado_at IS NULL');
    $s->bind_param('i', $usuarioId);
    $s->execute();
    $s->close();
    unset($_SESSION['sesion_app_uid']);
}

/**
 * Se llama en cada petición desde auth.php. Solo actúa dentro de la app.
 * - Sin sesión + cookie válida → reabre la sesión.
 * - Con sesión y sin cookie válida de ese mismo usuario → emite una.
 * Para no consultar la base en cada petición, el usuario ya verificado se
 * guarda en $_SESSION['sesion_app_uid'].
 */
function sesion_app_sincronizar(mysqli $conn): void
{
    if (!sesion_app_es_app()) return;
    try {
        if (!is_logged_in()) {
            $fila = sesion_app_fila_valida($conn);
            if (!$fila) {
                if (isset($_COOKIE[SESION_APP_COOKIE])) sesion_app_poner_cookie('', time() - 42000);
                return;
            }
            login_user((int) $fila['usuario_id']);
            if (!is_logged_in()) return;
            $_SESSION['sesion_app_uid'] = (int) $fila['usuario_id'];
            if (strtotime((string) $fila['ultimo_uso_at']) < time() - 86400) {
                $id = (int) $fila['id'];
                $dias = SESION_APP_DIAS;
                $conn->query("UPDATE sesiones_app SET ultimo_uso_at=NOW(), expira_at=NOW() + INTERVAL $dias DAY WHERE id=$id");
                sesion_app_poner_cookie((string) $_COOKIE[SESION_APP_COOKIE], time() + $dias * 86400);
            }
            return;
        }
        if (!empty($_SESSION['ver_como'])) return;
        $uid = (int) $_SESSION['usuario_perfil_id'];
        if ((int) ($_SESSION['sesion_app_uid'] ?? 0) === $uid && sesion_app_leer_cookie()) return;
        $fila = sesion_app_fila_valida($conn);
        if ($fila && (int) $fila['usuario_id'] === $uid) {
            $_SESSION['sesion_app_uid'] = $uid;
            return;
        }
        // Cookie de otra cuenta en este celular (o ninguna): se reemplaza.
        if ($fila) sesion_app_revocar_actual($conn);
        sesion_app_emitir($conn, $uid);
        $_SESSION['sesion_app_uid'] = $uid;
    } catch (Throwable $e) {
        // Nunca romper la página por esto: a lo sumo, la sesión no se vuelve permanente.
        if (function_exists('ra_registrar_error_suave')) ra_registrar_error_suave('sesion_app: ' . $e->getMessage());
    }
}
