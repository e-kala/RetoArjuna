<?php
// Registro nativo: valida datos, hashea la contraseña y crea el perfil directo.
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/ofertas.php';
require_once __DIR__ . '/mailer.php';
header('Content-Type: application/json');
requerir_csrf_form();

$username = trim($_POST['username'] ?? '');
$email = trim($_POST['email'] ?? '');
$password = (string) ($_POST['password'] ?? '');
$passwordConfirm = (string) ($_POST['password_confirm'] ?? '');
$telefono = trim($_POST['telefono'] ?? '');

if ($username === '' || $email === '' || $password === '') {
    echo json_encode(['success' => false, 'message' => 'Completa todos los campos.']);
    exit;
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false, 'message' => 'El correo no es válido.']);
    exit;
}
if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
    echo json_encode(['success' => false, 'message' => 'La contraseña debe tener al menos 8 caracteres, con letras y números.']);
    exit;
}
if ($password !== $passwordConfirm) {
    echo json_encode(['success' => false, 'message' => 'Las contraseñas no coinciden.']);
    exit;
}

// Correo ya registrado. Caso especial (2026-12-09, «Nimai»): cuentas creadas
// SIN contraseña — un(a) promotor(a) la registró desde «Registrar a una
// persona» (red3_registrar_persona) y el correo para crear la contraseña no
// llegó o se perdió. Antes solo decía «ya está registrado» y la persona
// quedaba atorada. No se le deja fijar la contraseña aquí (cualquiera que
// conozca el correo tomaría la cuenta): se le reenvía el enlace a SU correo.
$stmt = $conn->prepare('SELECT id, password_hash, activo FROM usuarios_perfil WHERE LOWER(email_cache) = LOWER(?) LIMIT 1');
$stmt->bind_param('s', $email);
$stmt->execute();
$porCorreo = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($porCorreo) {
    if (!$porCorreo['password_hash'] && (int) $porCorreo['activo'] === 1) {
        $uid = (int) $porCorreo['id'];
        // Máximo un enlace cada 10 minutos por cuenta (evita usar esto para llenar su bandeja).
        $stmt = $conn->prepare('SELECT COUNT(*) FROM password_resets WHERE usuario_id = ? AND created_at >= NOW() - INTERVAL 10 MINUTE');
        $stmt->bind_param('i', $uid);
        $stmt->execute();
        $recientes = (int) $stmt->get_result()->fetch_row()[0];
        $stmt->close();
        if ($recientes === 0) {
            try {
                $reg = null;
                $t = $conn->query("SHOW TABLES LIKE 'promotor_registros'");
                if ($t && $t->num_rows) {
                    $stmt = $conn->prepare('SELECT promotor_usuario_id, tipo FROM promotor_registros WHERE usuario_id = ? ORDER BY id DESC LIMIT 1');
                    $stmt->bind_param('i', $uid);
                    $stmt->execute();
                    $reg = $stmt->get_result()->fetch_assoc();
                    $stmt->close();
                }
                if ($reg) {
                    require_once __DIR__ . '/red_v3.php';
                    red3_registro_correo($conn, $uid, (int) $reg['promotor_usuario_id'], (string) $reg['tipo']);
                } else {
                    $token = bin2hex(random_bytes(32));
                    $tokenHash = hash('sha256', $token);
                    $expira = date('Y-m-d H:i:s', time() + 86400);
                    $stmt = $conn->prepare('INSERT INTO password_resets (usuario_id, token_hash, expira_en) VALUES (?, ?, ?)');
                    $stmt->bind_param('iss', $uid, $tokenHash, $expira);
                    $stmt->execute();
                    $stmt->close();
                    enviar_email_recuperar_contrasena($uid, $email, SITE_URL . '/index.php?action=restablecer_contrasena&bienvenida=1&token=' . $token);
                }
            } catch (Throwable $e) {
                error_log('registro_back cuenta sin contraseña: ' . $e->getMessage());
            }
        }
        echo json_encode(['success' => false, 'codigo' => 'sin_contrasena', 'message' =>
            'Ya tienes una Cuenta Arjuna con este correo (te la creó quien te invitó); solo falta tu contraseña. '
            . 'Te enviamos un enlace a ' . $email . ' para crearla: revisa también spam o promociones. '
            . 'Si tu correo es de Gmail, también puedes entrar con el botón de Google.']);
        exit;
    }
    echo json_encode(['success' => false, 'message' => 'Ese correo ya tiene una Cuenta Arjuna. Inicia sesión, o usa «¿Olvidaste tu contraseña?» si no la recuerdas.']);
    exit;
}

// Antes el mismo mensaje cubría correo y nombre de usuario: alguien con un
// correo nuevo pero un nombre ya usado creía que su correo estaba registrado.
$stmt = $conn->prepare('SELECT id FROM usuarios_perfil WHERE LOWER(username_cache) = LOWER(?) LIMIT 1');
$stmt->bind_param('s', $username);
$stmt->execute();
$existente = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($existente) {
    echo json_encode(['success' => false, 'message' => 'Ese nombre de usuario ya lo usa otra persona. Elige otro (por ejemplo, agrega tu apellido).']);
    exit;
}

$hash = password_hash($password, PASSWORD_DEFAULT);
$stmt = $conn->prepare(
    "INSERT INTO usuarios_perfil (username_cache, email_cache, password_hash, telefono, rol, activo)
     VALUES (?, ?, ?, ?, 'estudiante', 1)"
);
$stmt->bind_param('ssss', $username, $email, $hash, $telefono);
$stmt->execute();
$nuevoId = $stmt->insert_id;
$stmt->close();
metricas_guardar_origen_registro($conn, (int) $nuevoId, (string) ($_POST['volver'] ?? ''));

login_user($nuevoId);
guardar_cupon_sesion((string) ($_POST['cupon'] ?? ''));
enviar_email_verificacion($nuevoId, $email);

echo json_encode(['success' => true, 'redirect' => redirect_post_login('perfil', (string) ($_POST['volver'] ?? ''))]);
