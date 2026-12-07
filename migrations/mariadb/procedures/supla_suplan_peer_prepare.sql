DROP PROCEDURE IF EXISTS `supla_suplan_peer_prepare`;

CREATE PROCEDURE `supla_suplan_peer_prepare`(
    IN p_user INT, IN p_peer INT, IN p_generation BIGINT UNSIGNED, IN p_revision BIGINT UNSIGNED, IN p_root BIGINT UNSIGNED
)
    NOT DETERMINISTIC MODIFIES SQL DATA SQL SECURITY DEFINER
BEGIN
    DECLARE v_lock INT DEFAULT NULL;
    DECLARE v_peer INT DEFAULT NULL;
    IF @@in_transaction = 0 OR p_root IS NULL OR p_root NOT BETWEEN 1 AND 4294967294 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid SupLAN preparation';
    END IF;
    SELECT id INTO v_lock FROM supla_user WHERE id = p_user FOR UPDATE;
    IF v_lock IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unknown SupLAN account'; END IF;
    SELECT a.id INTO v_peer FROM supla_suplan_peer_state a
        JOIN supla_iodevice s ON s.id = a.source_device_id AND s.user_id = a.user_id
        WHERE a.id = p_peer AND a.user_id = p_user AND a.peer_generation = p_generation AND a.acl_revision = p_revision
          AND s.suplan_root_epoch = p_root AND s.suplan_accepted_channels IS NOT NULL
          AND a.lifecycle = 1 AND a.source_removed = 0 AND a.destination_removed = 0 FOR UPDATE;
    IF v_peer IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Stale SupLAN preparation'; END IF;
END
