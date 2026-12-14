DROP PROCEDURE IF EXISTS `supla_suplan_changed_ack`;

CREATE PROCEDURE `supla_suplan_changed_ack`(
    IN p_user INT, IN p_peer INT, IN p_revision BIGINT UNSIGNED
)
    NOT DETERMINISTIC MODIFIES SQL DATA SQL SECURITY DEFINER
BEGIN
    DECLARE v_lock INT DEFAULT NULL;
    IF @@in_transaction = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'SupLAN requires caller transaction';
    END IF;
    SELECT id INTO v_lock FROM supla_user WHERE id = p_user FOR UPDATE;
    IF v_lock IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unknown SupLAN account';
    END IF;
    UPDATE supla_suplan_peer_state SET dirty = 0
        WHERE user_id = p_user AND id = p_peer AND change_revision = p_revision AND dirty = 1;
END
