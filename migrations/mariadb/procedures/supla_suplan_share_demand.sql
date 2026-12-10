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
    SELECT a.id INTO v_entry FROM supla_v_suplan_valid_acl a
        WHERE a.user_id = p_user AND a.destination_device_id = p_destination AND a.source_channel_id = p_source_channel
          AND a.origin = 1
          AND a.binding_target_channel_id = p_target_channel
        LIMIT 1 FOR UPDATE;
    IF v_entry IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'No exact SupLAN binding'; END IF;
    CALL supla_suplan_peer_demand(p_user, p_destination, p_source_channel);
END
