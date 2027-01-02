/* admin_remember_delete_by_admin_id */
DELETE
  FROM `admin_remembers`
 WHERE `username` = (SELECT `username` FROM `admins` WHERE `id` = :adminId);
