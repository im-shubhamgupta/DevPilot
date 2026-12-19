-- Separate database for automated tests, so tests never touch development data.
CREATE DATABASE IF NOT EXISTS devpilot_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON devpilot_test.* TO 'devpilot'@'%';
FLUSH PRIVILEGES;
