<?php
/* 1.9.19: clave pública Ed25519 del panel de licencias del proveedor (base64). Con ella la instalación solo acepta respuestas
   firmadas por el panel: ni con la clave de licencia se pueden fabricar. El panel la escribe sola en el ZIP al publicar una
   actualización; también la pone empaquetar.py si existe marca/licencia_pub.txt. Vacía: se fija con la primera respuesta válida. */
return '';
