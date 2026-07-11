-- kabin – Datenbankschema v1.0
-- Drei Entitäten: board -> lane -> card. Positionen sind lückenbasiert (Schrittweite 100).
-- Kaskadierendes Löschen: Board weg -> Lanes weg -> Karten weg.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS board (
    id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name     VARCHAR(255) NOT NULL,
    color    VARCHAR(7) NULL DEFAULT NULL,  -- Hintergrundfarbe als #rrggbb, NULL = Standard
    position INT NOT NULL,
    PRIMARY KEY (id),
    KEY idx_board_position (position)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lane (
    id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    board_id INT UNSIGNED NOT NULL,
    title    VARCHAR(255) NOT NULL,
    position INT NOT NULL,
    PRIMARY KEY (id),
    KEY idx_lane_board_position (board_id, position),
    CONSTRAINT fk_lane_board FOREIGN KEY (board_id)
        REFERENCES board (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS card (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    lane_id     INT UNSIGNED NOT NULL,
    headline    TEXT NOT NULL,
    body        TEXT NOT NULL,
    position    INT NOT NULL,
    archived_at DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_card_lane_position (lane_id, position),
    KEY idx_card_archived (archived_at),
    CONSTRAINT fk_card_lane FOREIGN KEY (lane_id)
        REFERENCES lane (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
