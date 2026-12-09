// Menú hamburguesa: cajón lateral que se esconde (teléfono, tablet y escritorio).
(function () {
  const boton = document.getElementById('menuBtn');
  const cajon = document.getElementById('drawer');
  const velo = document.getElementById('overlay');
  if (!boton || !cajon || !velo) return;

  function abrir(estado) {
    cajon.classList.toggle('abierto', estado);
    velo.classList.toggle('visible', estado);
    boton.setAttribute('aria-expanded', String(estado));
    cajon.setAttribute('aria-hidden', String(!estado));
    document.body.classList.toggle('sin-scroll', estado);
    if (estado) { const primero = cajon.querySelector('a, button'); if (primero) primero.focus(); }
  }

  boton.addEventListener('click', () => abrir(!cajon.classList.contains('abierto')));
  velo.addEventListener('click', () => abrir(false));
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') { abrir(false); boton.focus(); } });
  cajon.querySelectorAll('a').forEach((a) => a.addEventListener('click', () => abrir(false)));

  // Confirmación para acciones destructivas.
  document.addEventListener('submit', (e) => {
    const msg = e.target.dataset.confirmar;
    if (msg && !window.confirm(msg)) e.preventDefault();
  });
})();
