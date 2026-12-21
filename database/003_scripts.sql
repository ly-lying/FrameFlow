-- Run once after schema.sql as the local schema administrator.
USE frameflow;
ALTER TABLE scripts
    ADD COLUMN title VARCHAR(100) NOT NULL DEFAULT '未命名剧本' AFTER project_id,
    ADD COLUMN status VARCHAR(20) COLLATE utf8mb4_bin NOT NULL DEFAULT 'draft' AFTER content,
    ADD CONSTRAINT chk_script_title CHECK (CHAR_LENGTH(TRIM(title)) > 0),
    ADD CONSTRAINT chk_script_status CHECK (status IN ('draft', 'writing', 'completed'));
SHOW COLUMNS FROM scripts;
