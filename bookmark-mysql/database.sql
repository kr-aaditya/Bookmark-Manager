-- Tables for Pro Bookmark Manager (MySQL 5.7+ / MariaDB 10.3+).
-- The app creates these automatically on first run. Import this file in
-- phpMyAdmin only if you prefer to set up the database by hand.
-- Create a database named bookmark_manager first (utf8mb4_unicode_ci).

CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(64) NOT NULL,
    password VARCHAR(255) NOT NULL,
    library VARCHAR(64) NOT NULL,
    recovery CHAR(64) NULL,
    temporary CHAR(64) NULL,
    expires BIGINT NULL,
    enabled TINYINT NOT NULL DEFAULT 1,
    version INT NOT NULL DEFAULT 1,
    created BIGINT NOT NULL,
    last_login BIGINT NULL,
    last_seen BIGINT NULL,
    logins INT NOT NULL DEFAULT 0,
    UNIQUE KEY uq_users_name (name),
    UNIQUE KEY uq_users_library (library)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS categories (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    name VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    UNIQUE KEY uq_categories_user_name (user_id, name),
    CONSTRAINT fk_categories_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bookmarks (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    category_id INT UNSIGNED NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    url TEXT NOT NULL,
    title TEXT NOT NULL,
    comment MEDIUMTEXT NOT NULL,
    KEY idx_bookmarks_category (category_id, sort_order),
    CONSTRAINT fk_bookmarks_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
