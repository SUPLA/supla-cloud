DROP PROCEDURE IF EXISTS `supla_suplan_observe_root`;

CREATE PROCEDURE `supla_suplan_observe_root`(IN p_user INT, IN p_peer INT)
    NOT DETERMINISTIC MODIFIES SQL DATA SQL SECURITY DEFINER
BEGIN
    DECLARE v_lock INT DEFAULT NULL;
    IF @@in_transaction = 0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'SupLAN requires caller transaction'; END IF;
    SELECT id INTO v_lock FROM supla_user WHERE id = p_user FOR UPDATE;
    IF v_lock IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unknown SupLAN account'; END IF;
    UPDATE supla_suplan_peer_state a LEFT JOIN supla_iodevice s ON s.id = a.source_device_id AND s.user_id = a.user_id
        SET a.source_empty_acked = 1
        WHERE a.user_id = p_user AND a.id = p_peer AND a.lifecycle = 2 AND a.source_empty_acked = 0
          AND (a.source_removed = 1 OR (a.provisioned_root_epoch <> 0 AND s.suplan_root_epoch IS NOT NULL
              AND s.suplan_accepted_channels IS NOT NULL AND s.suplan_root_epoch <> a.provisioned_root_epoch));
    DELETE FROM supla_suplan_peer_state WHERE user_id = p_user AND id = p_peer
        AND source_empty_acked = 1 AND destination_empty_acked = 1 AND (source_removed = 1 OR destination_removed = 1);
    UPDATE supla_suplan_peer_state SET lifecycle = 3 WHERE user_id = p_user AND id = p_peer
        AND source_empty_acked = 1 AND destination_empty_acked = 1;
END
