DROP PROCEDURE IF EXISTS `supla_resource_access_pending`;

CREATE PROCEDURE `supla_resource_access_pending`(
    IN p_user INT, IN p_destination INT, IN p_channel INT,
    IN p_permissions INT, IN p_mode INT, IN p_allow BOOLEAN
)
    NOT DETERMINISTIC MODIFIES SQL DATA SQL SECURITY DEFINER
proc: BEGIN
    DECLARE v_done BOOLEAN DEFAULT FALSE;
    DECLARE v_lock INT DEFAULT NULL;
    DECLARE v_source INT DEFAULT NULL;
    DECLARE v_type INT;
    DECLARE v_function INT;
    DECLARE v_source_virtual BOOLEAN;
    DECLARE v_device_virtual BOOLEAN;
    DECLARE v_flags INT;
    DECLARE v_root BIGINT UNSIGNED;
    DECLARE v_channels VARBINARY(512);
    DECLARE v_actions INT;
    DECLARE v_offset INT DEFAULT 1;
    DECLARE v_found BOOLEAN DEFAULT FALSE;
    DECLARE v_entry INT DEFAULT NULL;
    DECLARE v_status INT;
    DECLARE v_old_permissions INT;
    DECLARE v_peer BOOLEAN;
    DECLARE v_old_source INT;
    DECLARE v_old_type INT;
    DECLARE v_old_function INT;
    DECLARE v_grant INT;
    DECLARE v_coverage INT DEFAULT 0;
    DECLARE v_missing INT;
    DECLARE accepted CURSOR FOR
        SELECT a.permissions FROM supla_suplan_acl a
        JOIN supla_dev_channel c ON c.id = a.source_channel_id AND c.user_id = a.user_id
            AND c.iodevice_id = a.source_device_id AND c.type = a.source_type AND c.func = a.source_function AND c.func <> 0
        LEFT JOIN supla_dev_channel b ON b.id = a.binding_target_channel_id
            AND b.user_id = a.user_id AND b.iodevice_id = a.destination_device_id
        LEFT JOIN supla_dev_channel cfg ON cfg.id = a.configuration_channel_id AND cfg.user_id = a.user_id
        WHERE a.user_id = p_user AND a.destination_device_id = p_destination
          AND a.source_channel_id = p_channel AND a.source_device_id = v_source AND a.status = 2
          AND a.permissions BETWEEN 1 AND 7
          AND ((a.origin = 2 AND a.configuration_channel_id IS NULL AND a.configuration_key IS NULL
                  AND a.binding_target_channel_id IS NULL)
              OR (a.origin = 1 AND a.permissions = 1 AND a.configuration_key IS NOT NULL
                  AND ((a.binding_target_channel_id IS NULL AND cfg.iodevice_id = a.destination_device_id)
                    OR (a.binding_target_channel_id IS NOT NULL AND cfg.id = a.source_channel_id))))
          AND ((a.permissions & 4) = 0 OR (c.type = 11000 AND c.func = 700
              AND COALESCE(JSON_LENGTH(JSON_EXTRACT(c.properties, '$.actionTriggerCapabilities')), 0) > 0))
          AND (a.binding_target_channel_id IS NULL OR (b.type = 2900
            AND ((a.configuration_key = 'pumpSwitchChannelId' AND b.func = 960)
              OR (a.configuration_key = 'heatOrColdSourceSwitchChannelId' AND b.func = 970))))
        ORDER BY a.id FOR UPDATE;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_done = TRUE;
    IF @@in_transaction = 0 OR p_permissions IS NULL OR p_permissions NOT BETWEEN 1 AND 7
        OR p_mode IS NULL OR p_mode NOT IN (1, 2) OR (p_mode = 2 AND p_permissions <> 1)
        OR p_allow IS NULL OR p_allow NOT IN (0, 1) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid SupLAN demand';
    END IF;
    SELECT id INTO v_lock FROM supla_user WHERE id = p_user FOR UPDATE;
    IF v_lock IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unknown SupLAN account'; END IF;
    SET v_lock = NULL;
    SELECT id INTO v_lock FROM supla_iodevice WHERE id = p_destination AND user_id = p_user
        AND is_virtual = 0 AND (flags & 524288) <> 0 FOR UPDATE;
    IF v_lock IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid SupLAN destination'; END IF;
    SET v_done = FALSE;
    SELECT c.iodevice_id, c.type, c.func, c.is_virtual, s.is_virtual, s.flags,
        s.suplan_root_epoch, s.suplan_accepted_channels,
        COALESCE(JSON_LENGTH(JSON_EXTRACT(c.properties, '$.actionTriggerCapabilities')), 0)
        INTO v_source, v_type, v_function, v_source_virtual, v_device_virtual, v_flags, v_root, v_channels, v_actions
        FROM supla_dev_channel c JOIN supla_iodevice s ON s.id = c.iodevice_id AND s.user_id = c.user_id
        WHERE c.id = p_channel AND c.user_id = p_user AND c.func <> 0 AND c.iodevice_id <> p_destination FOR UPDATE;
    IF v_source IS NULL OR ((p_permissions & 4) <> 0 AND (v_type <> 11000 OR v_function <> 700 OR v_actions = 0)) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid SupLAN resource';
    END IF;
    IF p_mode = 1 THEN
        WHILE v_offset <= OCTET_LENGTH(v_channels) DO
            IF SUBSTRING(v_channels, v_offset, 4) = UNHEX(LPAD(HEX(p_channel), 8, '0')) THEN SET v_found = TRUE; END IF;
            SET v_offset = v_offset + 4;
        END WHILE;
        IF v_device_virtual <> 0 OR v_source_virtual <> 0 OR (v_flags & 524288) = 0
            OR v_root IS NULL OR v_root NOT BETWEEN 1 AND 4294967294 OR v_channels IS NULL
            OR MOD(OCTET_LENGTH(v_channels), 4) <> 0 OR NOT v_found THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid SupLAN peer resource';
        END IF;
    END IF;
    IF NOT p_allow THEN LEAVE proc; END IF;
    SET v_done = FALSE;
    OPEN accepted;
    coverage_loop: LOOP
        FETCH accepted INTO v_grant;
        IF v_done THEN LEAVE coverage_loop; END IF;
        SET v_coverage = v_coverage | v_grant;
    END LOOP;
    CLOSE accepted;
    IF (v_coverage & 2) <> 0 THEN SET v_coverage = v_coverage | 1; END IF;
    SET v_missing = p_permissions & ~v_coverage;
    IF (v_missing & 2) <> 0 THEN SET v_missing = v_missing & 6; END IF;
    IF v_missing = 0 THEN LEAVE proc; END IF;
    SET v_done = FALSE;
    SELECT id, status, permissions, peer_requested, source_device_id, source_type, source_function
        INTO v_entry, v_status, v_old_permissions, v_peer, v_old_source, v_old_type, v_old_function
        FROM supla_suplan_acl WHERE user_id = p_user AND destination_device_id = p_destination
          AND source_channel_id = p_channel AND open_request = 1 FOR UPDATE;
    IF v_entry IS NULL THEN
        INSERT INTO supla_suplan_acl (user_id, source_device_id, source_channel_id, destination_device_id,
            origin, permissions, status, peer_requested, source_type, source_function, revision, created_at, open_request)
        VALUES (p_user, v_source, p_channel, p_destination, 2, v_missing, 1, p_mode = 1, v_type, v_function, 1, UTC_TIMESTAMP(), 1);
    ELSEIF v_status = 1 THEN
        IF v_old_source <> v_source OR v_old_type <> v_type OR v_old_function <> v_function OR v_peer IS NULL THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Stale SupLAN request';
        END IF;
        SET v_missing = v_old_permissions | v_missing;
        IF (v_missing & 2) <> 0 THEN SET v_missing = v_missing & 6; END IF;
        IF v_missing <> v_old_permissions OR (p_mode = 1 AND NOT v_peer) THEN
            UPDATE supla_suplan_acl SET permissions = v_missing, peer_requested = (v_peer OR p_mode = 1),
                revision = revision + 1 WHERE id = v_entry;
        END IF;
    END IF;
END
