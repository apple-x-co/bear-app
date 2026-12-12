CREATE TABLE `users`
    (
        `id` INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        `uid` TEXT NOT NULL,
        `display_name` TEXT NOT NULL,
        `username` TEXT NOT NULL,
        `password` TEXT NOT NULL,
        `active` INTEGER NOT NULL,
        `signup_date` TEXT NOT NULL,
        `leaved_date` TEXT NULL,
        `purge_date` TEXT NULL,
        `last_logged_in_date` TEXT NULL,
        `created_date` TEXT NOT NULL,
        `updated_date` TEXT NOT NULL
    )
STRICT;
