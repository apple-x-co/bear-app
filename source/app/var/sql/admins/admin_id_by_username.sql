/* admin_id_by_username */
SELECT `id`
  FROM `admins`
 WHERE `username` = :username;
