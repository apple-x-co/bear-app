/* admin_activity_log_add */
INSERT INTO `admin_activity_logs` (`admin_id`, `activity`, `result`, `resource_uri`, `remote_ip`, `created_date`)
VALUES (:adminId, :activity, :result, :resourceUri, :remoteIp, :createdDate);
