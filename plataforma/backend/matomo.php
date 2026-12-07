<?php
// Snippet de tracking de Matomo (analítica self-hosted, sin cookies por
// defecto, no invasiva). Cada entorno (local/pruebas.arjuna.mx/producción)
// tiene su propia instalación de Matomo con su propia URL/Site ID — ver
// MATOMO_URL/MATOMO_SITE_ID en config.local.php (plantilla en
// config.example.php). Si no están definidas, no imprime nada — el sitio
// funciona igual sin analítica instalada, mismo criterio que
// EMAIL_SMTP_HOST/WHATSAPP_TOKEN en el resto del proyecto.

/**
 * Imprime el <script> de tracking de Matomo, o nada si el entorno no lo
 * tiene configurado. Se llama justo antes de </body> — mismo lugar en los
 * 3 puntos de cierre del sitio (content/footer.php, foro/inc/footer.php,
 * panel/index.php y panel/dashboard.php).
 */
function matomo_snippet(): void
{
    if (!defined('MATOMO_URL') || MATOMO_URL === '' || !defined('MATOMO_SITE_ID') || MATOMO_SITE_ID === '') {
        return;
    }
    // Visitas que NO deben contar en la analítica: administradores y cuentas de prueba
    // (incluido «Ver como cuenta de prueba»). A ese navegador se le deja además la cookie
    // arjuna_sin_analitica (1 año) para que tampoco cuente cuando navega sin sesión.
    if (matomo_excluir_visita()) {
        echo "<script>document.cookie = 'arjuna_sin_analitica=1; path=/; max-age=31536000; SameSite=Lax';</script>\n";
        return;
    }
    $url = htmlspecialchars(MATOMO_URL, ENT_QUOTES);
    $siteId = htmlspecialchars(MATOMO_SITE_ID, ENT_QUOTES);
    ?>
    <!-- Matomo -->
    <script>
      if (document.cookie.indexOf('arjuna_sin_analitica=1') === -1) {
      var _paq = window._paq = window._paq || [];
      _paq.push(['trackPageView']);
      _paq.push(['enableLinkTracking']);
      (function () {
        var u = <?= json_encode($url) ?>;
        _paq.push(['setTrackerUrl', u + 'matomo.php']);
        _paq.push(['setSiteId', <?= json_encode($siteId) ?>]);
        var d = document, g = d.createElement('script'), s = d.getElementsByTagName('script')[0];
        g.async = true; g.src = u + 'matomo.js'; s.parentNode.insertBefore(g, s);
      })();
      }
    </script>
    <!-- End Matomo Code -->
    <?php
}

/** ¿La sesión actual es de un admin o de una cuenta de prueba? Sus visitas no van a Matomo. */
function matomo_excluir_visita(): bool
{
    global $conn;
    $id = (int) ($_SESSION['usuario_perfil_id'] ?? 0);
    if ($id <= 0 || !($conn instanceof mysqli)) return false;
    try {
        $s = $conn->prepare('SELECT rol, es_prueba FROM usuarios_perfil WHERE id = ?');
        $s->bind_param('i', $id);
        $s->execute();
        $u = $s->get_result()->fetch_assoc();
        $s->close();
    } catch (Throwable $e) {
        return false;
    }
    return $u && ($u['rol'] === 'admin' || (int) $u['es_prueba'] === 1);
}

// ---------------------------------------------------------------------
// Lectura del API de Matomo desde el servidor (panel/admin/estadisticas.php).
// El token (MATOMO_TOKEN, solo lectura) se manda por POST y nunca llega al
// navegador. Todas las consultas de una pantalla van en UNA petición
// (API.getBulkRequest) y se cachean unos minutos en el tmp del sistema.
// ---------------------------------------------------------------------

function matomo_api_configurado(): bool
{
    return defined('MATOMO_URL') && MATOMO_URL !== '' && defined('MATOMO_SITE_ID') && MATOMO_SITE_ID !== ''
        && defined('MATOMO_TOKEN') && MATOMO_TOKEN !== '';
}

/** URL base absoluta de Matomo para llamadas servidor→servidor. */
function matomo_api_base(): string
{
    $url = defined('MATOMO_API_URL') && MATOMO_API_URL !== '' ? MATOMO_API_URL : MATOMO_URL;
    if (str_starts_with($url, '//')) {
        // Siempre https fuera de local: detrás del nginx del hosting $_SERVER['HTTPS']
        // puede venir vacío, y por http Matomo responde 301 → la redirección
        // convierte el POST en GET y se pierde el token (termina en 403).
        $host = (string) parse_url('http:' . $url, PHP_URL_HOST);
        $local = in_array($host, ['localhost', '127.0.0.1'], true) || str_ends_with($host, '.local');
        $url = ($local ? 'http:' : 'https:') . $url;
    }
    return rtrim($url, '/') . '/';
}

/**
 * Ejecuta varias consultas del API en una sola petición.
 * $consultas: ['clave' => ['method' => 'VisitsSummary.get', 'period' => 'day', ...], ...]
 * Devuelve ['datos' => ['clave' => respuesta|null], 'error' => string|null, 'generado' => timestamp].
 */
function matomo_api_lote(array $consultas, int $ttl = 300, bool $fresco = false): array
{
    if (!matomo_api_configurado()) return ['datos' => [], 'error' => 'no_configurado', 'generado' => time()];
    $sitio = (string) MATOMO_SITE_ID;
    $urls = [];
    foreach ($consultas as $q) {
        $urls[] = http_build_query(array_merge(['idSite' => $sitio, 'format' => 'JSON', 'language' => 'es'], $q));
    }
    $cache = rtrim(sys_get_temp_dir(), '/') . '/ra_matomo_' . hash('sha256', MATOMO_TOKEN . '|' . implode("\n", $urls)) . '.json';
    if (!$fresco && is_file($cache) && filemtime($cache) > time() - $ttl) {
        $guardado = json_decode((string) file_get_contents($cache), true);
        if (is_array($guardado)) return $guardado;
    }

    $cuerpo = ['module' => 'API', 'method' => 'API.getBulkRequest', 'format' => 'JSON', 'token_auth' => MATOMO_TOKEN];
    foreach ($urls as $i => $u) $cuerpo["urls[$i]"] = $u;
    $ch = curl_init(matomo_api_base() . 'index.php');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($cuerpo),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 45,
        CURLOPT_FOLLOWLOCATION => true,
    ]);
    $respuesta = curl_exec($ch);
    $codigo = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $errorCurl = curl_error($ch);
    curl_close($ch);

    if ($respuesta === false || $codigo >= 400) {
        return ['datos' => [], 'error' => 'No se pudo conectar con Matomo' . ($errorCurl ? " ($errorCurl)" : " (HTTP $codigo)") . '.', 'generado' => time()];
    }
    $json = json_decode((string) $respuesta, true);
    if (!is_array($json)) return ['datos' => [], 'error' => 'Matomo respondió algo que no es JSON.', 'generado' => time()];
    if (($json['result'] ?? '') === 'error') return ['datos' => [], 'error' => 'Matomo: ' . (string) ($json['message'] ?? 'error'), 'generado' => time()];

    $datos = [];
    $errores = [];
    foreach (array_keys($consultas) as $i => $clave) {
        $r = $json[$i] ?? null;
        if (is_array($r) && ($r['result'] ?? '') === 'error') {
            $errores[] = (string) ($r['message'] ?? 'error');
            $r = null;
        }
        $datos[$clave] = $r;
    }
    $resultado = ['datos' => $datos, 'error' => $errores ? 'Matomo: ' . $errores[0] : null, 'generado' => time()];
    if (!$errores) @file_put_contents($cache, json_encode($resultado), LOCK_EX);
    return $resultado;
}
