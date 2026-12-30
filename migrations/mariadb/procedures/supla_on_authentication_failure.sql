DROP PROCEDURE IF EXISTS `supla_on_authentication_failure`;

-- The caller owns the transaction covering the audit and notification writes.
-- Audit event: 2 = AUTHENTICATION_FAILURE.
-- Failure reasons: 0 = UNKNOWN, 1 = NOT_EXISTS, 2 = BAD_CREDENTIALS, 3 = BLOCKED, 4 = DISABLED.
CREATE PROCEDURE `supla_on_authentication_failure`(
    IN `_username` VARCHAR(255), IN `_ip` VARCHAR(45), IN `_reason` INT
)
    MODIFIES SQL DATA
BEGIN
    DECLARE _user_id INT DEFAULT NULL;
    DECLARE _user_enabled BOOLEAN DEFAULT NULL;
    DECLARE _packed_ip BINARY(16);
    IF _username IS NULL OR _reason IS NULL OR _reason NOT IN (0, 1, 2, 3, 4)
        OR (_ip IS NOT NULL AND INET6_ATON(_ip) IS NULL) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid authentication result parameters';
    END IF;
    SET _packed_ip = IF(INET_ATON(_ip) IS NOT NULL,
        CONCAT(UNHEX('00000000000000000000FFFF'), INET6_ATON(_ip)), INET6_ATON(_ip));
    SELECT id, enabled INTO _user_id, _user_enabled FROM supla_user WHERE email = _username LIMIT 1;
    INSERT INTO supla_audit (user_id, event, created_at, ip, text_param, int_param)
    VALUES (_user_id, 2, UTC_TIMESTAMP(), _packed_ip, _username, _reason);
    IF _user_id IS NOT NULL AND _user_enabled AND _reason <> 3 THEN
        INSERT INTO supla_email_notifications (body, headers, queue_name, created_at, available_at)
        VALUES (JSON_OBJECT('template', 'failed_auth_attempt', 'userId', _user_id,
                    'data', JSON_OBJECT('ip', _ip)), '[]', 'supla-server', NOW(), NOW());
    END IF;
END;
