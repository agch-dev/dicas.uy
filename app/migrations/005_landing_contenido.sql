-- Contenido editable de la landing: una sola fila (id = 1) con el documento JSON.
-- La landing no lee esta tabla: lee el snapshot app/var/landing.php que se escribe al guardar.
CREATE TABLE landing_contenido (
    id TINYINT UNSIGNED PRIMARY KEY,
    documento JSON NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
