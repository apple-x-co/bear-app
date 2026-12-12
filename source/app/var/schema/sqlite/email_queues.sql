CREATE TABLE `email_queues`
    (
        `id` INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        `sender_email_address` TEXT NOT NULL,
        `sender_name` TEXT NULL,
        `subject` TEXT NOT NULL,
        `text` TEXT NOT NULL,
        `html` TEXT NULL,
        `priority` TEXT NOT NULL,
        `active` INTEGER NOT NULL,
        `attempts` INTEGER NOT NULL,
        `max_attempts` INTEGER NOT NULL,
        `schedule_date` TEXT NOT NULL,
        `sent_date` TEXT NULL,
        `created_date` TEXT NOT NULL
    )
STRICT;
