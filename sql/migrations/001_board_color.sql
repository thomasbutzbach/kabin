-- Migration 001: Board-Hintergrundfarbe.
-- Für bestehende Installationen manuell einspielen:
--   mysql -u <user> -p <db> < sql/migrations/001_board_color.sql
-- Neue Installationen enthalten die Spalte bereits über schema.sql.

ALTER TABLE board ADD COLUMN color VARCHAR(7) NULL DEFAULT NULL AFTER name;
