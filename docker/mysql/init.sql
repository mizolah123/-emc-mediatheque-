-- Base de test (PHPUnit) : le suffixe _test est ajouté par Doctrine en environnement test.
CREATE DATABASE IF NOT EXISTS `mediatheque_test` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON `mediatheque_test`.* TO 'app'@'%';
FLUSH PRIVILEGES;
