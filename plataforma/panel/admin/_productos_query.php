<?php
// Consulta de productos.php — arma $productos según $_GET['q']. Deja $busqueda
// y $productos listos. La búsqueda en vivo la hace pf_tablas_admin.js (zonas
// [data-filtro-region]) pidiendo la misma página con ?q=.
$busqueda = trim($_GET['q'] ?? '');

if ($busqueda !== '') {
    $like = '%' . $busqueda . '%';
    $stmt = $conn->prepare('SELECT * FROM productos WHERE nombre LIKE ? ORDER BY created_at DESC');
    $stmt->bind_param('s', $like);
} else {
    $stmt = $conn->prepare('SELECT * FROM productos ORDER BY created_at DESC');
}
$stmt->execute();
$productos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
