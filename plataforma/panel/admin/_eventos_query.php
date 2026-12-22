<?php
// Consulta de eventos.php — arma $eventos según $_GET['q']. Deja $busqueda y
// $eventos listos. La búsqueda en vivo la hace pf_tablas_admin.js (zonas
// [data-filtro-region]) pidiendo la misma página con ?q=.
$busqueda = trim($_GET['q'] ?? '');

if ($busqueda !== '') {
    $like = '%' . $busqueda . '%';
    $stmt = $conn->prepare(
        "SELECT ev.*, (SELECT COUNT(*) FROM evento_inscripciones WHERE evento_id = ev.id AND estado <> 'cancelado') AS total_inscritos,
                (SELECT COUNT(*) FROM lecciones WHERE evento_id = ev.id) AS total_lecciones,
                (SELECT COALESCE(NULLIF(lp.titulo_interno, ''), lp.titulo, lp.slug) FROM landing_pages lp WHERE lp.id = ev.landing_page_id) AS landing_nombre
         FROM eventos ev WHERE ev.titulo LIKE ? ORDER BY fecha_inicio DESC"
    );
    $stmt->bind_param('s', $like);
} else {
    $stmt = $conn->prepare(
        "SELECT ev.*, (SELECT COUNT(*) FROM evento_inscripciones WHERE evento_id = ev.id AND estado <> 'cancelado') AS total_inscritos,
                (SELECT COUNT(*) FROM lecciones WHERE evento_id = ev.id) AS total_lecciones,
                (SELECT COALESCE(NULLIF(lp.titulo_interno, ''), lp.titulo, lp.slug) FROM landing_pages lp WHERE lp.id = ev.landing_page_id) AS landing_nombre
         FROM eventos ev ORDER BY fecha_inicio DESC"
    );
}
$stmt->execute();
$eventos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
