-- ATENCIÓN: este archivo es un DISEÑO FUTURO (relacional, multiempresa) y NO lo usa el sistema actual.
-- El esquema real lo crea servidor/lib/db.php (tablas docs, usuarios, sesiones, ops, fotos, correos, gps_*…). Ver docs/ARQUITECTURA.md §3.
-- Rastreo Carga Crítica · Base de datos MySQL 8 / MariaDB 10.6+ (hosting cPanel)
-- Multiempresa: cada tabla de negocio lleva empresa_id. El backend PHP filtra
-- SIEMPRE por la empresa y el rol del usuario autenticado.
SET NAMES utf8mb4;
SET time_zone = '+00:00';

CREATE TABLE empresas (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug          VARCHAR(40)  NOT NULL UNIQUE,
  nombre        VARCHAR(120) NOT NULL,
  plan          VARCHAR(30)  NOT NULL DEFAULT 'piloto',
  activa        TINYINT(1)   NOT NULL DEFAULT 1,
  creado        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Marca, contacto de la sala y preferencias de correo (panel Configuración)
CREATE TABLE empresa_config (
  empresa_id      INT UNSIGNED PRIMARY KEY,
  nombre_comercial VARCHAR(120), eslogan VARCHAR(160), color CHAR(7) DEFAULT '#e08a00',
  logo_path       VARCHAR(255),
  razon_social    VARCHAR(160), rif VARCHAR(20),
  direccion       VARCHAR(255), ciudad VARCHAR(80), pais VARCHAR(60) DEFAULT 'Venezuela',
  sala_tel        VARCHAR(30), sala_whatsapp VARCHAR(30), codigo_pais VARCHAR(4) DEFAULT '58',
  correo_contacto VARCHAR(160), web VARCHAR(160),
  texto_confidencialidad TEXT,
  ocultar_datos_personales TINYINT(1) NOT NULL DEFAULT 1,
  smtp_host VARCHAR(120), smtp_puerto SMALLINT, smtp_usuario VARCHAR(160),
  smtp_clave_cifrada TEXT, smtp_remitente VARCHAR(160),
  zona_horaria    VARCHAR(40) NOT NULL DEFAULT 'America/Caracas',
  actualizado     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Usuarios: superadmin (empresa_id NULL), admin, operador, escolta
CREATE TABLE usuarios (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id    INT UNSIGNED NULL,
  rol           ENUM('superadmin','admin','operador','escolta') NOT NULL,
  nombre        VARCHAR(120) NOT NULL,
  documento     VARCHAR(30),                -- cédula; usuario de ingreso del escolta
  usuario       VARCHAR(40),                -- usuario de ingreso de admin/operador
  correo        VARCHAR(160),
  telefono      VARCHAR(30), cargo VARCHAR(80), empresa_texto VARCHAR(120),
  clave_hash    VARCHAR(255),               -- password_hash() de PHP
  escolta_id    INT UNSIGNED NULL,
  activo        TINYINT(1) NOT NULL DEFAULT 1,
  invitacion_hash CHAR(64) NULL,            -- código de un solo uso (operadores)
  intentos_fallidos TINYINT UNSIGNED NOT NULL DEFAULT 0,
  bloqueado_hasta DATETIME NULL,
  ultimo_ingreso DATETIME NULL,
  creado        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY u_usuario (empresa_id, usuario),
  UNIQUE KEY u_correo (empresa_id, correo),
  UNIQUE KEY u_doc (empresa_id, documento, rol),
  FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sesiones (
  token_hash  CHAR(64) PRIMARY KEY,
  usuario_id  INT UNSIGNED NOT NULL,
  creado      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expira      DATETIME NOT NULL,
  ip          VARCHAR(45), agente VARCHAR(255),
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Catálogos
CREATE TABLE clientes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT UNSIGNED NOT NULL,
  nombre VARCHAR(160) NOT NULL, rif VARCHAR(20), activo TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY u_cli (empresa_id, nombre),
  FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE conductores (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT UNSIGNED NOT NULL,
  nombre VARCHAR(120) NOT NULL, cedula VARCHAR(30), telefono VARCHAR(30),
  licencia VARCHAR(40), placa_habitual VARCHAR(15), transportista VARCHAR(120),
  activo TINYINT(1) NOT NULL DEFAULT 1, creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY k_ced (empresa_id, cedula),
  FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE escoltas (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT UNSIGNED NOT NULL,
  nombre VARCHAR(120) NOT NULL, cedula VARCHAR(30), telefono VARCHAR(30),
  vehiculo_placa VARCHAR(15), empresa_escolta VARCHAR(120),
  activo TINYINT(1) NOT NULL DEFAULT 1, creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY k_ced (empresa_id, cedula),
  FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tipos_novedad (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT UNSIGNED NOT NULL,
  grupo VARCHAR(60) NOT NULL, nombre VARCHAR(120) NOT NULL,
  nivel ENUM('ok','prec','crit') NOT NULL,
  estado_sugerido ENUM('programado','cargue','ruta','detenido','novedad','entregado') NULL,
  orden SMALLINT NOT NULL DEFAULT 0, activo TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY u_nov (empresa_id, nombre),
  FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE destinatarios (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT UNSIGNED NOT NULL,
  nombre VARCHAR(120), correo VARCHAR(160) NOT NULL, automatico TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY u_dest (empresa_id, correo),
  FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Operación
CREATE TABLE servicios (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT UNSIGNED NOT NULL,
  cliente_id INT UNSIGNED NOT NULL,
  numero VARCHAR(40) NOT NULL,
  origen VARCHAR(120) NOT NULL, destino VARCHAR(120) NOT NULL, tipo_carga VARCHAR(120),
  placa VARCHAR(15) NOT NULL, marca VARCHAR(80),
  conductor_id INT UNSIGNED NULL, conductor_nombre VARCHAR(120), conductor_cedula VARCHAR(30), conductor_tel VARCHAR(30),
  escolta_id INT UNSIGNED NULL, escolta_nombre VARCHAR(120), escolta_cedula VARCHAR(30), escolta_tel VARCHAR(30), escolta_vehiculo VARCHAR(15),
  estado ENUM('programado','cargue','ruta','detenido','novedad','entregado') NOT NULL DEFAULT 'programado',
  ubicacion VARCHAR(255), lat DECIMAL(9,6), lng DECIMAL(9,6), ultima_novedad VARCHAR(255),
  observaciones TEXT,
  creado_por INT UNSIGNED NULL,
  creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  entregado_en DATETIME NULL,
  UNIQUE KEY u_num (empresa_id, numero),
  KEY k_estado (empresa_id, estado, actualizado),
  KEY k_placa (empresa_id, placa),
  KEY k_cond (empresa_id, conductor_cedula),
  KEY k_esc (empresa_id, escolta_cedula),
  FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE CASCADE,
  FOREIGN KEY (cliente_id) REFERENCES clientes(id),
  FOREIGN KEY (conductor_id) REFERENCES conductores(id) ON DELETE SET NULL,
  FOREIGN KEY (escolta_id) REFERENCES escoltas(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE precintos (
  empresa_id INT UNSIGNED NOT NULL,
  codigo VARCHAR(60) NOT NULL,           -- normalizado: mayúsculas sin espacios
  servicio_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (empresa_id, codigo),
  FOREIGN KEY (servicio_id) REFERENCES servicios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE servicio_correos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  servicio_id INT UNSIGNED NOT NULL,
  correo VARCHAR(160) NOT NULL, nombre VARCHAR(120), activo TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY u_sc (servicio_id, correo),
  FOREIGN KEY (servicio_id) REFERENCES servicios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Reportes registrados (por operador o aprobados desde el escolta)
CREATE TABLE reportes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT UNSIGNED NOT NULL,
  servicio_id INT UNSIGNED NOT NULL,
  t DATETIME NOT NULL,
  ubicacion VARCHAR(255) NOT NULL, lat DECIMAL(9,6), lng DECIMAL(9,6),
  fuente ENUM('operador','escolta','gps','telegram','whatsapp') NOT NULL DEFAULT 'operador',
  estado ENUM('programado','cargue','ruta','detenido','novedad','entregado') NOT NULL,
  novedad_tipo VARCHAR(120) NOT NULL, nivel ENUM('ok','prec','crit') NOT NULL, detalle TEXT,
  reportado_por INT UNSIGNED NULL, reportado_nombre VARCHAR(160),
  aprobado_por INT UNSIGNED NULL,
  correo_estado VARCHAR(120),
  editado_por INT UNSIGNED NULL, editado_en DATETIME NULL,
  KEY k_srv (servicio_id, t),
  KEY k_emp (empresa_id, t),
  FOREIGN KEY (servicio_id) REFERENCES servicios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE reporte_ediciones (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reporte_id INT UNSIGNED NOT NULL,
  antes JSON NOT NULL, editado_por INT UNSIGNED, editado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (reporte_id) REFERENCES reportes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Reportes enviados por escoltas, pendientes de aprobación del operador
CREATE TABLE propuestas (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT UNSIGNED NOT NULL,
  servicio_id INT UNSIGNED NOT NULL,
  escolta_usuario_id INT UNSIGNED NOT NULL,
  t DATETIME NOT NULL,
  ubicacion VARCHAR(255) NOT NULL, lat DECIMAL(9,6), lng DECIMAL(9,6), precision_m SMALLINT,
  estado ENUM('programado','cargue','ruta','detenido','novedad','entregado') NOT NULL,
  novedad_tipo VARCHAR(120) NOT NULL, detalle TEXT,
  revision ENUM('pendiente','aprobado','rechazado') NOT NULL DEFAULT 'pendiente',
  motivo_rechazo VARCHAR(255), revisado_por INT UNSIGNED NULL, revisado_en DATETIME NULL,
  reporte_id INT UNSIGNED NULL,
  KEY k_pend (empresa_id, revision, t),
  FOREIGN KEY (servicio_id) REFERENCES servicios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fotos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT UNSIGNED NOT NULL,
  reporte_id INT UNSIGNED NULL, propuesta_id INT UNSIGNED NULL,
  ruta_archivo VARCHAR(255) NOT NULL,     -- fuera de public_html: storage/{empresa}/{servicio}/...
  drive_file_id VARCHAR(120),
  creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY k_rep (reporte_id), KEY k_prop (propuesta_id)
) ENGINE=InnoDB;

CREATE TABLE envios_correo (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT UNSIGNED NOT NULL, reporte_id INT UNSIGNED NULL,
  destinos TEXT NOT NULL, reenvio TINYINT(1) NOT NULL DEFAULT 0,
  resultado VARCHAR(255) NOT NULL, enviado_por INT UNSIGNED NULL,
  creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Posiciones GPS automáticas (Traccar Client / app instalable)
CREATE TABLE posiciones (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NULL, dispositivo VARCHAR(60),
  servicio_id INT UNSIGNED NULL,
  t DATETIME NOT NULL, lat DECIMAL(9,6) NOT NULL, lng DECIMAL(9,6) NOT NULL,
  velocidad DECIMAL(6,2), rumbo SMALLINT, precision_m SMALLINT, bateria TINYINT,
  KEY k_srv (servicio_id, t), KEY k_dev (empresa_id, dispositivo, t)
) ENGINE=InnoDB;

CREATE TABLE auditoria (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT UNSIGNED NULL, usuario_id INT UNSIGNED NULL,
  accion VARCHAR(60) NOT NULL, detalle JSON, ip VARCHAR(45),
  creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY k_emp (empresa_id, creado)
) ENGINE=InnoDB;
