-- Yalnızca veritabanı İLK oluşturulurken çalışır (yerel geliştirme):
-- testler için ayrı bir veritabanı ve yedekleme izni. Kullanıcı adı docker-compose.yml ile aynıdır: park_app
CREATE DATABASE IF NOT EXISTS park_yonetim_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON park_yonetim_test.* TO 'park_app'@'%';
GRANT RELOAD ON *.* TO 'park_app'@'%';
FLUSH PRIVILEGES;
