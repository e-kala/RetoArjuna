<?php
// Admin → Pagos → «Editar compra»: buscador asíncrono de «Corresponde a».
// GET q (texto, mín. 2 letras) → hasta 20 cursos/eventos/productos que coinciden;
// GET tipo+id → solo ese artículo (para pintar el que ya tiene el pago).
// Cada resultado trae precio de lista y ofertas vigentes (pagos_edicion_articulos).
require_once __DIR__ . '/../../backend/auth.php';
require_role('admin');
require_once __DIR__ . '/../../backend/pagos_edicion.php';
header('Content-Type: application/json');

function pab_normalizar(string $t): string
{
    $t = mb_strtolower(trim($t));
    return strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
}

$etiquetas = ['curso' => 'Curso', 'evento' => 'Evento', 'producto' => 'Producto'];
$todos = pagos_edicion_articulos($conn);
$fila = static fn(string $t, int $id, array $a) => [
    'valor' => $t . ':' . $id, 'tipo' => $t, 'tipo_texto' => $etiquetas[$t], 'id' => $id,
    'nombre' => (string) $a['nombre'], 'precio' => $a['precio'], 'activo' => (bool) $a['activo'], 'ofertas' => $a['ofertas'],
];

$tipo = (string) ($_GET['tipo'] ?? '');
if ($tipo !== '') {
    $id = (int) ($_GET['id'] ?? 0);
    $a = $todos[$tipo][$id] ?? null;
    echo json_encode(['success' => true, 'resultados' => $a ? [$fila($tipo, $id, $a)] : []], JSON_UNESCAPED_UNICODE);
    exit;
}

$q = pab_normalizar((string) ($_GET['q'] ?? ''));
if (mb_strlen($q) < 2) { echo json_encode(['success' => true, 'resultados' => [], 'total' => 0]); exit; }
$palabras = preg_split('/\s+/', $q);
$res = [];
foreach ($todos as $t => $lista) {
    foreach ($lista as $id => $a) {
        $nombre = pab_normalizar((string) $a['nombre']) . ' ' . $id;
        foreach ($palabras as $p) if (!str_contains($nombre, $p)) continue 2;
        $res[] = $fila($t, (int) $id, $a);
    }
}
// Primero los activos y los que empiezan con lo buscado; luego por nombre.
$empieza = static fn(array $x) => str_starts_with(pab_normalizar($x['nombre']), $palabras[0]);
usort($res, static fn($x, $y) => ([$y['activo'], $empieza($y)] <=> [$x['activo'], $empieza($x)]) ?: strcmp($x['nombre'], $y['nombre']));
echo json_encode(['success' => true, 'resultados' => array_slice($res, 0, 20), 'total' => count($res)], JSON_UNESCAPED_UNICODE);
