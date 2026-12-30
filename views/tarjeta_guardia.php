<script>
// Aviso de cambios sin guardar en la tarjeta del registro (modal o página completa).
(function () {
  const AVISO = 'Tenés cambios sin guardar. Si seguís, se pierden. ¿Querés continuar?';
  let formularios = [];
  let saliendo = false;

  const foto = (form) => JSON.stringify(Array.from(new FormData(form).entries()).map(([k, v]) => [k, String(v)]));
  const formSucio = (f) => f.form.isConnected && (f.form.dataset.borrador === '1' || foto(f.form) !== f.inicial);

  window.guardiaTarjeta = {
    /** Toma la foto inicial de los formularios de la tarjeta recién mostrada. */
    iniciar(contenedor) {
      saliendo = false;
      formularios = Array.from(contenedor.querySelectorAll('form')).map(form => ({ form, inicial: foto(form) }));
    },
    /** true si se puede cerrar: no hay cambios o el usuario aceptó perderlos. */
    confirmarSalida() {
      if (formularios.some(formSucio) && !confirm(AVISO)) return false;
      saliendo = true;
      return true;
    },
    /** La salida ya fue confirmada por otra vía (por ejemplo, al eliminar). */
    soltar() { saliendo = true; },
  };

  // Guardar no envía el comentario escrito, y comentar no guarda los campos:
  // se avisa si el otro formulario tiene algo pendiente.
  document.addEventListener('submit', (e) => {
    if (!formularios.some(f => f.form === e.target)) return;
    if (formularios.some(f => f.form !== e.target && formSucio(f)) && !confirm(AVISO)) {
      e.preventDefault();
      return;
    }
    saliendo = true;
  });

  // Recargar, volver atrás o cerrar la pestaña.
  window.addEventListener('beforeunload', (e) => {
    if (saliendo || !formularios.some(formSucio)) return;
    e.preventDefault();
    e.returnValue = '';
  });
})();
</script>
