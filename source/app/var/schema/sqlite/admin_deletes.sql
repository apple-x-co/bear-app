CREATE TABLE `admin_deletes`
    (
        `id` INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        `admin_id` INTEGER NOT NULL,
        `request_date` TEXT NOT NULL,
        `schedule_date` TEXT NOT NULL,
        `deleted_date` TEXT NULL,
        `created_date` TEXT NOT NULL
    )
STRICT;
