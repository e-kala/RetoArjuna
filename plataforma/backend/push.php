<?php

/** Notificaciones nativas para la app Android mediante FCM HTTP v1. */

function push_asegurar_esquema(): void
{
    static $listo = false;
    global $conn;
    if ($listo) return;
    $conn->query(
        "CREATE TABLE IF NOT EXISTS push_dispositivos (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            usuario_id INT UNSIGNED NOT NULL,
            token VARCHAR(512) NOT NULL,
            plataforma ENUM('android') NOT NULL DEFAULT 'android',
            app_version VARCHAR(30) NOT NULL DEFAULT '',
            activo TINYINT(1) NOT NULL DEFAULT 1,
            ultimo_uso DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_push_token (token),
            KEY idx_push_usuario_activo (usuario_id, activo),
            CONSTRAINT fk_push_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $listo = true;
}

function push_esta_listo(): bool
{
    if (!defined('FCM_PROJECT_ID') || !defined('FCM_SERVICE_ACCOUNT_FILE')) return false;
    if (!config_esta_lista((string) FCM_PROJECT_ID) || !is_readable((string) FCM_SERVICE_ACCOUNT_FILE)) return false;
    $json = json_decode((string) @file_get_contents((string) FCM_SERVICE_ACCOUNT_FILE), true);
    return is_array($json)
        && ($json['type'] ?? '') === 'service_account'
        && ($json['project_id'] ?? '') === FCM_PROJECT_ID
        && !empty($json['client_email'])
        && !empty($json['private_key']);
}

function push_base64url(string $valor): string
{
    return rtrim(strtr(base64_encode($valor), '+/', '-_'), '=');
}

function push_access_token(): ?string
{
    static $cache = null;
    if (is_array($cache) && ($cache['expira'] ?? 0) > time() + 60) return $cache['token'];
    if (!push_esta_listo()) return null;

    $cuenta = json_decode((string) file_get_contents(FCM_SERVICE_ACCOUNT_FILE), true);
    $ahora = time();
    $cabecera = push_base64url(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
    $carga = push_base64url(json_encode([
        'iss' => $cuenta['client_email'],
        'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
        'aud' => 'https://oauth2.googleapis.com/token',
        'iat' => $ahora,
        'exp' => $ahora + 3600,
    ]));
    $entrada = $cabecera . '.' . $carga;
    $firma = '';
    if (!openssl_sign($entrada, $firma, $cuenta['private_key'], OPENSSL_ALGO_SHA256)) return null;
    $jwt = $entrada . '.' . push_base64url($firma);

    $curl = curl_init('https://oauth2.googleapis.com/token');
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 18,
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_POSTFIELDS => http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $jwt,
        ]),
    ]);
    $respuesta = curl_exec($curl);
    $codigo = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    $datos = json_decode((string) $respuesta, true);
    if ($codigo !== 200 || empty($datos['access_token'])) {
        ra_registrar_error('No fue posible obtener el access token de Firebase Cloud Messaging.');
        return null;
    }
    $cache = ['token' => $datos['access_token'], 'expira' => $ahora + (int) ($datos['expires_in'] ?? 3600)];
    return $cache['token'];
}

function push_url_absoluta(string $enlace): string
{
    if (preg_match('~^https://~i', $enlace)) return $enlace;
    $origen = preg_replace('~' . preg_quote(BASE_URL, '~') . '$~', '', SITE_URL);
    if (str_starts_with($enlace, '/')) return rtrim($origen, '/') . $enlace;
    return rtrim(SITE_URL, '/') . '/' . ltrim($enlace, '/');
}

function push_enviar_destino(string $campoDestino, string $destino, string $titulo, ?string $mensaje, string $enlace): array
{
    $accessToken = push_access_token();
    if (!$accessToken) return ['ok' => false, 'codigo' => 0, 'invalido' => false];
    $payload = [
        'message' => [
            $campoDestino => $destino,
            'data' => [
                'title' => mb_substr($titulo, 0, 200),
                'body' => mb_substr(trim((string) $mensaje) ?: $titulo, 0, 500),
                'url' => push_url_absoluta($enlace),
            ],
            'android' => ['priority' => 'high'],
        ],
    ];
    $url = 'https://fcm.googleapis.com/v1/projects/' . rawurlencode(FCM_PROJECT_ID) . '/messages:send';
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 18,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $accessToken,
            'Content-Type: application/json; charset=UTF-8',
        ],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ]);
    $respuesta = curl_exec($curl);
    $codigo = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    $datos = json_decode((string) $respuesta, true);
    $errorFcm = '';
    foreach (($datos['error']['details'] ?? []) as $detalle) {
        if (($detalle['@type'] ?? '') === 'type.googleapis.com/google.firebase.fcm.v1.FcmError') {
            $errorFcm = (string) ($detalle['errorCode'] ?? '');
        }
    }
    $ok = $codigo >= 200 && $codigo < 300;
    if (!$ok && $errorFcm !== 'UNREGISTERED') {
        ra_registrar_error('Firebase Cloud Messaging rechazó un envío (HTTP ' . $codigo . ', código ' . ($errorFcm ?: 'sin detalle') . ').');
    }
    return ['ok' => $ok, 'codigo' => $codigo, 'invalido' => $errorFcm === 'UNREGISTERED'];
}

function push_registrar_dispositivo(int $usuarioId, string $token, string $appVersion): bool
{
    global $conn;
    if ($usuarioId <= 0 || strlen($token) < 20 || strlen($token) > 512) return false;
    push_asegurar_esquema();
    $appVersion = mb_substr(trim($appVersion), 0, 30);
    $stmt = $conn->prepare(
        "INSERT INTO push_dispositivos (usuario_id, token, app_version, activo, ultimo_uso)
         VALUES (?, ?, ?, 1, NOW())
         ON DUPLICATE KEY UPDATE usuario_id=VALUES(usuario_id), app_version=VALUES(app_version), activo=1, ultimo_uso=NOW()"
    );
    $stmt->bind_param('iss', $usuarioId, $token, $appVersion);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

function push_enviar_usuario(int $usuarioId, string $titulo, ?string $mensaje, string $enlace): int
{
    global $conn;
    if (!push_esta_listo()) return 0;
    push_asegurar_esquema();
    $stmt = $conn->prepare('SELECT id, token FROM push_dispositivos WHERE usuario_id=? AND activo=1');
    $stmt->bind_param('i', $usuarioId);
    $stmt->execute();
    $dispositivos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    $enviadas = 0;
    foreach ($dispositivos as $dispositivo) {
        $resultado = push_enviar_destino('token', $dispositivo['token'], $titulo, $mensaje, $enlace);
        if ($resultado['ok']) {
            $enviadas++;
        } elseif ($resultado['invalido']) {
            $id = (int) $dispositivo['id'];
            $desactivar = $conn->prepare('UPDATE push_dispositivos SET activo=0 WHERE id=?');
            $desactivar->bind_param('i', $id);
            $desactivar->execute();
            $desactivar->close();
        }
    }
    return $enviadas;
}

function push_enviar_general(string $titulo, ?string $mensaje, string $enlace): bool
{
    if (!push_esta_listo()) return false;
    return push_enviar_destino('topic', 'general', $titulo, $mensaje, $enlace)['ok'];
}

function push_total_dispositivos(): int
{
    global $conn;
    push_asegurar_esquema();
    return (int) ($conn->query('SELECT COUNT(*) n FROM push_dispositivos WHERE activo=1')->fetch_assoc()['n'] ?? 0);
}
