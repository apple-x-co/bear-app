CREATE TABLE `admins`
(
    `id`           INTEGER UNSIGNED AUTO_INCREMENT NOT NULL,
    `username`     VARCHAR(100)                    NOT NULL COMMENT 'ユーザー名',
    `password`     VARCHAR(255)                    NOT NULL COMMENT 'パスワード',
    `display_name` VARCHAR(100)                    NOT NULL COMMENT '表示名',
    `active`       SMALLINT UNSIGNED               NOT NULL COMMENT 'アクティブ',
    `created_date` DATETIME                        NOT NULL COMMENT '作成日時',
    `updated_date` DATETIME                        NOT NULL COMMENT '更新日時',
    `version`      INTEGER UNSIGNED DEFAULT 1      NOT NULL COMMENT 'バージョン（楽観ロック用。更新のたびに 1 増やす）',
    PRIMARY KEY (`id`)
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4
  COLLATE = utf8mb4_0900_ai_ci COMMENT '管理者アカウント';

CREATE UNIQUE INDEX `idx_admins_1` ON `admins` (`username`);
