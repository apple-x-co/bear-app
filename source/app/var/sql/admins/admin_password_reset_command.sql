/* admin_password_reset_command */
UPDATE `admins`
   SET `password` = :password,
       `updated_date` = now(),
       `version` = `version` + 1
 WHERE `id` = :id
   AND `version` = :version;
