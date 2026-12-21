-- Run once after 003_scripts.sql with the schema administrator.
USE frameflow;
ALTER TABLE storyboards
    ADD COLUMN title VARCHAR(100) NOT NULL DEFAULT '未命名镜头' AFTER sort_order,
    ADD COLUMN character_action TEXT NULL AFTER camera_movement,
    ADD CONSTRAINT chk_storyboard_title CHECK (CHAR_LENGTH(TRIM(title)) > 0);
SHOW COLUMNS FROM storyboards;
