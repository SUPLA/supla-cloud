DROP PROCEDURE IF EXISTS `supla_notify_auth_attempt`;

-- _success: 1 for a successful login, 0 for an unsuccessful login.
CREATE PROCEDURE `supla_notify_auth_attempt`(IN `_user_id` INT(11), IN `_ip` VARCHAR(45), IN `_success` BOOLEAN)
    NOT DETERMINISTIC
    MODIFIES SQL DATA
BEGIN
    IF _success IS NULL OR _success NOT IN (0, 1) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid authentication result';
    END IF;
    INSERT INTO `supla_email_notifications` (`body`, `headers`, `queue_name`, `created_at`, `available_at`)
    VALUES (JSON_OBJECT('template', IF(_success, 'successful_auth_attempt', 'failed_auth_attempt'),
                        'userId', _user_id, 'data', JSON_OBJECT('ip', _ip)),
            '[]', 'supla-server', NOW(), NOW());
END;
