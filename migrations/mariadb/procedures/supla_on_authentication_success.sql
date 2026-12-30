DROP PROCEDURE IF EXISTS `supla_on_authentication_success`;

-- The caller owns the transaction covering the audit and notification writes.
-- Audit event: 1 = AUTHENTICATION_SUCCESS.
CREATE PROCEDURE `supla_on_authentication_success`(IN `_username` VARCHAR(255), IN `_ip` VARCHAR(45))
    MODIFIES SQL DATA
BEGIN
    DECLARE _user_id INT DEFAULT NULL;
    DECLARE _packed_ip BINARY(16);
    IF _username IS NULL OR (_ip IS NOT NULL AND INET6_ATON(_ip) IS NULL) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid authentication result parameters';
    END IF;
    SET _packed_ip = IF(INET_ATON(_ip) IS NOT NULL,
        CONCAT(UNHEX('00000000000000000000FFFF'), INET6_ATON(_ip)), INET6_ATON(_ip));
    SELECT id INTO _user_id FROM supla_user WHERE email = _username LIMIT 1;
    INSERT INTO supla_audit (user_id, event, created_at, ip, text_param, int_param)
    VALUES (_user_id, 1, UTC_TIMESTAMP(), _packed_ip, _username, NULL);
    IF _user_id IS NOT NULL THEN
        INSERT INTO supla_email_notifications (body, headers, queue_name, created_at, available_at)
        VALUES (JSON_OBJECT('template', 'successful_auth_attempt', 'userId', _user_id,
                    'data', JSON_OBJECT('ip', _ip)), '[]', 'supla-server', NOW(), NOW());
    END IF;
END;
