-- NUR lokal (Docker): eigene Datenbank für die automatischen Tests (server/tests/run.php).
CREATE DATABASE IF NOT EXISTS kittel_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON kittel_test.* TO 'kittel'@'%';
FLUSH PRIVILEGES;
