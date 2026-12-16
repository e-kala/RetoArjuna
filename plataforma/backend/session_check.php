<?php
// Sondeo ligero de sesión — usado por content/session_watch.js en todo el
// sitio para avisar cuando la sesión ya expiró mientras el usuario seguía en
// la página (antes solo se notaba hasta el siguiente clic/recarga, cuando
// require_login()/require_role() ya redirigían a medio camino de algo).
require_once __DIR__ . '/auth.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');
$conectado = is_logged_in();
echo json_encode(['logged_in' => $conectado]);

// Usuarios simultáneos (Admin → Métricas): el latido también cuenta quién
// sigue con la plataforma abierta; «v=1» = la pestaña está a la vista.
if ($conectado) {
    require_once __DIR__ . '/metricas_servidor.php';
    metricas_servidor_registrar(($_GET['v'] ?? '1') === '1');
}
