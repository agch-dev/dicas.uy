-- Base aparte para los tests (cada test la vacía y le aplica las migraciones)
CREATE DATABASE IF NOT EXISTS galeria_test;
GRANT ALL ON galeria_test.* TO 'galeria'@'%';
