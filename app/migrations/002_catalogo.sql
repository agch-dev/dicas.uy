-- Reemplazan a products y product_images del POC: sus datos no se migran
DROP TABLE IF EXISTS product_images;
DROP TABLE IF EXISTS products;

-- `imagen` es el nombre base del archivo 5:2 subido a mano en public/uploads/categorias/ (null = placeholder)
CREATE TABLE categorias (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(255) NOT NULL,
    slug VARCHAR(191) NOT NULL UNIQUE,
    orden SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    intro TEXT NULL,
    imagen VARCHAR(64) NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE subcategorias (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    categoria_id INT UNSIGNED NOT NULL,
    nombre VARCHAR(255) NOT NULL,
    slug VARCHAR(191) NOT NULL,
    orden SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    visible BOOLEAN NOT NULL DEFAULT TRUE,
    intro TEXT NULL,
    FOREIGN KEY (categoria_id) REFERENCES categorias (id),
    UNIQUE (categoria_id, slug)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- El slug se genera una vez a partir del nombre y no cambia si se renombra la Creación
CREATE TABLE creaciones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(32) NOT NULL UNIQUE,
    slug VARCHAR(191) NOT NULL UNIQUE,
    nombre VARCHAR(255) NOT NULL,
    descripcion_corta TEXT NULL,
    descripcion_larga TEXT NULL,
    medidas TEXT NULL,
    precio TEXT NULL,
    estado ENUM('publicada', 'oculta') NOT NULL DEFAULT 'oculta',
    disponibilidad ENUM('disponible', 'por_encargo', 'sin_stock') NOT NULL DEFAULT 'disponible',
    destacada BOOLEAN NOT NULL DEFAULT FALSE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- La posición 0 es la Clasificación principal: el orden expresa relevancia y no hay límite de filas
CREATE TABLE clasificaciones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    creacion_id INT UNSIGNED NOT NULL,
    categoria_id INT UNSIGNED NOT NULL,
    subcategoria_id INT UNSIGNED NULL,
    posicion SMALLINT UNSIGNED NOT NULL,
    FOREIGN KEY (creacion_id) REFERENCES creaciones (id) ON DELETE CASCADE,
    FOREIGN KEY (categoria_id) REFERENCES categorias (id),
    FOREIGN KEY (subcategoria_id) REFERENCES subcategorias (id),
    UNIQUE (creacion_id, posicion),
    INDEX (categoria_id, subcategoria_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Fotos y Reels de una Creación. `archivo` es el nombre base en disco y `hash` el del original
-- que llegó por el Takeout (null si se subió desde el admin). La Portada es la primera foto en orden.
CREATE TABLE medios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    creacion_id INT UNSIGNED NOT NULL,
    tipo ENUM('foto', 'reel') NOT NULL,
    archivo VARCHAR(64) NOT NULL,
    hash CHAR(64) NULL,
    posicion SMALLINT UNSIGNED NOT NULL,
    FOREIGN KEY (creacion_id) REFERENCES creaciones (id) ON DELETE CASCADE,
    INDEX (creacion_id, tipo, posicion)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
