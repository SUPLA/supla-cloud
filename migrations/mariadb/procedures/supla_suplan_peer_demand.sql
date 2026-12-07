DROP PROCEDURE IF EXISTS `supla_suplan_peer_demand`;

CREATE PROCEDURE `supla_suplan_peer_demand`(IN p_user INT, IN p_destination INT, IN p_channel INT)
    NOT DETERMINISTIC MODIFIES SQL DATA SQL SECURITY DEFINER
BEGIN
    DECLARE v_lock INT DEFAULT NULL;
    DECLARE v_source INT DEFAULT NULL;
    DECLARE v_acl VARBINARY(534) DEFAULT NULL;
    DECLARE v_offset INT DEFAULT 1;
    DECLARE v_found BOOLEAN DEFAULT FALSE;
    IF @@in_transaction = 0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'SupLAN requires caller transaction'; END IF;
    SELECT id INTO v_lock FROM supla_user WHERE id = p_user FOR UPDATE;
    IF v_lock IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unknown SupLAN account'; END IF;
    SELECT iodevice_id INTO v_source FROM supla_dev_channel WHERE id = p_channel AND user_id = p_user FOR UPDATE;
    IF v_source IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unknown SupLAN channel'; END IF;
    CALL supla_suplan_project(p_user, v_source, p_destination, TRUE);
    SELECT canonical_acl INTO v_acl FROM supla_suplan_peer_state
        WHERE user_id = p_user AND source_device_id = v_source AND destination_device_id = p_destination FOR UPDATE;
    WHILE v_offset <= OCTET_LENGTH(v_acl) DO
        IF SUBSTRING(v_acl, v_offset, 5) = CONCAT(X'01', UNHEX(LPAD(HEX(p_channel), 8, '0'))) THEN
            SET v_found = TRUE;
        END IF;
        SET v_offset = v_offset + 6;
    END WHILE;
    IF NOT v_found THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'No committed SupLAN authority'; END IF;
END
