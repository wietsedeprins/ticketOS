-- Runs once, on first initialisation of the mariadb-data volume.
-- Dedicated database for the automated test suite (phpunit.xml uses it),
-- so tests never touch the development data in `ticketos`.
CREATE DATABASE IF NOT EXISTS `ticketos_testing` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON `ticketos_testing`.* TO 'ticketos'@'%';
FLUSH PRIVILEGES;
