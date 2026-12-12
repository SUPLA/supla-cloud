DROP PROCEDURE IF EXISTS `supla_suplan_project`;

CREATE PROCEDURE `supla_suplan_project`(
    IN p_user INT, IN p_source INT, IN p_destination INT, IN p_create BOOLEAN
)
    NOT DETERMINISTIC MODIFIES SQL DATA SQL SECURITY DEFINER
proc: BEGIN
    DECLARE v_done BOOLEAN DEFAULT FALSE;
    DECLARE v_lock INT DEFAULT NULL;
    DECLARE v_id INT DEFAULT NULL;
    DECLARE v_source_removed BOOLEAN DEFAULT FALSE;
    DECLARE v_destination_removed BOOLEAN DEFAULT FALSE;
    DECLARE v_channel INT;
    DECLARE v_permissions INT;
    DECLARE v_target INT;
    DECLARE v_pair BINARY(8);
    DECLARE v_previous BINARY(8);
    DECLARE v_bindings VARBINARY(560) DEFAULT NULL;
    DECLARE v_old_bindings VARBINARY(560);
    DECLARE v_current INT DEFAULT 0;
    DECLARE v_union INT DEFAULT 0;
    DECLARE v_count INT DEFAULT 0;
    DECLARE v_offset INT;
    DECLARE v_member BOOLEAN;
    DECLARE v_channels VARBINARY(512);
    DECLARE v_root BIGINT UNSIGNED DEFAULT NULL;
    DECLARE v_acl VARBINARY(534) DEFAULT X'';
    DECLARE v_old VARBINARY(534);
    DECLARE v_lifecycle INT;
    DECLARE v_generation BIGINT UNSIGNED;
    DECLARE v_revision BIGINT UNSIGNED;
    DECLARE v_provisioned BIGINT UNSIGNED;
    DECLARE entries CURSOR FOR
        SELECT a.source_channel_id, a.permissions, a.binding_target_channel_id
        FROM supla_v_suplan_valid_acl a
        JOIN supla_dev_channel c ON c.id = a.source_channel_id AND c.is_virtual = 0
        JOIN supla_iodevice s ON s.id = a.source_device_id AND s.user_id = a.user_id
            AND s.is_virtual = 0 AND (s.flags & 524288) <> 0
        JOIN supla_iodevice d ON d.id = a.destination_device_id AND d.user_id = a.user_id
            AND d.is_virtual = 0 AND (d.flags & 524288) <> 0
        WHERE a.user_id = p_user AND a.source_device_id = p_source
            AND a.destination_device_id = p_destination
            AND v_source_removed = 0 AND v_destination_removed = 0
        ORDER BY a.source_channel_id, a.binding_target_channel_id, a.id FOR UPDATE;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_done = TRUE;

    IF @@in_transaction = 0 OR p_source = p_destination OR p_create IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid SupLAN projection';
    END IF;
    SELECT id INTO v_lock FROM supla_user WHERE id = p_user FOR UPDATE;
    IF v_lock IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unknown SupLAN account';
    END IF;

    SET v_done = FALSE;
    SELECT id, source_removed, destination_removed INTO v_id, v_source_removed, v_destination_removed
        FROM supla_suplan_peer_state
        WHERE user_id = p_user AND source_device_id = p_source AND destination_device_id = p_destination FOR UPDATE;
    SET v_done = FALSE;
    SELECT suplan_root_epoch, suplan_accepted_channels INTO v_root, v_channels
        FROM supla_iodevice WHERE id = p_source AND user_id = p_user FOR UPDATE;
    SET v_done = FALSE;

    OPEN entries;
    entry_loop: LOOP
        FETCH entries INTO v_channel, v_permissions, v_target;
        IF v_done THEN LEAVE entry_loop; END IF;
        SET v_member = FALSE;
        SET v_offset = 1;
        WHILE v_offset <= OCTET_LENGTH(v_channels) DO
            IF SUBSTRING(v_channels, v_offset, 4) = UNHEX(LPAD(HEX(v_channel), 8, '0')) THEN
                SET v_member = TRUE;
            END IF;
            SET v_offset = v_offset + 4;
        END WHILE;
        IF v_root BETWEEN 1 AND 4294967294 AND v_channels IS NOT NULL
            AND MOD(OCTET_LENGTH(v_channels), 4) = 0 AND v_member THEN
            IF v_current <> 0 AND v_current <> v_channel THEN
                SET v_count = v_count + 1;
                IF v_count > 89 THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'SupLAN ACL capacity exceeded';
                END IF;
                SET v_acl = CONCAT(v_acl, X'01', UNHEX(LPAD(HEX(v_current), 8, '0')),
                    UNHEX(LPAD(HEX(IF((v_union & 2) <> 0, v_union & 6, v_union)), 2, '0')));
                SET v_union = 0;
            END IF;
            IF v_target IS NOT NULL THEN
                SET v_pair = UNHEX(CONCAT(LPAD(HEX(v_channel), 8, '0'), LPAD(HEX(v_target), 8, '0')));
                IF NOT (v_previous <=> v_pair) THEN
                    IF OCTET_LENGTH(v_bindings) >= 560 THEN
                        SIGNAL SQLSTATE '45001' SET MESSAGE_TEXT = 'SupLAN binding capacity exceeded';
                    END IF;
                    SET v_bindings = CONCAT(IFNULL(v_bindings, X''), v_pair);
                    SET v_previous = v_pair;
                END IF;
            END IF;
            SET v_current = v_channel;
            SET v_union = v_union | v_permissions;
        END IF;
    END LOOP;
    CLOSE entries;
    IF v_current <> 0 THEN
        SET v_count = v_count + 1;
        IF v_count > 89 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'SupLAN ACL capacity exceeded';
        END IF;
        SET v_acl = CONCAT(v_acl, X'01', UNHEX(LPAD(HEX(v_current), 8, '0')),
            UNHEX(LPAD(HEX(IF((v_union & 2) <> 0, v_union & 6, v_union)), 2, '0')));
    END IF;

    IF v_id IS NULL THEN
        IF NOT p_create OR OCTET_LENGTH(v_acl) = 0 THEN LEAVE proc; END IF;
        INSERT INTO supla_suplan_peer_state (user_id, source_device_id, destination_device_id, canonical_acl)
            VALUES (p_user, p_source, p_destination, X'');
        SET v_id = LAST_INSERT_ID();
    END IF;
    SELECT lifecycle, peer_generation, acl_revision, canonical_acl, canonical_bindings, provisioned_root_epoch
        INTO v_lifecycle, v_generation, v_revision, v_old, v_old_bindings, v_provisioned
        FROM supla_suplan_peer_state WHERE id = v_id FOR UPDATE;
    -- NULL means never managed. Keep an explicit withdrawal for offline Destinations.
    IF v_bindings IS NULL AND v_old_bindings IS NOT NULL AND OCTET_LENGTH(v_acl) > 0 THEN
        SET v_bindings = X'';
    END IF;
    IF v_acl = v_old THEN
        IF NOT (v_bindings <=> v_old_bindings) THEN
            UPDATE supla_suplan_peer_state SET canonical_bindings = v_bindings,
                dirty = 1, change_revision = change_revision + 1 WHERE id = v_id;
        END IF;
        LEAVE proc;
    END IF;
    IF OCTET_LENGTH(v_acl) > 0 AND v_lifecycle <> 1 THEN
        IF v_root IS NOT NULL AND v_root = v_provisioned THEN SET v_generation = v_generation + 1; END IF;
        SET v_revision = 1;
        SET v_lifecycle = 1;
    ELSEIF v_revision = 4294967295 THEN
        SET v_generation = v_generation + 1;
        SET v_revision = 1;
    ELSE
        SET v_revision = v_revision + 1;
    END IF;
    IF v_generation > 4294967295 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'SupLAN generation exhausted';
    END IF;
    IF OCTET_LENGTH(v_acl) = 0 THEN SET v_lifecycle = 2; END IF;
    UPDATE supla_suplan_peer_state SET lifecycle = v_lifecycle, peer_generation = v_generation,
        acl_revision = v_revision, canonical_acl = v_acl, canonical_bindings = v_bindings,
        dirty = 1, change_revision = change_revision + 1,
        source_empty_acked = 0, destination_empty_acked = 0,
        provisioned_root_epoch = IF(OCTET_LENGTH(v_acl) = 0 AND v_root BETWEEN 1 AND 4294967294, v_root, provisioned_root_epoch)
        WHERE id = v_id;
END
