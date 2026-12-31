/* admin_password_update */
UPDATE `admins`
   SET `password` = :password,
       `updated_date` = now(),
       `version` = `version` + 1
 WHERE `id` = :id;
