CREATE TABLE `admin_activity_logs`
(
    `id`           BIGINT UNSIGNED AUTO_INCREMENT NOT NULL,
    `admin_id`     INTEGER UNSIGNED               NULL COMMENT '管理者アカウントID (外部キー設定しない / 特定できないときは NULL)',
    `activity`     VARCHAR(50)                    NOT NULL COMMENT '操作',
    `result`       VARCHAR(20)                    NOT NULL COMMENT '結果',
    `resource_uri` VARCHAR(255)                   NOT NULL COMMENT 'リソースURI (クエリなし)',
    `remote_ip`    VARCHAR(100)                   NOT NULL COMMENT 'リモートIPアドレス',
    `created_date` DATETIME                       NOT NULL COMMENT '作成日時',
    PRIMARY KEY (`id`)
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4
  COLLATE = utf8mb4_0900_ai_ci COMMENT '管理者活動ログ';

CREATE INDEX `idx_admin_activity_logs_1` ON `admin_activity_logs` (`admin_id`, `created_date`);
CREATE INDEX `idx_admin_activity_logs_2` ON `admin_activity_logs` (`activity`, `created_date`);
