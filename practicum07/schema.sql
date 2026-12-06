-- schema.sql — структура БД для практичної роботи №6 (Варіант 8)
-- Таблиця rooms уже існує з попередніх практикумів (IF NOT EXISTS її не змінить).

CREATE TABLE IF NOT EXISTS rooms (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    number          VARCHAR(100) NOT NULL UNIQUE,
    capacity        INT UNSIGNED NOT NULL,
    price_per_night DECIMAL(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Нова таблиця для доменної дії action=book
CREATE TABLE IF NOT EXISTS bookings (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    room_id    INT UNSIGNED NOT NULL,
    guest_name VARCHAR(150) NULL,
    check_in   DATE NOT NULL,
    check_out  DATE NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_room_dates (room_id, check_in, check_out),
    CONSTRAINT fk_bookings_room FOREIGN KEY (room_id)
        REFERENCES rooms (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
