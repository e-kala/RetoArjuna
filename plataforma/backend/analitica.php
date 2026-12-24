<?php
// Tráfico propio de la plataforma. Sustituye el snippet y el tablero que
// antes leían Matomo. Medir nunca debe romper una página.

require_once __DIR__ . '/conexion.php';

function analitica_sitio(): int
{
    if (defined('ANALITICA_SITIO') && ANALITICA_SITIO !== '') return (int) ANALITICA_SITIO;
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    if (str_contains($host, 'pruebas')) return 2;
    if ($host === '' || str_starts_with($host, 'localhost') || str_starts_with($host, '127.0.0.1')) return 0;
    return 1;
}

function analitica_es_bot(string $ua): bool
{
    return (bool) preg_match('/bot|crawl|spider|slurp|meta-externalagent|facebookexternalhit|preview/i', $ua);
}

function analitica_dispositivo(string $ua): string
{
    $ua = strtolower($ua);
    if (preg_match('/ipad|tablet|kindle|playbook/', $ua)) return 'tableta';
    if (preg_match('/mobile|iphone|android|phone/', $ua)) return 'celular';
    if (trim($ua) === '') return 'desconocido';
    return 'escritorio';
}

/** Canal y nombre de origen a partir del referer y de la ruta (utm_*). */
function analitica_canal(string $referer, string $ruta): array
{
    $query = (string) parse_url($ruta, PHP_URL_QUERY);
    parse_str(html_entity_decode($query), $params);
    $utm = strtolower(trim((string) ($params['utm_source'] ?? $params['utm_medium'] ?? '')));
    if ($utm !== '') {
        $red = preg_match('/whatsapp|facebook|instagram|telegram|twitter|^x$|tiktok|linkedin/', $utm);
        return [$red ? 'red social' : 'campaña', mb_substr($utm, 0, 190)];
    }
    $host = strtolower((string) parse_url($referer, PHP_URL_HOST));
    if ($host === '') return ['directo', ''];
    $propio = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if ($propio !== '' && str_ends_with($host, preg_replace('/:\d+$/', '', $propio) ?: $propio)) return ['directo', ''];
    if (preg_match('/google|bing|yahoo|duckduckgo|baidu|yandex/', $host)) return ['buscador', mb_substr($host, 0, 190)];
    if (preg_match('/facebook|instagram|t\.co|twitter|x\.com|tiktok|linkedin|whatsapp|telegram|youtube/', $host)) {
        return ['red social', mb_substr($host, 0, 190)];
    }
    return ['sitio', mb_substr($host, 0, 190)];
}

function analitica_limpiar_ruta(string $ruta): string
{
    $ruta = trim($ruta);
    if ($ruta === '') return '/';
    $partes = parse_url($ruta);
    $path = (string) ($partes['path'] ?? '/');
    $query = [];
    parse_str((string) ($partes['query'] ?? ''), $params);
    foreach ($params as $clave => $valor) {
        if (in_array(strtolower((string) $clave), ['token', 'password', 'pass', 'clave', 'csrf', 'csrf_token', 'email'], true)) continue;
        $query[$clave] = $valor;
    }
    $armada = $path . ($query ? '?' . http_build_query($query) : '');
    return mb_substr($armada, 0, 190);
}

function analitica_visitante(int $sitio): string
{
    $semilla = session_status() === PHP_SESSION_ACTIVE ? session_id() : 'sin-sesion';
    return hash('sha256', $semilla . '|' . $sitio . '|arjuna-analitica-v1');
}

/** El panel administrativo no es una visita pública, aunque la sesión no se reconozca. */
function analitica_ruta_reservada(string $ruta): bool
{
    $path = (string) (parse_url($ruta, PHP_URL_PATH) ?? $ruta);
    return (bool) preg_match('#/panel/(?:admin(?:/|$)|index\.php$)#', $path);
}

function analitica_excluir_visita(): bool
{
    if (($_COOKIE['arjuna_sin_analitica'] ?? '') === '1') return true;
    if (($_SESSION['rol'] ?? '') === 'admin' || (int) ($_SESSION['es_prueba'] ?? 0) === 1) return true;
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

/** El navegador donde entró un admin o una cuenta de prueba deja de medirse un año. */
function analitica_marcar_exclusion(): void
{
    if (headers_sent()) return;
    setcookie('arjuna_sin_analitica', '1', [
        'expires' => time() + 31536000,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']),
        'httponly' => false,
        'samesite' => 'Lax',
    ]);
}

/**
 * Borra lo ya guardado de esta sesión y, si hay cuenta, todo lo de esa cuenta.
 * Hace falta al entrar: el id de sesión cambia y, si no, las páginas de antes
 * del ingreso se quedarían contadas.
 */
function analitica_olvidar(mysqli $conn, int $sitio, string $visitante, int $usuarioId = 0): void
{
    if ($visitante !== '') {
        $stmt = $conn->prepare('DELETE FROM analitica_visitas WHERE sitio = ? AND visitante = ?');
        $stmt->bind_param('is', $sitio, $visitante);
        $stmt->execute();
        $stmt->close();
        $stmt = $conn->prepare('DELETE FROM analitica_en_linea WHERE sitio = ? AND visitante = ?');
        $stmt->bind_param('is', $sitio, $visitante);
        $stmt->execute();
        $stmt->close();
    }
    if ($usuarioId > 0) {
        $stmt = $conn->prepare('DELETE FROM analitica_visitas WHERE usuario_id = ?');
        $stmt->bind_param('i', $usuarioId);
        $stmt->execute();
        $stmt->close();
    }
}

/**
 * Guarda una página vista. $peticion: ruta, titulo, referer, ua, excluir (bool),
 * usuario_id (int|null), sitio (int|null), ahora (string Y-m-d H:i:s|null).
 * Devuelve true si insertó.
 */
function analitica_registrar(mysqli $conn, array $peticion): bool
{
    if (!empty($peticion['excluir'])) return false;
    $ua = (string) ($peticion['ua'] ?? '');
    if (analitica_es_bot($ua)) return false;
    $ruta = analitica_limpiar_ruta((string) ($peticion['ruta'] ?? '/'));
    if (analitica_ruta_reservada($ruta) || str_contains($ruta, 'analitica_recibir.php')) return false;
    $sitio = (int) ($peticion['sitio'] ?? analitica_sitio());
    $visitante = (string) ($peticion['visitante'] ?? analitica_visitante($sitio));
    $ahora = (string) ($peticion['ahora'] ?? date('Y-m-d H:i:s'));
    $dia = substr($ahora, 0, 10);
    [$canal, $origen] = analitica_canal((string) ($peticion['referer'] ?? ''), $ruta);
    $dispositivo = analitica_dispositivo($ua);
    $titulo = mb_substr(trim((string) ($peticion['titulo'] ?? '')), 0, 190);
    $usuarioId = isset($peticion['usuario_id']) ? (int) $peticion['usuario_id'] : 0;
    $usuarioParam = $usuarioId > 0 ? $usuarioId : null;

    $stmt = $conn->prepare(
        'INSERT INTO analitica_visitas (sitio, creado_at, dia, ruta, titulo, canal, origen, dispositivo, pais, visitante, usuario_id)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, "", ?, ?)'
    );
    $stmt->bind_param('issssssssi', $sitio, $ahora, $dia, $ruta, $titulo, $canal, $origen, $dispositivo, $visitante, $usuarioParam);
    $stmt->execute();
    $stmt->close();

    $latido = $conn->prepare('INSERT INTO analitica_en_linea (sitio, visitante, ultimo) VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE ultimo = VALUES(ultimo)');
    $latido->bind_param('iss', $sitio, $visitante, $ahora);
    $latido->execute();
    $latido->close();
    return true;
}

function analitica_snippet(): void
{
    if (analitica_excluir_visita()) {
        analitica_marcar_exclusion();
        echo "<script>document.cookie = 'arjuna_sin_analitica=1; path=/; max-age=31536000; SameSite=Lax';</script>\n";
        try {
            global $conn;
            if ($conn instanceof mysqli) {
                $sitio = analitica_sitio();
                analitica_olvidar($conn, $sitio, analitica_visitante($sitio), (int) ($_SESSION['usuario_perfil_id'] ?? 0));
            }
        } catch (Throwable $e) {
            // Medir no debe romper la página.
        }
        return;
    }
    $url = SITE_URL . '/backend/analitica_recibir.php';
    echo '<script>(function(){if(document.cookie.indexOf("arjuna_sin_analitica=1")!==-1)return;var d=new URLSearchParams();d.set("ruta",location.pathname+location.search);d.set("titulo",document.title.slice(0,180));d.set("ref",document.referrer||"");if(navigator.sendBeacon)navigator.sendBeacon('
        . json_encode($url) . ',d);})();</script>' . "\n";
}

function analitica_meta(mysqli $conn, string $clave): ?string
{
    $stmt = $conn->prepare('SELECT valor FROM analitica_meta WHERE clave = ?');
    $stmt->bind_param('s', $clave);
    $stmt->execute();
    $valor = $stmt->get_result()->fetch_row()[0] ?? null;
    $stmt->close();
    return $valor === null ? null : (string) $valor;
}

/** @return array{label:string,nb_visits:int,nb_hits?:int}[] */
function analitica_sumar_etiqueta(array $filas, string $etiqueta, string $valor = 'visitas', ?string $vistas = null): array
{
    $mapa = [];
    foreach ($filas as $fila) {
        $nombre = (string) ($fila[$etiqueta] ?? '');
        if ($nombre === '') $nombre = 'directo';
        if (!isset($mapa[$nombre])) $mapa[$nombre] = ['label' => $nombre, 'nb_visits' => 0, 'nb_hits' => 0];
        $mapa[$nombre]['nb_visits'] += (int) ($fila[$valor] ?? 0);
        if ($vistas) $mapa[$nombre]['nb_hits'] += (int) ($fila[$vistas] ?? 0);
    }
    usort($mapa, static fn($a, $b) => $b['nb_visits'] <=> $a['nb_visits']);
    return array_values($mapa);
}

/**
 * Tráfico de un rango de fechas para el tablero. Misma forma que consumía
 * el bloque de Matomo en panel/admin/metricas.php.
 */
function analitica_trafico(mysqli $conn, string $desde, string $hasta): array
{
    $sitio = analitica_sitio();
    $vacio = [
        'ok' => false,
        'error' => null,
        'generado' => time(),
        'en_vivo' => 0,
        'datos' => [
            'resumen' => ['nb_visits' => 0, 'nb_actions_per_visit' => 0, 'avg_time_on_site' => 0, 'bounce_rate' => '—'],
            'acciones' => ['nb_pageviews' => 0],
            'por_dia' => [],
            'canales' => [],
            'sitios' => [],
            'dispositivos' => [],
            'paises' => [],
            'paginas' => [],
            'landings' => [],
        ],
    ];
    try {
        $propio = analitica_trafico_propio($conn, $sitio, $desde, $hasta);
        $diasPropios = array_keys($propio['por_dia']);
        $archivo = analitica_trafico_archivo($conn, $sitio, $desde, $hasta, $diasPropios);
        $datos = analitica_combinar_trafico($propio, $archivo);
        $cerrado = analitica_meta($conn, 'matomo_reemplazado') === '1';
        if (!$cerrado && function_exists('matomo_api_configurado') && matomo_api_configurado() && function_exists('matomo_api_lote')) {
            $datos = analitica_completar_con_matomo($datos, $desde, $hasta, $diasPropios, array_keys($archivo['por_dia']));
        }
        $enVivo = analitica_en_vivo($conn, $sitio, 30);
        return ['ok' => true, 'error' => null, 'generado' => time(), 'en_vivo' => $enVivo, 'datos' => $datos];
    } catch (Throwable $e) {
        $vacio['error'] = 'No se pudo leer la analítica.';
        return $vacio;
    }
}

function analitica_en_vivo(mysqli $conn, int $sitio, int $minutos): int
{
    $stmt = $conn->prepare('SELECT COUNT(*) FROM analitica_en_linea WHERE sitio = ? AND ultimo >= NOW() - INTERVAL ? MINUTE');
    $stmt->bind_param('ii', $sitio, $minutos);
    $stmt->execute();
    $n = (int) ($stmt->get_result()->fetch_row()[0] ?? 0);
    $stmt->close();
    return $n;
}

function analitica_trafico_propio(mysqli $conn, int $sitio, string $desde, string $hasta): array
{
    $out = ['por_dia' => [], 'paginas' => [], 'canales' => [], 'sitios' => [], 'dispositivos' => [], 'tiempo' => 0, 'rebotes' => 0, 'visitas' => 0, 'vistas' => 0];
    $stmt = $conn->prepare('SELECT dia, COUNT(*) vistas, COUNT(DISTINCT visitante) visitas FROM analitica_visitas
        WHERE sitio = ? AND dia BETWEEN ? AND ? GROUP BY dia');
    $stmt->bind_param('iss', $sitio, $desde, $hasta);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $fila) {
        $out['por_dia'][$fila['dia']] = ['nb_visits' => (int) $fila['visitas']];
        $out['visitas'] += (int) $fila['visitas'];
        $out['vistas'] += (int) $fila['vistas'];
    }
    $stmt->close();

    $stmt = $conn->prepare('SELECT ruta, titulo, COUNT(*) vistas, COUNT(DISTINCT visitante) visitas FROM analitica_visitas
        WHERE sitio = ? AND dia BETWEEN ? AND ? GROUP BY ruta, titulo ORDER BY vistas DESC LIMIT 20');
    $stmt->bind_param('iss', $sitio, $desde, $hasta);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $fila) {
        $out['paginas'][] = ['label' => $fila['titulo'] !== '' ? $fila['titulo'] : $fila['ruta'], 'ruta' => $fila['ruta'], 'nb_visits' => (int) $fila['visitas'], 'nb_hits' => (int) $fila['vistas']];
        $out['landings_ruta'][] = $fila;
    }
    $stmt->close();

    foreach (['canal' => 'canales', 'dispositivo' => 'dispositivos'] as $col => $destino) {
        $stmt = $conn->prepare("SELECT $col AS etiqueta, COUNT(DISTINCT visitante) visitas FROM analitica_visitas
            WHERE sitio = ? AND dia BETWEEN ? AND ? GROUP BY $col");
        $stmt->bind_param('iss', $sitio, $desde, $hasta);
        $stmt->execute();
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $fila) {
            $out[$destino][] = ['label' => (string) $fila['etiqueta'], 'nb_visits' => (int) $fila['visitas']];
        }
        $stmt->close();
    }
    $stmt = $conn->prepare('SELECT origen, COUNT(DISTINCT visitante) visitas FROM analitica_visitas
        WHERE sitio = ? AND dia BETWEEN ? AND ? AND origen <> "" GROUP BY origen ORDER BY visitas DESC LIMIT 10');
    $stmt->bind_param('iss', $sitio, $desde, $hasta);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $fila) {
        $out['sitios'][] = ['label' => (string) $fila['origen'], 'nb_visits' => (int) $fila['visitas']];
    }
    $stmt->close();

    $stmt = $conn->prepare('SELECT COUNT(*) FROM (
        SELECT visitante, dia FROM analitica_visitas WHERE sitio = ? AND dia BETWEEN ? AND ? GROUP BY visitante, dia HAVING COUNT(*) = 1
    ) t');
    $stmt->bind_param('iss', $sitio, $desde, $hasta);
    $stmt->execute();
    $out['rebotes'] = (int) ($stmt->get_result()->fetch_row()[0] ?? 0);
    $stmt->close();
    return $out;
}

function analitica_dias_excluidos_sql(array $dias): string
{
    $limpios = [];
    foreach ($dias as $dia) {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $dia)) $limpios[] = "'" . $dia . "'";
    }
    return $limpios ? ' AND dia NOT IN (' . implode(',', $limpios) . ')' : '';
}

function analitica_unir_listas(array $a, array $b): array
{
    $mapa = [];
    foreach (array_merge($a, $b) as $fila) {
        $nombre = (string) ($fila['label'] ?? '');
        if ($nombre === '') continue;
        if (!isset($mapa[$nombre])) $mapa[$nombre] = ['label' => $nombre, 'nb_visits' => 0, 'nb_hits' => 0, 'ruta' => $fila['ruta'] ?? $nombre];
        $mapa[$nombre]['nb_visits'] += (int) ($fila['nb_visits'] ?? 0);
        $mapa[$nombre]['nb_hits'] += (int) ($fila['nb_hits'] ?? 0);
    }
    $lista = array_values($mapa);
    usort($lista, static fn($x, $y) => $y['nb_visits'] <=> $x['nb_visits']);
    return $lista;
}

function analitica_trafico_archivo(mysqli $conn, int $sitio, string $desde, string $hasta, array $excluirDias = []): array
{
    $out = ['por_dia' => [], 'paginas' => [], 'canales' => [], 'sitios' => [], 'dispositivos' => [], 'paises' => [], 'tiempo' => 0, 'rebotes' => 0, 'visitas' => 0, 'vistas' => 0];
    $excluir = analitica_dias_excluidos_sql($excluirDias);
    $stmt = $conn->prepare('SELECT dia, visitas, paginas, tiempo_seg, rebotes FROM analitica_archivo_dia WHERE sitio = ? AND dia BETWEEN ? AND ? AND fuente = "matomo"' . $excluir);
    $stmt->bind_param('iss', $sitio, $desde, $hasta);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $fila) {
        $out['por_dia'][$fila['dia']] = ['nb_visits' => (int) $fila['visitas']];
        $out['visitas'] += (int) $fila['visitas'];
        $out['vistas'] += (int) $fila['paginas'];
        $out['tiempo'] += (int) $fila['tiempo_seg'];
        $out['rebotes'] += (int) $fila['rebotes'];
    }
    $stmt->close();
    $consultas = [
        'paginas' => 'SELECT ruta AS label, SUM(visitas) nb_visits, SUM(vistas) nb_hits FROM analitica_archivo_pagina WHERE sitio = ? AND dia BETWEEN ? AND ? AND fuente = "matomo"' . $excluir . ' GROUP BY ruta ORDER BY nb_hits DESC LIMIT 10',
        'canales' => 'SELECT canal AS label, SUM(visitas) nb_visits FROM analitica_archivo_canal WHERE sitio = ? AND dia BETWEEN ? AND ? AND fuente = "matomo" AND origen = ""' . $excluir . ' GROUP BY canal',
        'sitios' => 'SELECT origen AS label, SUM(visitas) nb_visits FROM analitica_archivo_canal WHERE sitio = ? AND dia BETWEEN ? AND ? AND fuente = "matomo" AND origen <> ""' . $excluir . ' GROUP BY origen ORDER BY nb_visits DESC LIMIT 10',
        'dispositivos' => 'SELECT dispositivo AS label, SUM(visitas) nb_visits FROM analitica_archivo_dispositivo WHERE sitio = ? AND dia BETWEEN ? AND ? AND fuente = "matomo"' . $excluir . ' GROUP BY dispositivo',
        'paises' => 'SELECT pais AS label, SUM(visitas) nb_visits FROM analitica_archivo_pais WHERE sitio = ? AND dia BETWEEN ? AND ? AND fuente = "matomo"' . $excluir . ' GROUP BY pais ORDER BY nb_visits DESC LIMIT 8',
    ];
    foreach ($consultas as $clave => $sql) {
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('iss', $sitio, $desde, $hasta);
        $stmt->execute();
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $fila) {
            $item = ['label' => (string) $fila['label'], 'nb_visits' => (int) $fila['nb_visits'], 'ruta' => (string) $fila['label']];
            if (isset($fila['nb_hits'])) $item['nb_hits'] = (int) $fila['nb_hits'];
            $out[$clave][] = $item;
        }
        $stmt->close();
    }
    return $out;
}

function analitica_combinar_trafico(array $propio, array $archivo): array
{
    $porDia = $archivo['por_dia'];
    foreach ($propio['por_dia'] as $dia => $fila) $porDia[$dia] = $fila;
    ksort($porDia);
    $visitas = (int) $propio['visitas'] + (int) $archivo['visitas'];
    $vistas = (int) $propio['vistas'] + (int) $archivo['vistas'];
    $tiempo = (int) $archivo['tiempo'];
    $rebotes = (int) $propio['rebotes'] + (int) $archivo['rebotes'];
    $paginas = array_slice(analitica_unir_listas($propio['paginas'], $archivo['paginas']), 0, 10);
    $landings = [];
    foreach ($paginas as $p) $landings[] = ['label' => (string) ($p['ruta'] ?? $p['label']), 'nb_visits' => (int) $p['nb_visits']];
    return [
        'resumen' => [
            'nb_visits' => $visitas,
            'nb_actions_per_visit' => $visitas > 0 ? round($vistas / $visitas, 2) : 0,
            'avg_time_on_site' => $visitas > 0 ? (int) round($tiempo / $visitas) : 0,
            'bounce_rate' => $visitas > 0 ? round($rebotes / $visitas * 100) . '%' : '—',
        ],
        'acciones' => ['nb_pageviews' => $vistas],
        'por_dia' => $porDia,
        'canales' => analitica_unir_listas($propio['canales'], $archivo['canales']),
        'sitios' => array_slice(analitica_unir_listas($propio['sitios'], $archivo['sitios']), 0, 10),
        'dispositivos' => analitica_unir_listas($propio['dispositivos'], $archivo['dispositivos']),
        'paises' => array_slice(analitica_unir_listas([], $archivo['paises']), 0, 8),
        'paginas' => $paginas,
        'landings' => $landings,
    ];
}

/** Rellena días vacíos con el API de Matomo mientras no se haya cerrado el corte. */
function analitica_completar_con_matomo(array $datos, string $desde, string $hasta, array $diasPropios, array $diasArchivo): array
{
    $lote = matomo_api_lote([
        'por_dia' => ['method' => 'VisitsSummary.get', 'period' => 'day', 'date' => "$desde,$hasta"],
        'resumen' => ['method' => 'VisitsSummary.get', 'period' => 'range', 'date' => "$desde,$hasta"],
    ], 600);
    if (!empty($lote['error']) || !is_array($lote['datos']['por_dia'] ?? null)) return $datos;
    $extra = 0;
    foreach ($lote['datos']['por_dia'] as $dia => $fila) {
        if (!is_array($fila) || isset($datos['por_dia'][$dia])) continue;
        if (in_array($dia, $diasPropios, true) || in_array($dia, $diasArchivo, true)) continue;
        $n = (int) ($fila['nb_visits'] ?? 0);
        $datos['por_dia'][$dia] = ['nb_visits' => $n];
        $extra += $n;
    }
    if ($extra > 0 && (int) $datos['resumen']['nb_visits'] === 0) {
        $datos['resumen']['nb_visits'] = (int) ($lote['datos']['resumen']['nb_visits'] ?? $extra);
        $datos['resumen']['nb_actions_per_visit'] = (float) ($lote['datos']['resumen']['nb_actions_per_visit'] ?? 0);
        $datos['resumen']['avg_time_on_site'] = (int) ($lote['datos']['resumen']['avg_time_on_site'] ?? 0);
        $datos['resumen']['bounce_rate'] = (string) ($lote['datos']['resumen']['bounce_rate'] ?? '—');
    } else {
        $datos['resumen']['nb_visits'] += $extra;
    }
    ksort($datos['por_dia']);
    return $datos;
}

/** Slug de landing dentro de una ruta guardada, o null. */
function analitica_slug_landing(string $ruta): ?string
{
    $q = (string) parse_url('http://x' . $ruta, PHP_URL_QUERY);
    parse_str(html_entity_decode($q), $params);
    if (($params['action'] ?? '') === 'landing' && !empty($params['slug'])) return (string) $params['slug'];
    $path = (string) parse_url('http://x' . $ruta, PHP_URL_PATH);
    $segmentos = array_values(array_filter(explode('/', $path), static fn($p) => $p !== ''));
    $slug = (string) end($segmentos);
    if (count($segmentos) === 1 && function_exists('url_slug_landing_valido') && url_slug_landing_valido($slug)) return $slug;
    return null;
}
