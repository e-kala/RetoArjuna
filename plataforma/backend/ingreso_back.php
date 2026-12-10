<?php
// Login nativo: verifica usuario/correo + contraseña contra usuarios_perfil.
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/ofertas.php';
header('Content-Type: application/json');
requerir_csrf_form();

$identification = trim($_POST['identification'] ?? '');
$password = (string) ($_POST['password'] ?? '');

if ($identification === '' || $password === '') {
    echo json_encode(['success' => false, 'message' => 'Ingresa tu usuario/correo y tu contraseña.']);
    exit;
}

$stmt = $conn->prepare(
    'SELECT id, password_hash, activo FROM usuarios_perfil WHERE username_cache = ? OR email_cache = ? LIMIT 1'
);
$stmt->bind_param('ss', $identification, $identification);
$stmt->execute();
$usuario = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Cuenta creada sin contraseña (la registró su promotor(a)): explicar cómo
// entrar en vez del genérico «incorrectos», que dejaba a la persona atorada.
if ($usuario && !$usuario['password_hash'] && (int) $usuario['activo'] === 1) {
    echo json_encode(['success' => false, 'message' => 'Tu cuenta todavía no tiene contraseña. Usa «¿Olvidaste tu contraseña?» con tu correo para crearla, o entra con Google si tu correo es de Gmail.']);
    exit;
}
if (!$usuario || !$usuario['password_hash'] || !password_verify($password, $usuario['password_hash'])) {
    echo json_encode(['success' => false, 'message' => 'Usuario o contraseña incorrectos.']);
    exit;
}
if ((int) $usuario['activo'] !== 1) {
    echo json_encode(['success' => false, 'message' => 'Tu cuenta está desactivada.']);
    exit;
}

login_user((int) $usuario['id']);
guardar_cupon_sesion((string) ($_POST['cupon'] ?? ''));

echo json_encode(['success' => true, 'redirect' => redirect_post_login('', (string) ($_POST['volver'] ?? ''))]);
