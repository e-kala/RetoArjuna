<?php
// Chequeo de salud para monitores externos (UptimeRobot, etc.): responde 200
// «OK» si PHP y la base de datos contestan, 503 si no. Sin sesión, sin caché y
// sin cargar el resto de la plataforma: así mide al servidor, no a la app.
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
mysqli_report(MYSQLI_REPORT_OFF);
if (is_file(__DIR__ . '/backend/config.local.php')) require_once __DIR__ . '/backend/config.local.php';
$t = microtime(true);
$ok = false;
foreach (['DB_HOST' => 'localhost', 'DB_PASS' => '', 'DB_USER' => 'retoarju_platform', 'DB_NAME' => 'retoarju_platform'] as $k => $v) {
    if (!defined($k)) define($k, $v);
}
{
    $c = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    if (!$c->connect_errno) {
        $r = $c->query('SELECT 1');
        $ok = $r !== false;
        $c->close();
    }
}
http_response_code($ok ? 200 : 503);
echo $ok ? 'OK' : 'ERROR';
echo ' ' . round((microtime(true) - $t) * 1000) . 'ms';
