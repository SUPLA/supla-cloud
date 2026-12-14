DROP PROCEDURE IF EXISTS `supla_suplan_cleanup`;

CREATE PROCEDURE `supla_suplan_cleanup`(IN p_user INT, IN p_device INT)
    NOT DETERMINISTIC MODIFIES SQL DATA SQL SECURITY DEFINER
BEGIN
    DECLARE v_done BOOLEAN DEFAULT FALSE;
    DECLARE v_lock INT DEFAULT NULL;
    DECLARE v_existing INT DEFAULT NULL;
    DECLARE v_id INT;
    DECLARE v_source INT;
    DECLARE v_destination INT;
    DECLARE pairs CURSOR FOR SELECT id, source_device_id, destination_device_id FROM supla_suplan_peer_state
        WHERE user_id = p_user AND (source_device_id = p_device OR destination_device_id = p_device)
        ORDER BY source_device_id, destination_device_id FOR UPDATE;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_done = TRUE;
    IF @@in_transaction = 0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'SupLAN requires caller transaction'; END IF;
    SELECT id INTO v_lock FROM supla_user WHERE id = p_user FOR UPDATE;
    IF v_lock IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unknown SupLAN account'; END IF;
    SET v_done = FALSE;
    SELECT id INTO v_existing FROM supla_iodevice WHERE id = p_device AND user_id = p_user FOR UPDATE;
    IF v_existing IS NOT NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'SupLAN device still exists';
    END IF;
    SET v_done = FALSE;
    OPEN pairs;
    pair_loop: LOOP
        FETCH pairs INTO v_id, v_source, v_destination;
        IF v_done THEN LEAVE pair_loop; END IF;
        UPDATE supla_suplan_peer_state SET source_removed = IF(v_source = p_device, 1, source_removed),
            destination_removed = IF(v_destination = p_device, 1, destination_removed) WHERE id = v_id;
        CALL supla_suplan_project(p_user, v_source, v_destination, FALSE);
        UPDATE supla_suplan_peer_state SET source_empty_acked = IF(v_source = p_device, 1, source_empty_acked),
            destination_empty_acked = IF(v_destination = p_device, 1, destination_empty_acked) WHERE id = v_id;
        UPDATE supla_suplan_peer_state SET destination_empty_acked = 1
            WHERE id = v_id AND source_removed = 1 AND provisioned_root_epoch = 0 AND provisioned_peer_generation = 0;
        DELETE FROM supla_suplan_peer_state WHERE id = v_id AND source_empty_acked = 1 AND destination_empty_acked = 1;
    END LOOP;
    CLOSE pairs;
END
