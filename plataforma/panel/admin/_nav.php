<?php
require_once __DIR__ . '/_herramientas.php';
$ra_pagina_actual = basename($_SERVER['SCRIPT_NAME']);
?>
<div class="ra-admin-nav">
  <div class="ra-admin-nav-title"><i class="bi bi-grid-1x2-fill"></i> Herramientas</div>
  <div class="ra-admin-nav-buscador">
    <i class="bi bi-search"></i>
    <input type="search" id="raAdminNavBuscador" placeholder="Buscar herramienta..." autocomplete="off">
  </div>
  <a class="<?= $ra_pagina_actual === 'index.php' ? 'activo' : '' ?>" href="index.php" data-buscar="dashboard">
    <i class="bi bi-speedometer2"></i><span>Dashboard</span>
  </a>
  <?php foreach (ra_admin_herramientas() as $ra_herramienta): ?>
    <?php $href = $ra_herramienta['href']; ?>
    <a class="<?= $ra_pagina_actual === $href ? 'activo' : '' ?>" href="<?= $href ?>" data-buscar="<?= htmlspecialchars(mb_strtolower($ra_herramienta['titulo'] . ' ' . $ra_herramienta['texto'])) ?>">
      <i class="bi <?= htmlspecialchars($ra_herramienta['icono']) ?>"></i><span><?= htmlspecialchars($ra_herramienta['titulo']) ?></span>
    </a>
  <?php endforeach; ?>
  <p class="ra-admin-nav-sin-resultados d-none">Sin resultados.</p>
</div>
<script>
  (function () {
    var input = document.getElementById('raAdminNavBuscador');
    if (!input) return;
    var nav = input.closest('.ra-admin-nav');
    var enlaces = nav.querySelectorAll('a[data-buscar]');
    var sinResultados = nav.querySelector('.ra-admin-nav-sin-resultados');
    function quitarAcentos(texto) {
      var mapa = { á: 'a', é: 'e', í: 'i', ó: 'o', ú: 'u', ñ: 'n', ü: 'u' };
      return texto.replace(/[áéíóúñü]/g, function (c) { return mapa[c]; });
    }
    input.addEventListener('input', function () {
      var termino = quitarAcentos(input.value.trim().toLowerCase());
      var visibles = 0;
      enlaces.forEach(function (a) {
        var coincide = quitarAcentos(a.dataset.buscar).includes(termino);
        a.classList.toggle('d-none', !coincide);
        if (coincide) visibles++;
      });
      sinResultados.classList.toggle('d-none', visibles > 0);
    });
  })();
</script>
