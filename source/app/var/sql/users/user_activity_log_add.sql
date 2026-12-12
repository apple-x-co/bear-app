/* user_activity_log_add */
INSERT INTO `user_activity_logs` (`user_id`, `activity`, `result`, `resource_uri`, `remote_ip`, `created_date`)
VALUES (:userId, :activity, :result, :resourceUri, :remoteIp, :createdDate);
