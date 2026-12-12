CREATE TABLE `admin_activity_logs`
    (
        `id` INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        `admin_id` INTEGER NULL,
        `activity` TEXT NOT NULL,
        `result` TEXT NOT NULL,
        `resource_uri` TEXT NOT NULL,
        `remote_ip` TEXT NOT NULL,
        `created_date` TEXT NOT NULL
    )
STRICT;
