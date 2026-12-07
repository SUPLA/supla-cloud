DROP PROCEDURE IF EXISTS `supla_suplan_resource_cleanup`;

CREATE PROCEDURE `supla_suplan_resource_cleanup`(IN p_user INT, IN p_channel INT)
    NOT DETERMINISTIC MODIFIES SQL DATA SQL SECURITY DEFINER
BEGIN
    DECLARE v_done BOOLEAN DEFAULT FALSE;
    DECLARE v_lock INT DEFAULT NULL;
    DECLARE v_existing INT DEFAULT NULL;
    DECLARE v_source INT;
    DECLARE v_destination INT;
    DECLARE pairs CURSOR FOR SELECT source_device_id, destination_device_id FROM supla_suplan_peer_state
        WHERE user_id = p_user ORDER BY source_device_id, destination_device_id FOR UPDATE;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_done = TRUE;
    IF @@in_transaction = 0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'SupLAN requires caller transaction'; END IF;
    SELECT id INTO v_lock FROM supla_user WHERE id = p_user FOR UPDATE;
    IF v_lock IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unknown SupLAN account'; END IF;
    SET v_done = FALSE;
    SELECT id INTO v_existing FROM supla_dev_channel WHERE id = p_channel AND user_id = p_user FOR UPDATE;
    IF v_existing IS NOT NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'SupLAN channel still exists';
    END IF;
    SET v_done = FALSE;
    OPEN pairs;
    pair_loop: LOOP
        FETCH pairs INTO v_source, v_destination;
        IF v_done THEN LEAVE pair_loop; END IF;
        CALL supla_suplan_project(p_user, v_source, v_destination, FALSE);
    END LOOP;
    CLOSE pairs;
END
