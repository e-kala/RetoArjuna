<?php
// Recibe el id_token que entrega el botón "Continuar con Google" (Google Identity
// Services, cargado en ingreso.php/registro.php) y crea o vincula el usuario por
// email. Sin SDK: el id_token se valida contra el endpoint público de Google.

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/ofertas.php';
require_once __DIR__ . '/mailer.php';

header('Content-Type: application/json');
requerir_csrf_json();

$id_token = $_POST['id_token'] ?? '';

if ($id_token === '') {
    echo json_encode(['success' => false, 'message' => 'Falta el token de Google.']);
    exit;
}

if (!config_esta_lista(GOOGLE_CLIENT_ID)) {
    echo json_encode(['success' => false, 'message' => 'Google Sign-In no está configurado todavía.']);
    exit;
}

// 2026-12-09: un usuario de producción recibió «No se pudo verificar el token
// de Google» (tokeninfo respondió ≠200) y no quedaba rastro de por qué. Ahora:
// 1) se verifica el JWT aquí mismo con las llaves públicas de Google (método
//    recomendado por Google; sin depender de tokeninfo), y
// 2) si eso no es posible, se usa tokeninfo como antes, registrando en
//    logs/errores.log lo que respondió Google cuando falla.
require_once __DIR__ . '/error_logger.php';
$payload = google_verificar_id_token_local($id_token, GOOGLE_CLIENT_ID);

if ($payload === null) {
    // cURL en vez de file_get_contents(): muchos hostings compartidos traen
    // allow_url_fopen deshabilitado por seguridad, pero cURL casi siempre está disponible.
    $ch = curl_init('https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($id_token));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
    ]);
    $respuesta = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($respuesta === false || $status !== 200) {
        // Registro informativo (no ra_registrar_error(): esa responde HTTP 500).
        @file_put_contents(
            defined('RA_ERROR_LOG_FILE') ? RA_ERROR_LOG_FILE : __DIR__ . '/../../logs/errores.log',
            '[' . date('Y-m-d H:i:s') . '] Google login: tokeninfo HTTP ' . $status . ($curlError ? ' curl=' . $curlError : '')
                . ' | respuesta=' . preg_replace('/\s+/', ' ', mb_substr((string) $respuesta, 0, 200)) . ' | token_len=' . strlen($id_token)
                . ' | local=' . ($GLOBALS['google_jwt_motivo'] ?? '?') . ' | agente=' . mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 160) . "\n",
            FILE_APPEND | LOCK_EX
        );
        echo json_encode(['success' => false, 'message' => 'No se pudo verificar el token de Google. Intenta de nuevo; si sigue fallando, entra con tu correo y contraseña o usa «¿Olvidaste tu contraseña?».']);
        exit;
    }

    $payload = json_decode($respuesta, true);
}

if (!$payload || ($payload['aud'] ?? '') !== GOOGLE_CLIENT_ID) {
    echo json_encode(['success' => false, 'message' => 'Token de Google inválido.']);
    exit;
}

$google_id = $payload['sub'];
$email = $payload['email'] ?? '';
$nombre = $payload['name'] ?? explode('@', $email)[0];

if ($email === '' || empty($payload['email_verified'])) {
    echo json_encode(['success' => false, 'message' => 'Tu cuenta de Google no tiene un correo verificado.']);
    exit;
}

/**
 * Verifica el id_token (JWT RS256) con las llaves públicas de Google (JWKS,
 * guardadas 6 h en el directorio temporal). Devuelve el payload si la firma,
 * el emisor, la audiencia y la vigencia son válidos; null si no se pudo
 * verificar aquí (el motivo queda en $GLOBALS['google_jwt_motivo'] para el log).
 */
function google_verificar_id_token_local(string $jwt, string $clientId): ?array
{
    $motivo = static function (string $m) { $GLOBALS['google_jwt_motivo'] = $m; return null; };
    if (!function_exists('openssl_verify')) return $motivo('sin_openssl');
    $partes = explode('.', $jwt);
    if (count($partes) !== 3) return $motivo('formato');
    $b64 = static fn(string $s) => base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
    $header = json_decode((string) $b64($partes[0]), true);
    $payload = json_decode((string) $b64($partes[1]), true);
    $firma = $b64($partes[2]);
    if (!is_array($header) || !is_array($payload) || $firma === false) return $motivo('decodificar');
    if (($header['alg'] ?? '') !== 'RS256' || empty($header['kid'])) return $motivo('alg');

    $jwk = google_jwk($header['kid']);
    if (!$jwk) return $motivo('kid_desconocido');
    $pem = google_jwk_a_pem($jwk['n'], $jwk['e']);
    if (!$pem || openssl_verify($partes[0] . '.' . $partes[1], $firma, $pem, OPENSSL_ALGO_SHA256) !== 1) return $motivo('firma');

    $ahora = time();
    if (!in_array($payload['iss'] ?? '', ['accounts.google.com', 'https://accounts.google.com'], true)) return $motivo('iss');
    if (($payload['aud'] ?? '') !== $clientId) return $motivo('aud');
    if ((int) ($payload['exp'] ?? 0) < $ahora - 300) return $motivo('vencido');
    if ((int) ($payload['iat'] ?? 0) > $ahora + 300) return $motivo('iat_futuro');
    return $payload;
}

/** Llave pública de Google por kid (JWKS en caché 6 h; se refresca si aparece un kid nuevo). */
function google_jwk(string $kid): ?array
{
    $cache = sys_get_temp_dir() . '/ra_google_jwks.json';
    $buscar = static function (?string $json) use ($kid): ?array {
        $d = $json ? json_decode($json, true) : null;
        foreach ($d['keys'] ?? [] as $k) {
            if (($k['kid'] ?? '') === $kid && !empty($k['n']) && !empty($k['e'])) return $k;
        }
        return null;
    };
    if (is_file($cache) && filemtime($cache) > time() - 6 * 3600) {
        $k = $buscar((string) @file_get_contents($cache));
        if ($k) return $k;
    }
    $ch = curl_init('https://www.googleapis.com/oauth2/v3/certs');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8]);
    $json = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($json === false || $status !== 200) return null;
    @file_put_contents($cache, $json, LOCK_EX);
    return $buscar($json);
}

/** Convierte módulo/exponente RSA (base64url) a una llave pública PEM. */
function google_jwk_a_pem(string $n, string $e): ?string
{
    $b64 = static fn(string $s) => base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
    $mod = $b64($n);
    $exp = $b64($e);
    if ($mod === false || $exp === false) return null;
    $len = static function (int $l): string {
        if ($l < 0x80) return chr($l);
        $b = ltrim(pack('N', $l), "\0");
        return chr(0x80 | strlen($b)) . $b;
    };
    $int = static function (string $x) use ($len): string {
        if (ord($x[0]) > 0x7f) $x = "\0" . $x;
        return "\x02" . $len(strlen($x)) . $x;
    };
    $rsa = $int($mod) . $int($exp);
    $rsa = "\x30" . $len(strlen($rsa)) . $rsa;
    $algo = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00";
    $bits = "\x03" . $len(strlen($rsa) + 1) . "\x00" . $rsa;
    $spki = "\x30" . $len(strlen($algo . $bits)) . $algo . $bits;
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

// 1) ¿Ya existe un usuario vinculado a este google_id?
$stmt = $conn->prepare('SELECT id FROM usuarios_perfil WHERE google_id = ? LIMIT 1');
$stmt->bind_param('s', $google_id);
$stmt->execute();
$usuario = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($usuario) {
    login_user((int) $usuario['id']);
    guardar_cupon_sesion((string) ($_POST['cupon'] ?? ''));
    echo json_encode(['success' => true, 'redirect' => redirect_post_login('', (string) ($_POST['volver'] ?? ''))]);
    exit;
}

// 2) ¿Existe una cuenta con ese correo (registrada antes con usuario/contraseña)? La vinculamos.
$stmt = $conn->prepare('SELECT id FROM usuarios_perfil WHERE email_cache = ? LIMIT 1');
$stmt->bind_param('s', $email);
$stmt->execute();
$usuario = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($usuario) {
    $stmt = $conn->prepare('UPDATE usuarios_perfil SET google_id = ?, email_verificado_at = COALESCE(email_verificado_at, NOW()) WHERE id = ?');
    $stmt->bind_param('si', $google_id, $usuario['id']);
    $stmt->execute();
    $stmt->close();
    login_user((int) $usuario['id']);
    guardar_cupon_sesion((string) ($_POST['cupon'] ?? ''));
    echo json_encode(['success' => true, 'redirect' => redirect_post_login('', (string) ($_POST['volver'] ?? ''))]);
    exit;
}

// 3) Usuario nuevo: username derivado del correo, garantizado único.
$usernameBase = preg_replace('/[^a-zA-Z0-9_]/', '', explode('@', $email)[0]) ?: 'usuario';
$username = $usernameBase;
$sufijo = 1;
while (true) {
    $stmt = $conn->prepare('SELECT id FROM usuarios_perfil WHERE username_cache = ? LIMIT 1');
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $existe = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$existe) {
        break;
    }
    $sufijo++;
    $username = $usernameBase . $sufijo;
}

$stmt = $conn->prepare(
    "INSERT INTO usuarios_perfil (username_cache, email_cache, google_id, rol, activo, email_verificado_at)
     VALUES (?, ?, ?, 'estudiante', 1, NOW())"
);
$stmt->bind_param('sss', $username, $email, $google_id);
$stmt->execute();
$nuevoId = $stmt->insert_id;
$stmt->close();
metricas_guardar_origen_registro($conn, (int) $nuevoId, (string) ($_POST['volver'] ?? ''));

login_user($nuevoId);
guardar_cupon_sesion((string) ($_POST['cupon'] ?? ''));
enviar_email_bienvenida($nuevoId, $email);
echo json_encode(['success' => true, 'redirect' => redirect_post_login('perfil', (string) ($_POST['volver'] ?? ''))]);
