<?php
// Opcional: el instalador (instalar.php) crea config.local.php solo.
// Copie este archivo como config.local.php solo si prefiere configurarlo a mano.
// En Docker, Google Cloud o AWS use variables de entorno RCC_* (ver manual).
return [
  'db_host' => 'localhost', 'db_puerto' => '3306',
  'db_nombre' => 'cuenta_rastreo', 'db_usuario' => 'cuenta_rastreo', 'db_clave' => '',
  // 'db_dsn' => 'sqlite:/ruta/segura/rastreo.sqlite',   // base interna (pruebas)
  'smtp_host' => '', 'smtp_puerto' => '465', 'smtp_seguridad' => 'ssl', // ssl | tls | ninguna
  'smtp_usuario' => '', 'smtp_clave' => '',
  'correo_remitente' => '', 'nombre_remitente' => 'Sala de control',
  'almacen' => 'local', // local | s3 (Amazon S3, Google Cloud Storage, R2…)
  's3_bucket' => '', 's3_region' => 'us-east-1', 's3_endpoint' => '', 's3_clave_acceso' => '', 's3_clave_secreta' => '',
  // Telegram: cree un bot con @BotFather y pegue aquí su token
  'telegram_token' => '', 'telegram_secreto' => '',
  // reCAPTCHA de Google (google.com/recaptcha/admin). v2 = casilla visible; v3 = invisible
  'recaptcha_sitio' => '', 'recaptcha_secreto' => '', 'recaptcha_version' => 'v2',
  'sesion_dias' => 30,
];
