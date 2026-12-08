-- Las 8 Categorías y 22 Subcategorías de la hoja Estructura de catalogo.ods, con su orden y `visible`.
-- Las intros y las imágenes quedan vacías.
INSERT INTO categorias (nombre, slug, orden) VALUES
    ('Accesorios', 'accesorios', 1),
    ('Decoración', 'decoracion', 2),
    ('Flores', 'flores', 3),
    ('Infantiles', 'infantiles', 4),
    ('Mesa', 'mesa', 5),
    ('Objetos útiles', 'objetos-utiles', 6),
    ('Temáticos', 'tematicos', 7),
    ('Oportunidades', 'oportunidades', 8);

INSERT INTO subcategorias (categoria_id, nombre, slug, orden, visible)
SELECT c.id, s.nombre, s.slug, s.orden, s.visible
FROM (
    SELECT 'accesorios' AS categoria, 'Bolsos y carteras' AS nombre, 'bolsos-y-carteras' AS slug, 1 AS orden, TRUE AS visible
    UNION ALL SELECT 'accesorios', 'Fajines y cinturones', 'fajines-y-cinturones', 2, TRUE
    UNION ALL SELECT 'accesorios', 'Con corbatas', 'con-corbatas', 3, TRUE
    UNION ALL SELECT 'accesorios', 'Collares, gargantillas y pañuelos', 'collares-gargantillas-y-panuelos', 4, TRUE
    UNION ALL SELECT 'accesorios', 'Prendedores', 'prendedores', 5, TRUE
    UNION ALL SELECT 'accesorios', 'Cuellos y puños', 'cuellos-y-punos', 6, FALSE
    UNION ALL SELECT 'accesorios', 'Brazaletes y pulseras', 'brazaletes-y-pulseras', 7, TRUE
    UNION ALL SELECT 'accesorios', 'Caravanas', 'caravanas', 8, TRUE
    UNION ALL SELECT 'accesorios', 'Para la cabeza', 'para-la-cabeza', 9, TRUE
    UNION ALL SELECT 'accesorios', 'Sujetalentes', 'sujetalentes', 10, TRUE
    UNION ALL SELECT 'accesorios', 'Mascotas', 'mascotas', 11, TRUE
    UNION ALL SELECT 'accesorios', 'Otros', 'otros', 12, TRUE
    UNION ALL SELECT 'decoracion', 'Cemento', 'cemento', 1, TRUE
    UNION ALL SELECT 'decoracion', 'Textiles', 'textiles', 2, TRUE
    UNION ALL SELECT 'decoracion', 'Otros materiales', 'otros-materiales', 3, TRUE
    UNION ALL SELECT 'flores', 'Tela', 'tela', 1, TRUE
    UNION ALL SELECT 'flores', 'Papel', 'papel', 2, TRUE
    UNION ALL SELECT 'flores', 'Otros materiales', 'otros-materiales', 3, TRUE
    UNION ALL SELECT 'flores', 'Difusoras', 'difusoras', 4, TRUE
    UNION ALL SELECT 'tematicos', 'Navidad', 'navidad', 1, TRUE
    UNION ALL SELECT 'tematicos', 'Pascua', 'pascua', 2, TRUE
    UNION ALL SELECT 'tematicos', 'Otros', 'otros', 3, TRUE
) s
JOIN categorias c ON c.slug = s.categoria;
