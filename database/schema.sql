-- Run once as a schema administrator in the existing frameflow database.
USE frameflow;

CREATE TABLE projects (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description TEXT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    CONSTRAINT chk_project_name CHECK (CHAR_LENGTH(TRIM(name)) > 0),
    INDEX idx_projects_updated (updated_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE scripts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_id INT UNSIGNED NOT NULL,
    content MEDIUMTEXT NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    INDEX idx_scripts_project (project_id, id),
    CONSTRAINT fk_scripts_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE storyboards (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    script_id INT UNSIGNED NOT NULL,
    sort_order INT UNSIGNED NOT NULL,
    description TEXT NOT NULL,
    shot_type VARCHAR(30) NULL,
    camera_movement VARCHAR(50) NULL,
    dialogue TEXT NULL,
    duration DECIMAL(6,2) NOT NULL COMMENT '秒',
    prompt TEXT NULL,
    status VARCHAR(20) COLLATE utf8mb4_bin NOT NULL DEFAULT 'pending',
    source VARCHAR(20) COLLATE utf8mb4_bin NOT NULL DEFAULT 'manual',
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_storyboards_position (script_id, sort_order),
    CONSTRAINT fk_storyboards_script FOREIGN KEY (script_id) REFERENCES scripts(id) ON DELETE CASCADE,
    CONSTRAINT chk_shot_order CHECK (sort_order > 0),
    CONSTRAINT chk_shot_duration CHECK (duration > 0),
    CONSTRAINT chk_shot_status CHECK (status IN ('pending','in_progress','completed')),
    CONSTRAINT chk_shot_source CHECK (source IN ('manual','mock','ai'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

