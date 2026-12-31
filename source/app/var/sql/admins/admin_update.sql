/* admin_update */
UPDATE `admins`
   SET `username` = :username,
       `display_name` = :displayName,
       `active` = :active,
       `updated_date` = :updatedDate,
       `version` = `version` + 1
 WHERE `id` = :id;
