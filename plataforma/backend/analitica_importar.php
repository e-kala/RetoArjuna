<?php
// Importa el histórico de Matomo a analitica_archivo_*. No imprime credenciales.
// Lo usan scripts/analitica_importar_matomo.php y el corte de un solo uso.

function analitica_matomo_visitas(string $iniRuta): int
{
    if (!is_file($iniRuta)) return -1;
    $ini = (string) file_get_contents($iniRuta);
    $leer = static function (string $clave) use ($ini): string {
        if (!preg_match('/^' . $clave . '\s*=\s*"([^"]*)"/m', $ini, $m)) return '';
        return html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    };
    $prefijo = $leer('tables_prefix') ?: 'matomo_';
    if (!preg_match('/^[A-Za-z0-9_]+$/', $prefijo)) return -1;
    try {
        $db = new mysqli($leer('host') ?: 'localhost', $leer('username') ?: 'root', $leer('password'), $leer('dbname') ?: 'matomo');
    } catch (Throwable $e) {
        return -1;
    }
    if ($db->connect_errno) return -1;
    $r = $db->query("SELECT COUNT(*) FROM {$prefijo}log_visit");
    $n = $r ? (int) $r->fetch_row()[0] : -1;
    $db->close();
    return $n;
}

function analitica_importar_desde_ini(mysqli $conn, string $iniRuta, bool $cerrar): array
{
    if (!is_file($iniRuta)) {
        throw new RuntimeException('No está el config de Matomo.');
    }
    $ini = (string) file_get_contents($iniRuta);
    $leer = static function (string $clave) use ($ini): string {
        if (!preg_match('/^' . $clave . '\s*=\s*"([^"]*)"/m', $ini, $m)) return '';
        return html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    };
    $prefijo = $leer('tables_prefix') ?: 'matomo_';
    if (!preg_match('/^[A-Za-z0-9_]+$/', $prefijo)) {
        throw new RuntimeException('Prefijo de tablas no válido.');
    }
    $host = $leer('host') ?: 'localhost';
    try {
        $matomo = new mysqli($host, $leer('username') ?: 'root', $leer('password'), $leer('dbname') ?: 'matomo');
    } catch (Throwable $e) {
        throw new RuntimeException('No se pudo abrir la base de Matomo.');
    }
    if ($matomo->connect_errno) {
        throw new RuntimeException('No se pudo abrir la base de Matomo.');
    }
    $matomo->set_charset('utf8mb4');

    $canal = static function (int $tipo): string {
        return match ($tipo) {
            2 => 'buscador',
            3 => 'sitio',
            6 => 'campaña',
            7 => 'red social',
            default => 'directo',
        };
    };
    $dispositivo = static function ($tipo): string {
        return match ((int) $tipo) {
            0 => 'escritorio',
            1 => 'celular',
            2 => 'tableta',
            3 => 'telefono',
            4 => 'consola',
            5 => 'tv',
            10 => 'reloj',
            default => 'desconocido',
        };
    };

    $conn->begin_transaction();
    try {
        foreach (['analitica_archivo_dia', 'analitica_archivo_pagina', 'analitica_archivo_canal', 'analitica_archivo_dispositivo', 'analitica_archivo_pais'] as $tabla) {
            if (!$conn->query("DELETE FROM $tabla WHERE fuente = 'matomo'")) {
                throw new RuntimeException($conn->error);
            }
        }

        $visitas = $matomo->query("SELECT idsite, DATE(visit_last_action_time) dia, COUNT(*) visitas,
            COUNT(DISTINCT HEX(idvisitor)) visitantes, SUM(visit_total_actions) paginas,
            SUM(visit_total_time) tiempo, SUM(visit_total_actions <= 1) rebotes
            FROM {$prefijo}log_visit GROUP BY idsite, dia");
        if (!$visitas) throw new RuntimeException($matomo->error);
        $ins = $conn->prepare('INSERT INTO analitica_archivo_dia (sitio, dia, visitas, visitantes, paginas, tiempo_seg, rebotes, fuente) VALUES (?,?,?,?,?,?,?,"matomo")');
        $nDias = 0;
        $nVisitas = 0;
        while ($fila = $visitas->fetch_assoc()) {
            $sitio = (int) $fila['idsite'];
            $dia = (string) $fila['dia'];
            $v = (int) $fila['visitas'];
            $u = (int) $fila['visitantes'];
            $p = (int) $fila['paginas'];
            $t = (int) $fila['tiempo'];
            $r = (int) $fila['rebotes'];
            $ins->bind_param('isiiiii', $sitio, $dia, $v, $u, $p, $t, $r);
            $ins->execute();
            $nDias++;
            $nVisitas += $v;
        }
        $ins->close();

        $paginas = $matomo->query("SELECT l.idsite, DATE(l.server_time) dia, LEFT(a.name, 190) ruta,
            COUNT(DISTINCT l.idvisit) visitas, COUNT(*) vistas
            FROM {$prefijo}log_link_visit_action l
            JOIN {$prefijo}log_action a ON a.idaction = l.idaction_url AND a.type = 1
            WHERE l.idaction_url IS NOT NULL
            GROUP BY l.idsite, dia, ruta");
        if (!$paginas) throw new RuntimeException($matomo->error);
        $ins = $conn->prepare('INSERT INTO analitica_archivo_pagina (sitio, dia, ruta, visitas, vistas, fuente) VALUES (?,?,?,?,?,"matomo")');
        $nPag = 0;
        while ($fila = $paginas->fetch_assoc()) {
            $sitio = (int) $fila['idsite'];
            $dia = (string) $fila['dia'];
            $ruta = (string) $fila['ruta'];
            $v = (int) $fila['visitas'];
            $h = (int) $fila['vistas'];
            $ins->bind_param('issii', $sitio, $dia, $ruta, $v, $h);
            $ins->execute();
            $nPag++;
        }
        $ins->close();

        $canales = $matomo->query("SELECT idsite, DATE(visit_last_action_time) dia, referer_type, referer_name, COUNT(*) visitas
            FROM {$prefijo}log_visit GROUP BY idsite, dia, referer_type, referer_name");
        if (!$canales) throw new RuntimeException($matomo->error);
        $insCanal = $conn->prepare('INSERT INTO analitica_archivo_canal (sitio, dia, canal, origen, visitas, fuente) VALUES (?,?,?,?,?,"matomo")
            ON DUPLICATE KEY UPDATE visitas = visitas + VALUES(visitas)');
        while ($fila = $canales->fetch_assoc()) {
            $sitio = (int) $fila['idsite'];
            $dia = (string) $fila['dia'];
            $nombre = $canal((int) $fila['referer_type']);
            $origen = '';
            $v = (int) $fila['visitas'];
            $insCanal->bind_param('isssi', $sitio, $dia, $nombre, $origen, $v);
            $insCanal->execute();
            $origenNombre = trim((string) ($fila['referer_name'] ?? ''));
            if ($origenNombre !== '' && $nombre !== 'directo') {
                $origen = mb_substr($origenNombre, 0, 190);
                $insCanal->bind_param('isssi', $sitio, $dia, $nombre, $origen, $v);
                $insCanal->execute();
            }
        }
        $insCanal->close();

        $dispos = $matomo->query("SELECT idsite, DATE(visit_last_action_time) dia, config_device_type, COUNT(*) visitas
            FROM {$prefijo}log_visit GROUP BY idsite, dia, config_device_type");
        if (!$dispos) throw new RuntimeException($matomo->error);
        $ins = $conn->prepare('INSERT INTO analitica_archivo_dispositivo (sitio, dia, dispositivo, visitas, fuente) VALUES (?,?,?,?,"matomo")
            ON DUPLICATE KEY UPDATE visitas = visitas + VALUES(visitas)');
        while ($fila = $dispos->fetch_assoc()) {
            $sitio = (int) $fila['idsite'];
            $dia = (string) $fila['dia'];
            $tipo = $dispositivo($fila['config_device_type']);
            $v = (int) $fila['visitas'];
            $ins->bind_param('issi', $sitio, $dia, $tipo, $v);
            $ins->execute();
        }
        $ins->close();

        $paises = $matomo->query("SELECT idsite, DATE(visit_last_action_time) dia, location_country, COUNT(*) visitas
            FROM {$prefijo}log_visit GROUP BY idsite, dia, location_country");
        if (!$paises) throw new RuntimeException($matomo->error);
        $ins = $conn->prepare('INSERT INTO analitica_archivo_pais (sitio, dia, pais, visitas, fuente) VALUES (?,?,?,?,"matomo")');
        while ($fila = $paises->fetch_assoc()) {
            $sitio = (int) $fila['idsite'];
            $dia = (string) $fila['dia'];
            $pais = strtolower(substr((string) ($fila['location_country'] ?: 'xx'), 0, 3));
            $v = (int) $fila['visitas'];
            $ins->bind_param('issi', $sitio, $dia, $pais, $v);
            $ins->execute();
        }
        $ins->close();
        $matomo->close();

        if ($cerrar) {
            $stmt = $conn->prepare('INSERT INTO analitica_meta (clave, valor) VALUES ("matomo_reemplazado", "1")
                ON DUPLICATE KEY UPDATE valor = "1"');
            $stmt->execute();
            $stmt->close();
        }
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }

    return ['dias' => $nDias, 'paginas' => $nPag, 'visitas' => $nVisitas, 'cerrado' => $cerrar];
}
