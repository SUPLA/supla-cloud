DROP PROCEDURE IF EXISTS `supla_suplan_accept_identity`;

CREATE PROCEDURE `supla_suplan_accept_identity`(
    IN p_user INT, IN p_device INT, IN p_root BIGINT UNSIGNED, IN p_channels BLOB
)
    NOT DETERMINISTIC MODIFIES SQL DATA SQL SECURITY DEFINER
BEGIN
    DECLARE v_lock INT DEFAULT NULL;
    DECLARE v_channel BIGINT UNSIGNED;
    DECLARE v_previous BIGINT UNSIGNED DEFAULT 0;
    DECLARE v_offset INT DEFAULT 1;

    IF @@in_transaction = 0 OR p_root IS NULL OR p_root NOT BETWEEN 1 AND 4294967294
        OR p_channels IS NULL OR OCTET_LENGTH(p_channels) > 512 OR MOD(OCTET_LENGTH(p_channels), 4) <> 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid accepted SupLAN identity';
    END IF;

    SELECT id INTO v_lock FROM supla_user WHERE id = p_user FOR UPDATE;
    IF v_lock IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unknown SupLAN account';
    END IF;

    SET v_lock = NULL;
    SELECT id INTO v_lock FROM supla_iodevice
        WHERE id = p_device AND user_id = p_user AND is_virtual = 0 AND (flags & 524288) <> 0 FOR UPDATE;
    IF v_lock IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid SupLAN identity device';
    END IF;

    WHILE v_offset <= OCTET_LENGTH(p_channels) DO
        SET v_channel = CONV(HEX(SUBSTRING(p_channels, v_offset, 4)), 16, 10);
        IF v_channel <= v_previous OR v_channel > 2147483647 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid SupLAN identity channel order';
        END IF;
        SET v_lock = NULL;
        SELECT id INTO v_lock FROM supla_dev_channel
            WHERE id = v_channel AND user_id = p_user AND iodevice_id = p_device FOR UPDATE;
        IF v_lock IS NULL THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid SupLAN identity channel owner';
        END IF;
        SET v_previous = v_channel;
        SET v_offset = v_offset + 4;
    END WHILE;

    UPDATE supla_iodevice SET suplan_root_epoch = p_root, suplan_accepted_channels = p_channels
        WHERE id = p_device AND user_id = p_user
          AND NOT (suplan_root_epoch <=> p_root AND suplan_accepted_channels <=> p_channels);
END
