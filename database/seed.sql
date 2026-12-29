-- =============================================================================
-- Datos iniciales · Adjudicación y Contención (Fiat Fadua)
-- Importar DESPUÉS de database/esquema.sql.
-- =============================================================================

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------------
-- Usuarios iniciales
--   Administrador : ctejada@yuhmak.com  / Admin1234!
--   Espectador    : ctejada@fadua.ar    / Espectador1234!
--
-- ⚠ IMPORTANTE: estos son los datos de arranque. Ingresá con cada cuenta y
-- cambiá la contraseña desde "Editar mi cuenta" (o desde Administración →
-- Usuarios) NI BIEN se publique el sistema. Las contraseñas están guardadas
-- con password_hash() de PHP (bcrypt), nunca en texto plano ni MD5.
-- ---------------------------------------------------------------------------
INSERT INTO usuarios (nombre, email, telefono, password_hash, rol, estado_cuenta) VALUES
('Carlos Tejada', 'ctejada@yuhmak.com', '', '$2y$12$Makmt2q5/dmAo51pnCbIUOkGgqrz8JDzspAFJFc4kWnckScT7HSe6', 'administrador', 'activa'),
('Carlos Tejada', 'ctejada@fadua.ar',   '', '$2y$12$8FCp2PxH229SI2BhEHWPEOZPYd2zqNO1rhZtiXw.J.AuzQfKw9tre', 'espectador',    'activa');

-- ---------------------------------------------------------------------------
-- Catálogo de campos del panel: los 59 campos del sistema.
-- Orden dentro de cada pestaña: 10, 20, 30... (el número original va en `numero`).
-- ---------------------------------------------------------------------------
INSERT INTO campos_panel (clave, etiqueta, tipo, opciones, columna, grupo, numero, orden, protegido, activo) VALUES
-- ===== ADJUDICACIÓN (1–23) =====
('tipo', 'Tipo', 'lista', 'Detractor\nPromotor\nNeutro', 'tipo', 'adjudicacion', 1, 10, 1, 1),
('id_registro', 'ID', 'texto', NULL, 'id_registro', 'adjudicacion', 2, 20, 1, 1),
('fecha_registro', 'Fecha de registro', 'fecha', NULL, 'fecha_registro', 'adjudicacion', 3, 30, 1, 1),
('asesor', 'Asesor', 'texto', NULL, 'asesor', 'adjudicacion', 4, 40, 1, 1),
('ofe', 'OFE', 'lista', 'Noelia\nDaiana\nAriana', 'ofe', 'adjudicacion', 5, 50, 1, 1),
('grupo', 'Grupo', 'numero', NULL, 'grupo', 'adjudicacion', 6, 60, 1, 1),
('orden', 'Orden', 'numero', NULL, 'orden', 'adjudicacion', 7, 70, 1, 1),
('solicitud', 'Solicitud', 'numero', NULL, 'solicitud', 'adjudicacion', 8, 80, 1, 1),
('nombre_apellido', 'Nombre y Apellido', 'texto', NULL, 'nombre_apellido', 'adjudicacion', 9, 90, 1, 1),
('fecha_pagos', 'Fecha de Pagos', 'fecha', NULL, 'fecha_pagos', 'adjudicacion', 10, 100, 1, 1),
('forma', 'Forma', 'texto', NULL, 'forma', 'adjudicacion', 11, 110, 1, 1),
('estado_pedido', 'Estado de Pedido', 'lista', 'Emitido\nIngresado\nSuspendido\nPendiente\nAprobado', 'estado_pedido', 'adjudicacion', 12, 120, 1, 1),
('estado_cupon', 'Estado de cupón pos pedido', 'lista', 'Enviado\nPagado\nInvalidado\nSin cupón', 'estado_cupon', 'adjudicacion', 13, 130, 1, 1),
('estado_carpeta_crediticia', 'Estado de carpeta Crediticia', 'lista', 'Ingresada\nRechazada\nAprobada', 'estado_carpeta_crediticia', 'adjudicacion', 14, 140, 1, 1),
('fecha_aprobacion_carpeta', 'Fecha de aprobación de carpeta crediticia', 'fecha', NULL, 'fecha_aprobacion_carpeta', 'adjudicacion', 15, 150, 1, 1),
('estado_civil', 'Estado Civil', 'lista', 'Casado\nSoltero\nDivorciado\nConcubino\nViudo', 'estado_civil', 'adjudicacion', 16, 160, 1, 1),
('coodeudor', 'Coodeudor', 'texto', NULL, 'coodeudor', 'adjudicacion', 17, 170, 1, 1),
('telefono', 'Teléfono', 'telefono', NULL, 'telefono', 'adjudicacion', 18, 180, 1, 1),
('observaciones_adjudicacion', 'Observaciones', 'texto_largo', NULL, 'observaciones_adjudicacion', 'adjudicacion', 19, 190, 1, 1),
('color', 'Color', 'lista', '1 Color\n2 Colores\n3 Colores', 'color', 'adjudicacion', 20, 200, 1, 1),
('condicion_fiscal', 'Condición fiscal', 'lista', 'Consumidor final\nMonotributista\nResponsable inscripto\nAutónomo\nOtro', 'condicion_fiscal', 'adjudicacion', 21, 210, 1, 1),
('tipo_factura', 'Tipo de factura', 'lista', 'Factura A\nFactura B\nFactura C', 'tipo_factura', 'adjudicacion', 22, 220, 1, 1),
('fecha_aprobacion_adjudicacion', 'Fecha de aprobación adjudicación', 'fecha', NULL, 'fecha_aprobacion_adjudicacion', 'adjudicacion', 23, 230, 1, 1),

-- ===== CONTENCIÓN (24–59) =====
('fecha_comunicacion_15', 'Fecha de comunicación a los 15 días', 'fecha', NULL, 'fecha_comunicacion_15', 'contencion', 24, 10, 1, 1),
('estado_15', 'Estado a los 15 días', 'lista', 'Comunicado\nSin comunicar', 'estado_15', 'contencion', 25, 20, 1, 1),
('forma_15', 'Forma a los 15 días', 'lista', 'Llamada\nWhatsapp\nMensaje\nEmail\nOtro', 'forma_15', 'contencion', 26, 30, 1, 1),
('observaciones_15', 'Observaciones a los 15 días', 'texto_largo', NULL, 'observaciones_15', 'contencion', 27, 40, 1, 1),
('fecha_envio_30', 'Fecha de envió a los 30 días', 'fecha', NULL, 'fecha_envio_30', 'contencion', 28, 50, 1, 1),
('estado_30', 'Estado de envió a los 30 días', 'lista', 'Pendiente de recepción\nRecibida\nOtro', 'estado_30', 'contencion', 29, 60, 1, 1),
('forma_30', 'Forma a los 30 días', 'lista', 'Llamada\nWhatsapp\nMensaje\nEmail\nOtros', 'forma_30', 'contencion', 30, 70, 1, 1),
('observaciones_30', 'Observaciones a los 30 días', 'texto_largo', NULL, 'observaciones_30', 'contencion', 31, 80, 1, 1),
('fecha_comunicacion_45', 'Fecha de comunicación a los 45 días', 'fecha', NULL, 'fecha_comunicacion_45', 'contencion', 32, 90, 1, 1),
('estado_45', 'Estado a los 45 días', 'lista', 'Comunicado\nLlamar más tarde\nSin comunicar', 'estado_45', 'contencion', 33, 100, 1, 1),
('forma_45', 'Forma a los 45 días', 'lista', 'Llamada\nWhatsapp\nMensaje\nEmail', 'forma_45', 'contencion', 34, 110, 1, 1),
('estado_asignacion_45', 'Estado de asignación a los 45 días', 'lista', 'Asignado\nSin asignar', 'estado_asignacion_45', 'contencion', 35, 120, 1, 1),
('observaciones_45', 'Observaciones a los 45 días', 'texto_largo', NULL, 'observaciones_45', 'contencion', 36, 130, 1, 1),
('fecha_60', 'Fecha a los 60 días', 'fecha', NULL, 'fecha_60', 'contencion', 37, 140, 1, 1),
('fecha_comunicacion_65', 'Fecha de comunicación a los 65 días', 'fecha', NULL, 'fecha_comunicacion_65', 'contencion', 38, 150, 1, 1),
('estado_65', 'Estado a los 65 días', 'lista', 'Comunicado\nSin comunicar', 'estado_65', 'contencion', 39, 160, 1, 1),
('forma_65', 'Forma a los 65 días', 'lista', 'Llamada\nWhatsapp\nMensaje\nEmail\nOtros', 'forma_65', 'contencion', 40, 170, 1, 1),
('estado_reclamo_65', 'Estado de reclamo a los 65 días', 'lista', 'Enviado a Fiat\nPendiente de envío\nEn proceso de asignación', 'estado_reclamo_65', 'contencion', 41, 180, 1, 1),
('campana_65', 'Campaña de contención ejecutada a los 65 días', 'texto_largo', NULL, 'campana_65', 'contencion', 42, 190, 1, 1),
('estado_asignacion_facturacion', 'Estado asignación y facturación', 'lista', 'Pendiente de envío\nEnviada', 'estado_asignacion_facturacion', 'contencion', 43, 200, 1, 1),
('fecha_envio_asignacion_facturacion', 'Fecha de envió asignación y facturación', 'fecha', NULL, 'fecha_envio_asignacion_facturacion', 'contencion', 44, 210, 1, 1),
('fecha_firma_legajo', 'Fecha de firma de legajo', 'fecha', NULL, 'fecha_firma_legajo', 'contencion', 45, 220, 1, 1),
('fecha_envio_placa', 'Fecha de envió de placa', 'fecha', NULL, 'fecha_envio_placa', 'contencion', 46, 230, 1, 1),
('estado_placa', 'Estado', 'lista', 'Enviada\nPendiente de envío', 'estado_placa', 'contencion', 47, 240, 1, 1),
('observaciones_48', 'Observaciones', 'texto_largo', NULL, 'observaciones_48', 'contencion', 48, 250, 1, 1),
('fecha_recepcion_chapa', 'Fecha de recepción de chapa', 'fecha', NULL, 'fecha_recepcion_chapa', 'contencion', 49, 260, 1, 1),
('fecha_entrega', 'Fecha de entrega', 'fecha', NULL, 'fecha_entrega', 'contencion', 50, 270, 1, 1),
('horario', 'Horario', 'texto', NULL, 'horario', 'contencion', 51, 280, 1, 1),
('tipo_cliente', 'Tipo de cliente', 'lista', 'Detractor\nNeutro\nPromotor', 'tipo_cliente', 'contencion', 52, 290, 1, 1),
('observaciones_53', 'Observaciones', 'texto_largo', NULL, 'observaciones_53', 'contencion', 53, 300, 1, 1),
('fecha_llamado', 'Fecha de llamado', 'fecha', NULL, 'fecha_llamado', 'contencion', 54, 310, 1, 1),
('observaciones_call_center', 'Observaciones del Call center', 'texto_largo', NULL, 'observaciones_call_center', 'contencion', 55, 320, 1, 1),
('fecha_llamada', 'Fecha de llamada', 'fecha', NULL, 'fecha_llamada', 'contencion', 56, 330, 1, 1),
('plan_ejecutado', 'Plan ejecutado', 'texto', NULL, 'plan_ejecutado', 'contencion', 57, 340, 1, 1),
('observaciones_58', 'Observaciones', 'texto_largo', NULL, 'observaciones_58', 'contencion', 58, 350, 1, 1),
('restriccion_fecha', 'Restricción', 'fecha', NULL, 'restriccion_fecha', 'contencion', 59, 360, 1, 1);
