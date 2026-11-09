# Pruebas de API (Node 22 + PHP)
Preparan un servidor PHP con SQLite en 127.0.0.1:8095 (`preparar_servidor_pruebas.sh`, ajuste la variable S a su carpeta de trabajo)
y ejecutan: `S=<carpeta> node pruebas/sync_conflictos.js` (conflictos de sincronización), `usuario_editar.js`, `dos_pasos.js`, `seguridad.js`, `contacto.js`.
Resultados esperados y hallazgos: docs/ARQUITECTURA.md §9. Ejecutarlas antes de cada entrega (fase 0 del plan de migración).
