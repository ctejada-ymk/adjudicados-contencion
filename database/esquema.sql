-- =============================================================================
-- Esquema de la base de datos · Adjudicación y Contención (Fiat Fadua)
-- MySQL 8.4 / MariaDB 11.x · InnoDB · utf8mb4
--
-- Instalación en una base NUEVA y vacía:
--   1) Importar este archivo (phpMyAdmin → Importar, o consola SQL).
--   2) Importar database/seed.sql (catálogo de 59 campos + usuarios iniciales).
-- =============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------------
-- Usuarios, tokens y preferencias
-- ---------------------------------------------------------------------------
CREATE TABLE usuarios (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nombre            VARCHAR(100) NOT NULL,
  email             VARCHAR(255) NOT NULL UNIQUE,
  telefono          VARCHAR(20)  NOT NULL DEFAULT '',
  password_hash     VARCHAR(255) NOT NULL COMMENT 'password_hash() de PHP (bcrypt/argon); nunca MD5',
  rol               ENUM('administrador', 'editor_adjudicacion', 'editor_contencion', 'editor_global', 'espectador')
                    NOT NULL DEFAULT 'espectador',
  estado_cuenta     ENUM('pendiente_confirmacion', 'pendiente_aprobacion', 'activa', 'rechazada')
                    NOT NULL DEFAULT 'pendiente_confirmacion',
  intentos_fallidos TINYINT UNSIGNED NOT NULL DEFAULT 0,
  bloqueado_hasta   DATETIME NULL,
  creado_en         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_usuarios_estado (estado_cuenta),
  INDEX idx_usuarios_rol (rol)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tokens_usuario (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario_id   INT UNSIGNED NOT NULL,
  tipo         ENUM('confirmacion', 'recuperacion') NOT NULL,
  token_hash   CHAR(64) NOT NULL UNIQUE COMMENT 'SHA-256 del token; el token en claro solo va por email',
  expira_en    DATETIME NOT NULL,
  usado_en     DATETIME NULL,
  creado_en    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_tokens_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE,
  INDEX idx_tokens_usuario (usuario_id, tipo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE preferencias_usuario (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario_id     INT UNSIGNED NOT NULL,
  clave          VARCHAR(50) NOT NULL,
  valor          TEXT NOT NULL,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_pref_usuario_clave (usuario_id, clave),
  CONSTRAINT fk_pref_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Configuración del sistema (p. ej. SMTP cifrado con app.secret_key)
-- ---------------------------------------------------------------------------
CREATE TABLE configuracion_sistema (
  clave          VARCHAR(60) PRIMARY KEY,
  valor          TEXT NOT NULL,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Registros: una sola tabla con los 59 campos fijos (1–23 Adjudicación,
-- 24–59 Contención). Todos son nullable para permitir registros parciales.
-- Los campos nuevos que agregue el Administrador viven en registros_campos.
-- ---------------------------------------------------------------------------
CREATE TABLE registros (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  codigo     VARCHAR(12) NULL UNIQUE COMMENT 'REG-000001. Se completa tras el INSERT con el id',
  creado_en  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

  -- ===== ADJUDICACIÓN (campos 1–23) =====
  `tipo`                             VARCHAR(30)  NULL COMMENT '1. Tipo (Detractor/Promotor/Neutro)',
  `id_registro`                      VARCHAR(60)  NULL COMMENT '2. ID (identificador de negocio)',
  `fecha_registro`                   DATE         NULL COMMENT '3. Fecha de registro',
  `asesor`                           VARCHAR(120) NULL COMMENT '4. Asesor',
  `ofe`                              VARCHAR(40)  NULL COMMENT '5. OFE',
  `grupo`                            VARCHAR(30)  NULL COMMENT '6. Grupo',
  `orden`                            VARCHAR(30)  NULL COMMENT '7. Orden',
  `solicitud`                        VARCHAR(40)  NULL COMMENT '8. Solicitud',
  `nombre_apellido`                  VARCHAR(180) NULL COMMENT '9. Nombre y Apellido',
  `fecha_pagos`                      DATE         NULL COMMENT '10. Fecha de Pagos',
  `forma`                            VARCHAR(120) NULL COMMENT '11. Forma',
  `estado_pedido`                    VARCHAR(40)  NULL COMMENT '12. Estado de Pedido',
  `estado_cupon`                     VARCHAR(60)  NULL COMMENT '13. Estado de cupón pos pedido',
  `estado_carpeta_crediticia`        VARCHAR(40)  NULL COMMENT '14. Estado de carpeta Crediticia',
  `fecha_aprobacion_carpeta`         DATE         NULL COMMENT '15. Fecha de aprobación de carpeta crediticia',
  `estado_civil`                     VARCHAR(30)  NULL COMMENT '16. Estado Civil',
  `coodeudor`                        VARCHAR(180) NULL COMMENT '17. Coodeudor',
  `telefono`                         VARCHAR(40)  NULL COMMENT '18. Teléfono',
  `observaciones_adjudicacion`       TEXT         NULL COMMENT '19. Observaciones',
  `color`                            VARCHAR(30)  NULL COMMENT '20. Color',
  `condicion_fiscal`                 VARCHAR(50)  NULL COMMENT '21. Condición fiscal',
  `tipo_factura`                     VARCHAR(20)  NULL COMMENT '22. Tipo de factura',
  `fecha_aprobacion_adjudicacion`    DATE         NULL COMMENT '23. Fecha de aprobación adjudicación',

  -- ===== CONTENCIÓN (campos 24–59) =====
  `fecha_comunicacion_15`            DATE         NULL COMMENT '24. Fecha de comunicación a los 15 días',
  `estado_15`                        VARCHAR(30)  NULL COMMENT '25. Estado a los 15 días',
  `forma_15`                         VARCHAR(30)  NULL COMMENT '26. Forma a los 15 días',
  `observaciones_15`                 TEXT         NULL COMMENT '27. Observaciones a los 15 días',
  `fecha_envio_30`                   DATE         NULL COMMENT '28. Fecha de envió a los 30 días',
  `estado_30`                        VARCHAR(40)  NULL COMMENT '29. Estado de envió a los 30 días',
  `forma_30`                         VARCHAR(30)  NULL COMMENT '30. Forma a los 30 días',
  `observaciones_30`                 TEXT         NULL COMMENT '31. Observaciones a los 30 días',
  `fecha_comunicacion_45`            DATE         NULL COMMENT '32. Fecha de comunicación a los 45 días',
  `estado_45`                        VARCHAR(30)  NULL COMMENT '33. Estado a los 45 días',
  `forma_45`                         VARCHAR(30)  NULL COMMENT '34. Forma a los 45 días',
  `estado_asignacion_45`             VARCHAR(30)  NULL COMMENT '35. Estado de asignación a los 45 días',
  `observaciones_45`                 TEXT         NULL COMMENT '36. Observaciones a los 45 días',
  `fecha_60`                         DATE         NULL COMMENT '37. Fecha a los 60 días',
  `fecha_comunicacion_65`            DATE         NULL COMMENT '38. Fecha de comunicación a los 65 días',
  `estado_65`                        VARCHAR(30)  NULL COMMENT '39. Estado a los 65 días',
  `forma_65`                         VARCHAR(30)  NULL COMMENT '40. Forma a los 65 días',
  `estado_reclamo_65`                VARCHAR(50)  NULL COMMENT '41. Estado de reclamo a los 65 días',
  `campana_65`                       TEXT         NULL COMMENT '42. Campaña de contención ejecutada a los 65 días',
  `estado_asignacion_facturacion`    VARCHAR(30)  NULL COMMENT '43. Estado asignación y facturación',
  `fecha_envio_asignacion_facturacion` DATE       NULL COMMENT '44. Fecha de envió asignación y facturación',
  `fecha_firma_legajo`               DATE         NULL COMMENT '45. Fecha de firma de legajo',
  `fecha_envio_placa`                DATE         NULL COMMENT '46. Fecha de envió de placa',
  `estado_placa`                     VARCHAR(30)  NULL COMMENT '47. Estado (Enviada/Pendiente de envío)',
  `observaciones_48`                 TEXT         NULL COMMENT '48. Observaciones',
  `fecha_recepcion_chapa`            DATE         NULL COMMENT '49. Fecha de recepción de chapa',
  `fecha_entrega`                    DATE         NULL COMMENT '50. Fecha de entrega',
  `horario`                          VARCHAR(40)  NULL COMMENT '51. Horario',
  `tipo_cliente`                     VARCHAR(30)  NULL COMMENT '52. Tipo de cliente',
  `observaciones_53`                 TEXT         NULL COMMENT '53. Observaciones',
  `fecha_llamado`                    DATE         NULL COMMENT '54. Fecha de llamado',
  `observaciones_call_center`        TEXT         NULL COMMENT '55. Observaciones del Call center',
  `fecha_llamada`                    DATE         NULL COMMENT '56. Fecha de llamada',
  `plan_ejecutado`                   VARCHAR(200) NULL COMMENT '57. Plan ejecutado',
  `observaciones_58`                 TEXT         NULL COMMENT '58. Observaciones',
  `restriccion_fecha`                DATE         NULL COMMENT '59. Restricción (Fecha)',

  INDEX idx_registros_fecha_registro (fecha_registro),
  INDEX idx_registros_nombre (nombre_apellido),
  INDEX idx_registros_id_registro (id_registro)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Catálogo de campos del panel (define pestañas, etiquetas, orden y opciones).
--   columna IS NOT NULL -> el valor vive en esa columna real de `registros`
--   columna IS NULL     -> campo nuevo: el valor vive en registros_campos.valor
--   protegido = 1       -> campo del sistema: se renombra/reordena, no se borra
-- ---------------------------------------------------------------------------
CREATE TABLE campos_panel (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clave      VARCHAR(50) NOT NULL UNIQUE COMMENT 'Identificador estable (inputs, prefs de columnas, registros_campos)',
  etiqueta   VARCHAR(120) NOT NULL,
  tipo       ENUM('texto', 'texto_largo', 'numero', 'fecha', 'telefono', 'lista', 'checkbox') NOT NULL DEFAULT 'texto',
  opciones   TEXT NULL COMMENT 'Una por línea, solo para tipo lista o checkbox',
  columna    VARCHAR(50) NULL COMMENT 'Columna real en registros; NULL = valor en registros_campos',
  grupo      ENUM('adjudicacion', 'contencion') NOT NULL DEFAULT 'adjudicacion',
  numero     SMALLINT UNSIGNED NULL COMMENT 'Número original del campo (1–59) para campos del sistema',
  orden      INT NOT NULL DEFAULT 0,
  protegido  TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'No se puede eliminar',
  activo     TINYINT(1) NOT NULL DEFAULT 1,
  creado_en  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_campos_panel_grupo (grupo, orden)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Valores de los campos nuevos (los que no tienen columna propia).
CREATE TABLE registros_campos (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  registro_id INT UNSIGNED NOT NULL,
  campo_id    INT UNSIGNED NOT NULL,
  valor       TEXT NULL,
  UNIQUE KEY uq_registros_campos (registro_id, campo_id),
  CONSTRAINT fk_registros_campos_registro FOREIGN KEY (registro_id) REFERENCES registros (id) ON DELETE CASCADE,
  CONSTRAINT fk_registros_campos_campo    FOREIGN KEY (campo_id)    REFERENCES campos_panel (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Respaldo previo a cada borrado de campo nuevo (auditoría / recuperación).
CREATE TABLE campos_panel_respaldos (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  campo_id     INT UNSIGNED NOT NULL,
  clave        VARCHAR(50) NOT NULL,
  datos_json   JSON NOT NULL COMMENT 'Definición del campo al momento de borrar',
  valores_json JSON NOT NULL COMMENT 'Todos los valores de ese campo en todos los registros',
  borrado_por  INT UNSIGNED NULL,
  borrado_en   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_cpr_usuario FOREIGN KEY (borrado_por) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Historial de eventos (cambios de campos y creación de registros)
-- ---------------------------------------------------------------------------
CREATE TABLE historial_eventos (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  registro_id    INT UNSIGNED NOT NULL,
  usuario_id     INT UNSIGNED NULL,
  usuario_nombre VARCHAR(100) NOT NULL COMMENT 'Instantánea del nombre al momento del evento',
  tipo           ENUM('creacion', 'cambio') NOT NULL DEFAULT 'cambio',
  campo_clave    VARCHAR(50) NULL,
  campo_etiqueta VARCHAR(160) NULL,
  valor_anterior TEXT NULL COMMENT 'Valor ya formateado para mostrar',
  valor_nuevo    TEXT NULL COMMENT 'Valor ya formateado para mostrar',
  creado_en      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_historial_registro FOREIGN KEY (registro_id) REFERENCES registros (id) ON DELETE CASCADE,
  CONSTRAINT fk_historial_usuario  FOREIGN KEY (usuario_id)  REFERENCES usuarios (id) ON DELETE SET NULL,
  INDEX idx_historial_registro (registro_id, creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Comentarios de la tarjeta (un solo hilo por registro; cada comentario nuevo
-- dispara un email a todos los usuarios activos)
-- ---------------------------------------------------------------------------
CREATE TABLE comentarios (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  registro_id      INT UNSIGNED NOT NULL,
  autor_usuario_id INT UNSIGNED NULL,
  autor_nombre     VARCHAR(100) NOT NULL,
  autor_email      VARCHAR(255) NOT NULL,
  texto            TEXT NOT NULL,
  creado_en        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_comentarios_registro FOREIGN KEY (registro_id) REFERENCES registros (id) ON DELETE CASCADE,
  CONSTRAINT fk_comentarios_autor    FOREIGN KEY (autor_usuario_id) REFERENCES usuarios (id) ON DELETE SET NULL,
  INDEX idx_comentarios_registro (registro_id, creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Cola / registro de correos salientes
-- ---------------------------------------------------------------------------
CREATE TABLE correos (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  registro_id   INT UNSIGNED NULL COMMENT 'NULL en correos de cuentas, avisos de usuarios o pruebas',
  destinatario  VARCHAR(255) NOT NULL,
  asunto        VARCHAR(255) NOT NULL,
  cuerpo        TEXT NOT NULL,
  message_id    VARCHAR(255) NULL COMMENT 'Message-ID del correo, para armar el hilo',
  intentos      TINYINT UNSIGNED NOT NULL DEFAULT 0,
  ultimo_error  VARCHAR(500) NULL,
  reservado_en  DATETIME NULL,
  enviado_en    DATETIME NULL,
  creado_en     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_correos_registro FOREIGN KEY (registro_id) REFERENCES registros (id) ON DELETE SET NULL,
  INDEX idx_correos_pendientes (enviado_en, intentos),
  INDEX idx_correos_registro (registro_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
