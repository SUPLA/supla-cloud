DROP PROCEDURE IF EXISTS `supla_suplan_peer_distrust`;

CREATE PROCEDURE `supla_suplan_peer_distrust`(
    IN p_user INT, IN p_peer INT, IN p_generation BIGINT UNSIGNED, IN p_revision BIGINT UNSIGNED
)
    NOT DETERMINISTIC MODIFIES SQL DATA SQL SECURITY DEFINER
BEGIN
    DECLARE v_lock INT DEFAULT NULL;
    DECLARE v_peer INT DEFAULT NULL;
    IF @@in_transaction = 0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'SupLAN requires caller transaction'; END IF;
    SELECT id INTO v_lock FROM supla_user WHERE id = p_user FOR UPDATE;
    IF v_lock IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unknown SupLAN account'; END IF;
    SELECT id INTO v_peer FROM supla_suplan_peer_state
        WHERE user_id = p_user AND id = p_peer AND peer_generation = p_generation AND acl_revision = p_revision
          AND peer_generation < 4294967295 AND change_revision < 18446744073709551615 FOR UPDATE;
    IF v_peer IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Stale or exhausted SupLAN distrust'; END IF;
    UPDATE supla_suplan_peer_state SET peer_generation = peer_generation + 1, acl_revision = 1,
        source_empty_acked = 0, destination_empty_acked = 0, dirty = 1, change_revision = change_revision + 1
        WHERE id = v_peer;
END
