DROP PROCEDURE IF EXISTS `supla_suplan_share_demand`;

CREATE PROCEDURE `supla_suplan_share_demand`(
    IN p_user INT, IN p_destination INT, IN p_source_channel INT, IN p_target_channel INT
)
    NOT DETERMINISTIC MODIFIES SQL DATA SQL SECURITY DEFINER
BEGIN
    DECLARE v_lock INT DEFAULT NULL;
    DECLARE v_entry INT DEFAULT NULL;
    IF @@in_transaction = 0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'SupLAN requires caller transaction'; END IF;
    SELECT id INTO v_lock FROM supla_user WHERE id = p_user FOR UPDATE;
    IF v_lock IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unknown SupLAN account'; END IF;
    SELECT a.id INTO v_entry FROM supla_suplan_acl a
        JOIN supla_dev_channel b ON b.id = a.binding_target_channel_id AND b.user_id = a.user_id
            AND b.iodevice_id = a.destination_device_id AND b.type = 2900
        JOIN supla_dev_channel c ON c.id = a.source_channel_id AND c.user_id = a.user_id
            AND c.iodevice_id = a.source_device_id AND c.type = a.source_type AND c.func = a.source_function
        WHERE a.user_id = p_user AND a.destination_device_id = p_destination AND a.source_channel_id = p_source_channel
          AND a.origin = 1 AND a.status = 2 AND a.permissions = 1 AND a.configuration_channel_id = a.source_channel_id
          AND a.binding_target_channel_id = p_target_channel
          AND ((a.configuration_key = 'pumpSwitchChannelId' AND b.func = 960)
            OR (a.configuration_key = 'heatOrColdSourceSwitchChannelId' AND b.func = 970))
        LIMIT 1 FOR UPDATE;
    IF v_entry IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'No exact SupLAN binding'; END IF;
    CALL supla_suplan_peer_demand(p_user, p_destination, p_source_channel);
END
