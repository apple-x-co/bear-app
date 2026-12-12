CREATE TABLE `email_queue_recipients`
    (
        `id` INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        `email_queue_id` INTEGER NOT NULL,
        `recipient_type` TEXT NOT NULL,
        `recipient_email_address` TEXT NOT NULL,
        `recipient_name` TEXT NULL,
        `created_date` TEXT NOT NULL,
        FOREIGN KEY (`email_queue_id`) REFERENCES `email_queues` (`id`)
    )
STRICT;
