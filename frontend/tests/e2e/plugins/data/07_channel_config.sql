INSERT INTO supla_iodevice (id, location_id, user_id, guid, name, enabled, reg_date, protocol_version, flags)
VALUES (7, 1, 1, 0x67617373656e736f72, 'Gas sensor device', 1, '2026-01-01 00:00:00', 29, 0);

INSERT INTO supla_dev_channel (id, iodevice_id, user_id, channel_number, caption, `type`, func, flist, param1, param2, param3, flags, user_config)
VALUES (1, 7, 1, 0, 'Gas sensor', 1000, 1050, NULL, 0, 0, 0, 0,
        '{"invertedLogic":false,"localAlarmIndication":false}');
