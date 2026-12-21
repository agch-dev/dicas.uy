-- El resumen de la selección de una Importación pendiente, para el aviso de Creaciones y la navegación sin leer
-- la `vista_previa` entera. Lo actualiza el motor cada vez que guarda la vista previa (Motor::resumenDeSeleccion).
ALTER TABLE importaciones
    ADD COLUMN elegibles SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    ADD COLUMN seleccionadas SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    ADD COLUMN por_elegir SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    ADD COLUMN cerrada BOOLEAN NOT NULL DEFAULT FALSE;

-- Las que ya existen: si tienen plan. Sus cantidades se completan la próxima vez que se toca la selección
UPDATE importaciones SET cerrada = JSON_EXTRACT(vista_previa, '$.cerrada') = 'true';
