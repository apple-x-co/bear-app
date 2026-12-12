CREATE TABLE `verification_codes`
    (
        `id` INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        `uuid` TEXT NOT NULL,
        `email_address` TEXT NOT NULL,
        `url` TEXT NOT NULL,
        `code` TEXT NOT NULL,
        `expire_date` TEXT NOT NULL,
        `verified_date` TEXT NULL,
        `created_date` TEXT NOT NULL,
        `updated_date` TEXT NOT NULL
    )
STRICT;
