DROP PROCEDURE IF EXISTS `supla_check_authentication_allowed`;

-- NULL means authentication may proceed; other results match AuthenticationFailureReason.
-- Audit events: 1 = AUTHENTICATION_SUCCESS, 2 = AUTHENTICATION_FAILURE, 3 = PASSWORD_RESET.
-- Failure reasons: 1 = NOT_EXISTS, 3 = BLOCKED, 4 = DISABLED.
-- A NULL IP checks attempts from all IP addresses.
CREATE PROCEDURE `supla_check_authentication_allowed`(
    IN `_username` VARCHAR(255), IN `_ip` VARCHAR(45), IN `_brute_force_prevention_enabled` BOOLEAN,
    IN `_max_attempts` INT, IN `_block_seconds` INT, OUT `_reason` INT
)
    READS SQL DATA
BEGIN
    DECLARE _packed_ip BINARY(16);
    DECLARE _attempts INT DEFAULT 0;
    DECLARE _failures INT DEFAULT 0;
    DECLARE _user_id INT DEFAULT NULL;
    DECLARE _user_enabled BOOLEAN DEFAULT NULL;

    IF _username IS NULL OR _brute_force_prevention_enabled IS NULL OR _brute_force_prevention_enabled NOT IN (0, 1)
        OR _max_attempts IS NULL OR _max_attempts < 1
        OR _block_seconds IS NULL OR _block_seconds < 1
        OR (_ip IS NOT NULL AND INET6_ATON(_ip) IS NULL) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid authentication check parameters';
    END IF;
    SET _packed_ip = IF(INET_ATON(_ip) IS NOT NULL,
        CONCAT(UNHEX('00000000000000000000FFFF'), INET6_ATON(_ip)), INET6_ATON(_ip));
    SET _reason = NULL;
    IF _brute_force_prevention_enabled THEN
        SELECT COUNT(*), COALESCE(SUM(recent.event = 2), 0) INTO _attempts, _failures
        FROM (
            SELECT event FROM supla_audit
            WHERE text_param = _username AND event IN (1, 2, 3)
                AND created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL _block_seconds SECOND)
                AND (int_param IS NULL OR int_param <> 3)
                AND (_ip IS NULL OR ip = _packed_ip)
            ORDER BY created_at DESC, id DESC
            LIMIT _max_attempts
        ) recent;
        IF _attempts = _max_attempts AND _failures = _max_attempts THEN
            SET _reason = 3; -- BLOCKED
        END IF;
    END IF;
    IF _reason IS NULL THEN
        SELECT id, enabled INTO _user_id, _user_enabled FROM supla_user WHERE email = _username LIMIT 1;
        IF _user_id IS NULL THEN
            SET _reason = 1; -- NOT_EXISTS
        ELSEIF NOT _user_enabled THEN
            SET _reason = 4; -- DISABLED
        END IF;
    END IF;
END;
