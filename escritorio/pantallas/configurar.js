document.getElementById("f").addEventListener("submit", async function (ev) {
  ev.preventDefault();
  var b = document.getElementById("b"), e = document.getElementById("e");
  b.disabled = true; b.textContent = "Probando conexión…"; e.hidden = true;
  var r = await window.rccEscritorio.probar(document.getElementById("u").value);
  if (r.ok) { b.textContent = "Conectado" + (r.nombre ? " a " + r.nombre : ""); await window.rccEscritorio.guardar(r.url); return; }
  e.textContent = r.mensaje; e.hidden = false; b.disabled = false; b.textContent = "Conectar";
});
