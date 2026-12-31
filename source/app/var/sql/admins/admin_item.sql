/* admin_item */
SELECT `id`, `username`, `password`, `display_name`, `active`, `created_date`, `updated_date`, `version`
  FROM `admins`
 WHERE `id` = :id;
