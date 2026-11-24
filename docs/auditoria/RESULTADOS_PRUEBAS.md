# Resultados de pruebas — 1.9.66

| Prueba | Tipo | Resultado |
|---|---|---|
| `pruebas/v1966_auditoria.php` (GPS-02, GPS-03, BAK-01) | Integración (servidor de pruebas local) | 10/10 ejecutada y aprobada |
| `pruebas/v1966_auditoria_api.js` (AUTH-03) | API real (servidor de pruebas) | 1/1 ejecutada y aprobada |
| `pruebas/contacto.js` (+AUTH-04) | API real | 15/15 ejecutada y aprobada |
| `docker/generar_env.sh` | Manual en este equipo | Crea `.env` 600, no sobrescribe, conserva la clave actual: aprobado |
| Suite completa (`herramientas/pruebas_todas.py`) | Regresión | Ver el total en la entrega (`pruebas/ultimo_resultado.json`) |
| `v175_respaldo.php` aislado | Regresión | Falla sola también con 1.9.65 (depende de datos de pruebas anteriores); en la suite pasa |

No ejecutables aquí (pendientes, no aprobadas): apps Android/iOS/escritorio, `docker compose up`, Nginx/Apache/firewall con peticiones reales, carga de 10–500 usuarios, restauración en otro VPS, panel de licencias con instalaciones reales.
