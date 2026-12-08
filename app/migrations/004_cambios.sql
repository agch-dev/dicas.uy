-- Una corrida de Importación (planilla o Takeout). Nada se escribe en el Catálogo hasta aplicarla;
-- `vista_previa` guarda lo que se mostró y el resumen se completa al aplicar. La del Takeout se abre por API, sin archivo.
CREATE TABLE importaciones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    fuente ENUM('planilla', 'takeout') NOT NULL,
    archivo VARCHAR(255) NULL,
    estado ENUM('pendiente', 'aplicada', 'descartada', 'vencida') NOT NULL DEFAULT 'pendiente',
    vista_previa JSON NULL,
    creadas SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    actualizadas SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    en_discrepancia SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    con_errores SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    autor VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX (fuente, estado)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Un Cambio es una operación sobre una Creación. `valores` es la lista de los que cambiaron,
-- cada uno como {valor, anterior, nuevo} en su forma canónica (ver App\Valores).
CREATE TABLE cambios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    creacion_id INT UNSIGNED NOT NULL,
    origen ENUM('admin', 'importacion', 'agente') NOT NULL,
    importacion_id INT UNSIGNED NULL,
    autor VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    valores JSON NOT NULL,
    FOREIGN KEY (creacion_id) REFERENCES creaciones (id) ON DELETE CASCADE,
    FOREIGN KEY (importacion_id) REFERENCES importaciones (id),
    INDEX (creacion_id, id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
