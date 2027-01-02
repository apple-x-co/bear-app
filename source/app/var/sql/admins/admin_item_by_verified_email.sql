/* admin_item_by_verified_email */
SELECT `admins`.`id`, `admins`.`password`, `admins`.`display_name`, `admins`.`version`, `admin_emails`.`email_address`
  FROM `admin_emails`
 INNER JOIN `admins` ON `admins`.`id` = `admin_emails`.`admin_id`
 WHERE `admin_emails`.`email_address` = :emailAddress
   AND `admin_emails`.`verified_date` IS NOT NULL;
