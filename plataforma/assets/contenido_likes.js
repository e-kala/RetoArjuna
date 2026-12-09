(function () {
  'use strict';

  function mensaje(texto) {
    if (window.jQuery && typeof window.jQuery.notify === 'function') {
      window.jQuery.notify(texto, { className: 'error', position: 'top right' });
    } else {
      window.alert(texto);
    }
  }

  document.addEventListener('click', async function (event) {
    const boton = event.target.closest('.pf-like-boton');
    if (!boton || boton.disabled) return;
    if (boton.dataset.autenticado !== '1') {
      (window.pfNav ? pfNav.ir(boton.dataset.ingreso) : (location.href = boton.dataset.ingreso));
      return;
    }

    boton.disabled = true;
    try {
      const respuesta = await fetch(boton.dataset.endpoint, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
        body: new URLSearchParams({
          tipo: boton.dataset.tipo,
          contenido_id: boton.dataset.contenidoId,
          csrf_token: boton.dataset.csrf,
        }),
      });
      const datos = await respuesta.json();
      if (!respuesta.ok || !datos.success) throw new Error(datos.message || 'No fue posible guardar el Me gusta.');

      boton.classList.toggle('btn-danger', !!datos.activo);
      boton.classList.toggle('btn-outline-secondary', !datos.activo);
      boton.setAttribute('aria-pressed', datos.activo ? 'true' : 'false');
      boton.setAttribute('aria-label', datos.activo ? 'Quitar Me gusta' : 'Dar Me gusta');
      const icono = boton.querySelector('i');
      if (icono) icono.className = 'bi ' + (datos.activo ? 'bi-heart-fill' : 'bi-heart');
      const total = boton.querySelector('.pf-like-total');
      if (total) total.textContent = String(datos.total || 0);
    } catch (error) {
      mensaje(error.message || 'No fue posible guardar el Me gusta.');
    } finally {
      boton.disabled = false;
    }
  });
})();
