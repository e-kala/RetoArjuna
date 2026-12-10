<?php
// «Comprobar un enlace» de Promueve y gana: recibe un enlace (o solo el código) y dice
// de quién es el código, si está activo, a qué página lleva y si esa página deja comisión.
// Lo usan el promotor (Promueve y gana → Tu enlace personal) y el admin (Admin → Promueve y gana).
// El promotor NO ve de quién es un código ajeno; el admin sí (nombre + enlace al perfil).
require_once __DIR__ . '/comisiones.php';

const COM_ENLACE_TIPOS = ['curso' => 'cursos', 'evento' => 'eventos', 'producto' => 'productos'];

function com_enlace_hosts(): array
{
    $hosts = ['arjuna.mx', 'www.arjuna.mx', 'pruebas.arjuna.mx'];
    $propio = parse_url((string) SITE_URL, PHP_URL_HOST);
    if ($propio) $hosts[] = strtolower($propio);
    return array_values(array_unique($hosts));
}

function com_enlace_url(string $action, string $slug, string $codigo): string
{
    $q = [];
    if ($action !== '') $q['action'] = $action;
    if ($slug !== '') $q['slug'] = $slug;
    $q['ref'] = $codigo;
    return rtrim(SITE_URL, '/') . '/index.php?' . http_build_query($q);
}

/** Contenido a cobrar detrás de una landing (item_tipo/item_id, o el curso/evento que la usa como página de venta). */
function com_enlace_item_de_landing(mysqli $conn, array $landing): ?array
{
    $tipo = (string) ($landing['item_tipo'] ?? '');
    $id = (int) ($landing['item_id'] ?? 0);
    if (isset(COM_ENLACE_TIPOS[$tipo]) && $id > 0) return ['tipo' => $tipo, 'id' => $id];
    foreach (['evento' => 'eventos', 'curso' => 'cursos'] as $t => $tabla) {
        $s = $conn->prepare("SELECT id FROM $tabla WHERE landing_page_id=? AND activo=1 ORDER BY id DESC LIMIT 1");
        $lid = (int) $landing['id'];
        $s->bind_param('i', $lid);
        $s->execute();
        $f = $s->get_result()->fetch_assoc();
        $s->close();
        if ($f) return ['tipo' => $t, 'id' => (int) $f['id']];
    }
    return null;
}

function com_enlace_titulo(mysqli $conn, string $tipo, int $id): string
{
    $tabla = COM_ENLACE_TIPOS[$tipo] ?? null;
    if (!$tabla) return '';
    $col = $tipo === 'producto' ? 'nombre' : 'titulo';
    $s = $conn->prepare("SELECT $col t FROM $tabla WHERE id=?");
    $s->bind_param('i', $id);
    $s->execute();
    $f = $s->get_result()->fetch_assoc();
    $s->close();
    return (string) ($f['t'] ?? '');
}

/**
 * @return array{veredicto:string,titulo:string,checks:array,codigo:?string,destino:?array,promotor:?array,es_tuyo:bool,tu_enlace:?string,enlace_limpio:?string}
 */
function comisiones_revisar_enlace(mysqli $conn, string $texto, int $uid, bool $esAdmin): array
{
    comisiones_asegurar_esquema($conn);
    $cfg = comisiones_config($conn);
    $checks = [];
    $add = function (string $nivel, string $txt) use (&$checks) { $checks[] = ['nivel' => $nivel, 'texto' => $txt]; };
    $res = ['veredicto' => 'error', 'titulo' => '', 'checks' => [], 'codigo' => null, 'destino' => null, 'promotor' => null, 'es_tuyo' => false, 'tu_enlace' => null, 'enlace_limpio' => null];

    $texto = trim(str_replace(['&amp;', "\u{200B}"], ['&', ''], $texto));
    if ($texto === '') { $res['titulo'] = 'Pega un enlace o un código.'; return $res; }

    $action = '';
    $slug = '';
    $codigo = '';
    $soloCodigo = false;
    $inv = '';
    if (preg_match('/^[A-Za-z0-9]{6,20}$/', $texto)) {
        $codigo = strtoupper($texto);
        $soloCodigo = true;
    } else {
        $url = preg_match('#^https?://#i', $texto) ? $texto : 'https://' . ltrim($texto, '/');
        $partes = parse_url($url);
        $host = strtolower((string) ($partes['host'] ?? ''));
        if (!$partes || $host === '' || !in_array($host, com_enlace_hosts(), true)) {
            $add('error', 'No es un enlace de Arjuna' . ($host !== '' ? ' (es de «' . $host . '»)' : '') . '. Los enlaces de promotor empiezan con https://arjuna.mx/plataforma/…');
            $res['titulo'] = 'Este enlace no es de Arjuna.';
            $res['checks'] = $checks;
            return $res;
        }
        parse_str((string) ($partes['query'] ?? ''), $q);
        $action = trim((string) ($q['action'] ?? ''));
        $slug = trim((string) ($q['slug'] ?? ''));
        $codigo = strtoupper(preg_replace('/\s+/', '', (string) ($q['ref'] ?? '')));
        $inv = trim((string) ($q['inv'] ?? ''));
    }

    // Enlace de invitación al equipo (?inv=): no es de ventas, pero también se puede comprobar.
    if ($codigo === '' && $inv !== '') {
        $h = hash('sha256', $inv);
        $s = $conn->prepare('SELECT patrocinador_id,estado,expira_at FROM red_invitaciones WHERE token_hash=?');
        $s->bind_param('s', $h);
        $s->execute();
        $f = $s->get_result()->fetch_assoc();
        $s->close();
        $add('info', 'Es un enlace de <strong>invitación a un equipo</strong> (sirve para que alguien se una a la red), no un enlace de ventas.');
        if (!$f) {
            $add('error', 'Esa invitación no existe. Puede que el enlace esté incompleto.');
            $res['titulo'] = 'La invitación no es válida.';
        } else {
            $vigente = $f['estado'] === 'pendiente' && strtotime((string) $f['expira_at']) > time();
            $suya = (int) $f['patrocinador_id'] === $uid;
            $res['es_tuyo'] = $suya;
            if ($esAdmin) {
                $res['promotor'] = ['id' => (int) $f['patrocinador_id'], 'nombre' => red_nombre_usuario($conn, (int) $f['patrocinador_id']), 'estado' => null, 'codigo' => null];
                $add('info', 'Invita al equipo de <strong>' . htmlspecialchars($res['promotor']['nombre']) . '</strong>.');
            } else {
                $add($suya ? 'ok' : 'aviso', $suya ? 'Es <strong>tu</strong> enlace de invitación.' : 'Es la invitación de <strong>otra persona</strong>, no la tuya.');
            }
            if ($vigente) $add('ok', 'Está vigente hasta el ' . date('d/m/Y', strtotime((string) $f['expira_at'])) . '.');
            else $add('error', $f['estado'] === 'pendiente' ? 'Ya venció. Genera uno nuevo en «Mi red».' : 'Ya no sirve (fue ' . ['aceptada' => 'usada', 'rechazada' => 'rechazada', 'expirada' => 'vencida', 'cancelada' => 'reemplazada por otra'][$f['estado']] . '). Genera uno nuevo en «Mi red».');
            $res['titulo'] = $vigente ? ($esAdmin || $suya ? 'Invitación vigente.' : 'Invitación vigente, pero no es tuya.') : 'Esta invitación ya no funciona.';
            $res['veredicto'] = $vigente ? ($esAdmin || $suya ? 'ok' : 'aviso') : 'error';
        }
        $res['checks'] = $checks;
        return $res;
    }

    // Promotor que consulta (para ofrecerle su propio enlace a la misma página).
    $s = $conn->prepare('SELECT codigo,estado FROM comision_promotores WHERE usuario_id=?');
    $s->bind_param('i', $uid);
    $s->execute();
    $mio = $s->get_result()->fetch_assoc();
    $s->close();

    $peor = 'ok';
    $nivel = ['info' => 0, 'ok' => 0, 'aviso' => 1, 'error' => 2];
    $marca = function (string $n) use (&$peor, $nivel) { if ($nivel[$n] > $nivel[$peor]) $peor = $n; };

    // 1) El código
    $prom = null;
    if ($codigo === '') {
        $add('error', 'El enlace <strong>no trae código de promotor</strong> (falta <code>ref=…</code> al final). Quien lo abra no quedará registrado como tu cliente.');
        $marca('error');
    } else {
        $res['codigo'] = $codigo;
        $s = $conn->prepare('SELECT p.id,p.usuario_id,p.estado,p.codigo FROM comision_promotores p WHERE p.codigo=?');
        $s->bind_param('s', $codigo);
        $s->execute();
        $prom = $s->get_result()->fetch_assoc();
        $s->close();
        if (!$prom) {
            $add('error', 'El código <code>' . htmlspecialchars($codigo) . '</code> <strong>no existe</strong>. Revisa que esté completo (son 12 caracteres: «ARJ» y 9 letras o números).');
            $marca('error');
        } else {
            $suyo = (int) $prom['usuario_id'] === $uid;
            $res['es_tuyo'] = $suyo;
            if ($esAdmin) {
                $res['promotor'] = ['id' => (int) $prom['usuario_id'], 'nombre' => red_nombre_usuario($conn, (int) $prom['usuario_id']), 'estado' => $prom['estado'], 'codigo' => $prom['codigo']];
                $add('ok', 'El código <code>' . htmlspecialchars($codigo) . '</code> es de <strong>' . htmlspecialchars($res['promotor']['nombre']) . '</strong>.');
            } elseif ($suyo) {
                $add('ok', 'El código <code>' . htmlspecialchars($codigo) . '</code> <strong>es el tuyo</strong>.');
            } else {
                $add('error', 'El código <code>' . htmlspecialchars($codigo) . '</code> <strong>no es el tuyo</strong>: es de otra persona promotora.' . ($mio ? ' Tu código es <code>' . htmlspecialchars($mio['codigo']) . '</code>.' : ''));
                $marca('error');
            }
            $v11 = red11_flag($conn, 'relaciones_v11');
            if ($prom['estado'] === 'activo') {
                $add('ok', 'La cuenta de promotor está <strong>activa</strong>.');
            } elseif ($prom['estado'] === 'invitado' && $v11) {
                $add('aviso', 'La cuenta de promotor <strong>aún no está activada</strong> (faltan los términos en Promueve y gana). El enlace sí registra de quién viene la persona, pero <strong>no genera comisión</strong> hasta activarla.');
                $marca('aviso');
            } else {
                $add('error', 'La cuenta de promotor está <strong>' . htmlspecialchars(['invitado' => 'sin activar', 'suspendido' => 'suspendida', 'retirado' => 'dada de baja'][$prom['estado']] ?? $prom['estado']) . '</strong>: el enlace no registra ventas.');
                $marca('error');
            }
        }
        if (!(int) $cfg['activo']) {
            $add('error', 'El programa Promueve y gana está <strong>pausado</strong>: por ahora ningún enlace registra ventas.');
            $marca('error');
        }
    }

    // 2) La página a la que lleva
    $destino = null;
    $item = null;
    if ($soloCodigo) {
        $add('info', 'Pegaste solo el código. Para revisar también la página, pega el enlace completo.');
    } elseif (isset(COM_ENLACE_TIPOS[$action])) {
        $tabla = COM_ENLACE_TIPOS[$action];
        $col = $action === 'producto' ? 'nombre' : 'titulo';
        $extra = $action === 'evento' ? ',fecha_inicio,fecha_fin,landing_page_id' : ($action === 'curso' ? ',landing_page_id' : '');
        $s = $conn->prepare("SELECT id,$col titulo,activo$extra FROM $tabla WHERE slug=?");
        $s->bind_param('s', $slug);
        $s->execute();
        $f = $s->get_result()->fetch_assoc();
        $s->close();
        $nombreTipo = ['curso' => 'al curso', 'evento' => 'al evento', 'producto' => 'al producto'][$action];
        if (!$f || !(int) $f['activo']) {
            $add('error', $f ? 'Lleva ' . $nombreTipo . ' «' . htmlspecialchars($f['titulo']) . '», pero <strong>no está publicado</strong>: quien lo abra no podrá comprar.' : 'Lleva ' . $nombreTipo . ' «' . htmlspecialchars($slug) . '», que <strong>no existe</strong> (el final del enlace está mal escrito o se cortó).');
            $marca('error');
        } else {
            $destino = ['tipo' => $action, 'titulo' => $f['titulo']];
            $item = ['tipo' => $action, 'id' => (int) $f['id']];
            $add('ok', 'Lleva ' . $nombreTipo . ' <strong>«' . htmlspecialchars($f['titulo']) . '»</strong>, que está publicado.');
            if ($action === 'evento') {
                $fin = $f['fecha_fin'] ?: $f['fecha_inicio'];
                if ($fin && strtotime((string) $fin) < time() - 86400) { $add('aviso', 'Ese evento <strong>ya pasó</strong> (' . date('d/m/Y', strtotime((string) $fin)) . ').'); $marca('aviso'); }
            }
            if (!empty($f['landing_page_id'])) $add('info', 'Al abrirlo, la persona pasa a la página de presentación; el código <strong>se conserva</strong>.');
        }
    } elseif ($action === 'landing') {
        $s = $conn->prepare('SELECT * FROM landing_pages WHERE slug=?');
        $s->bind_param('s', $slug);
        $s->execute();
        $f = $s->get_result()->fetch_assoc();
        $s->close();
        if (!$f || !(int) $f['activo']) {
            $add('error', $f ? 'Lleva a la página «' . htmlspecialchars($f['titulo']) . '», que <strong>no está publicada</strong>.' : 'Lleva a una página que <strong>no existe</strong> («' . htmlspecialchars($slug) . '»).');
            $marca('error');
        } else {
            $destino = ['tipo' => 'landing', 'titulo' => $f['titulo']];
            $item = com_enlace_item_de_landing($conn, $f);
            $add('ok', 'Lleva a la página <strong>«' . htmlspecialchars($f['titulo']) . '»</strong>, que está publicada.');
            if ($item) $add('info', 'Ahí se compra ' . ['curso' => 'el curso', 'evento' => 'el evento', 'producto' => 'el producto'][$item['tipo']] . ' «' . htmlspecialchars(com_enlace_titulo($conn, $item['tipo'], $item['id'])) . '».');
        }
    } elseif ($action === 'membresia') {
        $destino = ['tipo' => 'membresia', 'titulo' => 'Membresía'];
        $m = $conn->query('SELECT id FROM membresias WHERE activo=1 AND precio>0 ORDER BY id LIMIT 1')->fetch_assoc();
        if ($m) $item = ['tipo' => 'membresia', 'id' => (int) $m['id']];
        $add('ok', 'Lleva a la página de la <strong>membresía</strong>.');
    } elseif ($action === '' || $action === 'inicio') {
        $destino = ['tipo' => 'inicio', 'titulo' => 'Página principal'];
        $add('ok', 'Es tu <strong>enlace general</strong>: lleva a la página principal de Arjuna. Si la persona compra cualquier cosa dentro del plazo, cuenta.');
    } elseif ($action === 'registro') {
        $destino = ['tipo' => 'registro', 'titulo' => 'Crear cuenta'];
        $add('ok', 'Lleva a la página de <strong>crear cuenta</strong>.');
    } else {
        $destino = ['tipo' => $action, 'titulo' => $action];
        $add('info', 'Lleva a la sección «' . htmlspecialchars($action) . '» de la plataforma.');
    }

    // 3) ¿Deja comisión?
    if ($item && $prom && (int) $cfg['activo']) {
        $pct = comisiones_porcentaje($conn, $item['tipo'], $item['id']);
        if ($pct === null || $pct <= 0) {
            $add('aviso', 'Ese contenido <strong>no genera comisión</strong> por ahora (la referencia sí queda guardada).');
            $marca('aviso');
        } else {
            $add('ok', 'Ese contenido genera <strong>' . rtrim(rtrim(number_format($pct, 2), '0'), '.') . '%</strong> de comisión.');
        }
    }
    if ($prom && (int) $cfg['activo']) {
        $add('info', 'La referencia dura <strong>' . (int) $cfg['dias_atribucion'] . ' días</strong> en el navegador de quien abre el enlace. Si esa persona ya era cliente de otra persona promotora, aplican las reglas de reparto del programa. ' . ($esAdmin ? 'Si el promotor abre su propio enlace con su sesión, no cuenta.' : 'Abrirlo tú con tu propia sesión no cuenta.'));
    }

    $res['destino'] = $destino;
    if ($codigo !== '' && !$soloCodigo && $prom) {
        $res['enlace_limpio'] = com_enlace_url($action === 'inicio' ? '' : $action, $slug, $prom['codigo']);
    }
    if (!$esAdmin && $mio && !$res['es_tuyo'] && !$soloCodigo && $destino) {
        $res['tu_enlace'] = com_enlace_url($action === 'inicio' ? '' : $action, $slug, $mio['codigo']);
    }
    $res['veredicto'] = $peor;
    $res['titulo'] = [
        'ok' => $esAdmin ? 'El enlace funciona.' : 'Sí, es tu enlace y funciona.',
        'aviso' => 'El enlace funciona, pero revisa los avisos.',
        'error' => 'Este enlace tiene un problema.',
    ][$peor];
    $res['checks'] = $checks;
    return $res;
}
