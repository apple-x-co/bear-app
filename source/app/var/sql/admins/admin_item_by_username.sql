/* admin_item_username */
SELECT `id`, `username`, `password`, `display_name`, `active`, `created_date`, `updated_date`, `version`
  FROM `admins`
 WHERE `username` = :username;
