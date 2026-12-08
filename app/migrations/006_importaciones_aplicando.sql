-- `aplicando` marca la Importación mientras se escriben sus Creaciones: ya no se puede aplicar otra vez ni vence
ALTER TABLE importaciones
    MODIFY estado ENUM('pendiente', 'aplicando', 'aplicada', 'descartada', 'vencida') NOT NULL DEFAULT 'pendiente';

-- Una sola Importación pendiente por fuente: `pendiente_de` es la fuente mientras está pendiente y NULL después
ALTER TABLE importaciones
    ADD COLUMN pendiente_de VARCHAR(16) AS (IF(estado = 'pendiente', fuente, NULL)) PERSISTENT,
    ADD UNIQUE (pendiente_de);
