-- One row per valid accepted contribution. Transport eligibility is checked by the caller.
-- Core consumers should receive SELECT only, never DML privileges on this view.
CREATE OR REPLACE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW `supla_v_suplan_valid_acl` AS
SELECT a.id, a.user_id, a.source_device_id, a.destination_device_id, a.source_channel_id,
       a.permissions, a.origin, a.configuration_channel_id, a.configuration_key, a.binding_target_channel_id
FROM supla_suplan_acl a
JOIN supla_dev_channel c ON c.id = a.source_channel_id AND c.user_id = a.user_id
    AND c.iodevice_id = a.source_device_id AND c.type = a.source_type
    AND c.func = a.source_function AND c.func <> 0
JOIN supla_iodevice s ON s.id = a.source_device_id AND s.user_id = a.user_id
JOIN supla_iodevice d ON d.id = a.destination_device_id AND d.user_id = a.user_id
LEFT JOIN supla_dev_channel b ON b.id = a.binding_target_channel_id
    AND b.user_id = a.user_id AND b.iodevice_id = a.destination_device_id
LEFT JOIN supla_dev_channel cfg ON cfg.id = a.configuration_channel_id AND cfg.user_id = a.user_id
WHERE a.status = 2 AND a.permissions BETWEEN 1 AND 7
    AND ((a.origin = 2 AND a.configuration_channel_id IS NULL AND a.configuration_key IS NULL
            AND a.binding_target_channel_id IS NULL)
        OR (a.origin = 1 AND a.permissions = 1 AND a.configuration_key IS NOT NULL
            AND ((a.binding_target_channel_id IS NULL AND cfg.iodevice_id = a.destination_device_id)
              OR (a.binding_target_channel_id IS NOT NULL AND cfg.id = a.source_channel_id))))
    AND (a.binding_target_channel_id IS NULL OR
        (b.type = 2900 AND ((a.configuration_key = 'pumpSwitchChannelId' AND b.func = 960)
            OR (a.configuration_key = 'heatOrColdSourceSwitchChannelId' AND b.func = 970))))
    AND ((a.permissions & 4) = 0 OR (c.type = 11000 AND c.func = 700
        AND COALESCE(JSON_LENGTH(JSON_EXTRACT(c.properties, '$.actionTriggerCapabilities')), 0) > 0))
