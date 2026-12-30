-- mysqldump -h 127.0.0.1 --routines -u root --no-data -p supla | sed 's/ AUTO_INCREMENT=[0-9]*//g' > frontend/tests/e2e/plugins/data/schema.sql
--
/*M!999999\- enable the sandbox mode */
-- MariaDB dump 10.19-11.8.6-MariaDB, for debian-linux-gnu (x86_64)
--
-- Host: 127.0.0.1    Database: supla
-- ------------------------------------------------------
-- Server version	12.3.3-MariaDB-ubu2404

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*M!100616 SET @OLD_NOTE_VERBOSITY=@@NOTE_VERBOSITY, NOTE_VERBOSITY=0 */;

--
-- Table structure for table `esp_update`
--

DROP TABLE IF EXISTS `esp_update`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `esp_update`
(
    `id`                      int(11) NOT NULL AUTO_INCREMENT,
    `device_id`               int(11) NOT NULL,
    `device_name`             varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
    `platform`                tinyint(4) NOT NULL,
    `latest_software_version` varchar(20) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci  NOT NULL,
    `fparam1`                 int(11) NOT NULL,
    `fparam2`                 int(11) NOT NULL,
    `fparam3`                 int(11) NOT NULL DEFAULT 0,
    `fparam4`                 int(11) NOT NULL DEFAULT 0,
    `protocols`               tinyint(4) NOT NULL,
    `host`                    varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
    `port`                    int(11) NOT NULL,
    `path`                    varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
    `is_synced`               tinyint(4) NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY                       `device_name` (`device_name`),
    KEY                       `latest_software_version` (`latest_software_version`),
    KEY                       `fparam1` (`fparam1`),
    KEY                       `fparam2` (`fparam2`),
    KEY                       `platform` (`platform`),
    KEY                       `device_id` (`device_id`),
    KEY                       `fparam3` (`fparam3`),
    KEY                       `fparam4` (`fparam4`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `esp_update_log`
--

DROP TABLE IF EXISTS `esp_update_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `esp_update_log`
(
    `date`      datetime NOT NULL,
    `device_id` int(11) NOT NULL,
    `platform`  tinyint(4) NOT NULL,
    `fparam1`   int(11) NOT NULL,
    `fparam2`   int(11) NOT NULL,
    `fparam3`   int(11) NOT NULL,
    `fparam4`   int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `migration_versions`
--

DROP TABLE IF EXISTS `migration_versions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `migration_versions`
(
    `version`        varchar(191) NOT NULL,
    `executed_at`    datetime DEFAULT NULL,
    `execution_time` int(11) DEFAULT NULL,
    PRIMARY KEY (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_accessid`
--

DROP TABLE IF EXISTS `supla_accessid`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_accessid`
(
    `id`           int(11) NOT NULL AUTO_INCREMENT,
    `user_id`      int(11) NOT NULL,
    `password`     varchar(32) NOT NULL,
    `caption`      varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    `enabled`      tinyint(1) NOT NULL,
    `active_from`  datetime                                                      DEFAULT NULL COMMENT '(DC2Type:utcdatetime)',
    `active_to`    datetime                                                      DEFAULT NULL COMMENT '(DC2Type:utcdatetime)',
    `active_hours` varchar(768)                                                  DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY            `IDX_A5549B6CA76ED395` (`user_id`),
    CONSTRAINT `FK_A5549B6CA76ED395` FOREIGN KEY (`user_id`) REFERENCES `supla_user` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_amazon_alexa`
--

DROP TABLE IF EXISTS `supla_amazon_alexa`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_amazon_alexa`
(
    `id`            int(11) NOT NULL AUTO_INCREMENT,
    `user_id`       int(11) NOT NULL,
    `reg_date`      datetime      NOT NULL COMMENT '(DC2Type:utcdatetime)',
    `access_token`  varchar(1024) NOT NULL,
    `expires_at`    datetime      NOT NULL COMMENT '(DC2Type:utcdatetime)',
    `refresh_token` varchar(1024) NOT NULL,
    `region`        varchar(5) DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `UNIQ_290228F0A76ED395` (`user_id`),
    CONSTRAINT `FK_290228F0A76ED395` FOREIGN KEY (`user_id`) REFERENCES `supla_user` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_audit`
--

DROP TABLE IF EXISTS `supla_audit`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_audit`
(
    `id`         int(11) NOT NULL AUTO_INCREMENT,
    `user_id`    int(11) DEFAULT NULL,
    `event`      smallint(5) unsigned NOT NULL,
    `created_at` datetime NOT NULL COMMENT '(DC2Type:utcdatetime)',
    `text_param` varchar(255) DEFAULT NULL,
    `int_param`  int(11) DEFAULT NULL,
    `ip`         binary(16) DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY          `IDX_EFE348F4A76ED395` (`user_id`),
    KEY          `supla_audit_event_idx` (`event`),
    KEY          `supla_audit_created_at_idx` (`created_at`),
    KEY          `supla_audit_int_param` (`int_param`),
    KEY          `supla_audit_ip_idx` (`ip`),
    CONSTRAINT `FK_EFE348F4A76ED395` FOREIGN KEY (`user_id`) REFERENCES `supla_user` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_auto_gate_closing`
--

DROP TABLE IF EXISTS `supla_auto_gate_closing`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_auto_gate_closing`
(
    `channel_id`      int(11) NOT NULL,
    `user_id`         int(11) NOT NULL,
    `enabled`         tinyint(1) NOT NULL DEFAULT 0,
    `active_from`     datetime     DEFAULT NULL COMMENT '(DC2Type:utcdatetime)',
    `active_to`       datetime     DEFAULT NULL COMMENT '(DC2Type:utcdatetime)',
    `active_hours`    varchar(768) DEFAULT NULL,
    `max_time_open`   int(11) NOT NULL,
    `seconds_open`    int(11) DEFAULT NULL,
    `closing_attempt` datetime     DEFAULT NULL COMMENT '(DC2Type:utcdatetime)',
    `last_seen_open`  datetime     DEFAULT NULL COMMENT '(DC2Type:utcdatetime)',
    PRIMARY KEY (`channel_id`),
    KEY               `IDX_E176CB9FA76ED395` (`user_id`),
    CONSTRAINT `FK_E176CB9F72F5A1AA` FOREIGN KEY (`channel_id`) REFERENCES `supla_dev_channel` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_E176CB9FA76ED395` FOREIGN KEY (`user_id`) REFERENCES `supla_user` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_calcfg_queue`
--

DROP TABLE IF EXISTS `supla_calcfg_queue`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_calcfg_queue`
(
    `iodevice_id` int(11) NOT NULL,
    `user_id`     int(11) NOT NULL,
    `queue`       longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    `valid_until` datetime DEFAULT NULL COMMENT '(DC2Type:utcdatetime)',
    `updated_at`  datetime NOT NULL COMMENT '(DC2Type:utcdatetime)',
    PRIMARY KEY (`iodevice_id`),
    KEY           `IDX_CALCFG_QUEUE_USER` (`user_id`),
    CONSTRAINT `FK_CALCFG_QUEUE_DEVICE` FOREIGN KEY (`iodevice_id`) REFERENCES `supla_iodevice` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_CALCFG_QUEUE_USER` FOREIGN KEY (`user_id`) REFERENCES `supla_user` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_client`
--

DROP TABLE IF EXISTS `supla_client`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_client`
(
    `id`                     int(11) NOT NULL AUTO_INCREMENT,
    `access_id`              int(11) DEFAULT NULL,
    `guid`                   varbinary(16) NOT NULL,
    `name`                   varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    `enabled`                tinyint(1) NOT NULL,
    `reg_ipv4`               int(10) unsigned DEFAULT NULL COMMENT '(DC2Type:ipaddress)',
    `reg_date`               datetime    NOT NULL COMMENT '(DC2Type:utcdatetime)',
    `last_access_ipv4`       int(10) unsigned DEFAULT NULL COMMENT '(DC2Type:ipaddress)',
    `last_access_date`       datetime    NOT NULL COMMENT '(DC2Type:utcdatetime)',
    `software_version`       varchar(20) NOT NULL,
    `protocol_version`       int(11) NOT NULL,
    `user_id`                int(11) NOT NULL,
    `auth_key`               varchar(64)                                                   DEFAULT NULL,
    `caption`                varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    `disable_after_date`     datetime                                                      DEFAULT NULL COMMENT '(DC2Type:utcdatetime)',
    `push_token`             varchar(255)                                                  DEFAULT NULL,
    `push_token_update_time` datetime                                                      DEFAULT NULL,
    `platform`               tinyint(3) unsigned DEFAULT NULL COMMENT '(DC2Type:tinyint)',
    `app_id`                 int(11) NOT NULL DEFAULT 0,
    `devel_env`              tinyint(1) NOT NULL DEFAULT 0,
    `profile_name`           varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci  DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `UNIQUE_CLIENTAPP` (`user_id`,`guid`),
    KEY                      `IDX_5430007F4FEA67CF` (`access_id`),
    KEY                      `IDX_5430007FA76ED395` (`user_id`),
    CONSTRAINT `FK_5430007F4FEA67CF` FOREIGN KEY (`access_id`) REFERENCES `supla_accessid` (`id`) ON DELETE SET NULL,
    CONSTRAINT `FK_5430007FA76ED395` FOREIGN KEY (`user_id`) REFERENCES `supla_user` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_dev_channel`
--

DROP TABLE IF EXISTS `supla_dev_channel`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_dev_channel`
(
    `id`               int(11) NOT NULL AUTO_INCREMENT,
    `iodevice_id`      int(11) NOT NULL,
    `user_id`          int(11) NOT NULL,
    `channel_number`   int(11) NOT NULL,
    `caption`          varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    `type`             int(11) NOT NULL,
    `func`             int(11) NOT NULL,
    `flist`            int(11) DEFAULT NULL,
    `param1`           int(11) NOT NULL,
    `param2`           int(11) NOT NULL,
    `param3`           int(11) NOT NULL,
    `text_param1`      varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    `text_param2`      varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    `text_param3`      varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    `alt_icon`         int(11) DEFAULT NULL,
    `hidden`           tinyint(1) NOT NULL DEFAULT 0,
    `location_id`      int(11) DEFAULT NULL,
    `flags`            bigint(20) unsigned DEFAULT NULL,
    `user_icon_id`     int(11) DEFAULT NULL,
    `user_config`      text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    `param4`           int(11) NOT NULL DEFAULT 0,
    `properties`       text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    `sub_device_id`    smallint(5) unsigned NOT NULL DEFAULT 0,
    `conflict_details` varchar(256) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    `checksum`         char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL       DEFAULT '',
    `is_virtual`       tinyint(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `UNIQUE_CHANNEL` (`iodevice_id`,`channel_number`),
    KEY                `IDX_81E928C9125F95D6` (`iodevice_id`),
    KEY                `IDX_81E928C9A76ED395` (`user_id`),
    KEY                `IDX_81E928C964D218E` (`location_id`),
    KEY                `IDX_81E928C9CB4C938` (`user_icon_id`),
    KEY                `supla_dev_channel_param1_idx` (`param1`),
    KEY                `supla_dev_channel_param2_idx` (`param2`),
    KEY                `supla_dev_channel_param3_idx` (`param3`),
    KEY                `supla_dev_channel_param4_idx` (`param4`),
    CONSTRAINT `FK_81E928C9125F95D6` FOREIGN KEY (`iodevice_id`) REFERENCES `supla_iodevice` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_81E928C964D218E` FOREIGN KEY (`location_id`) REFERENCES `supla_location` (`id`),
    CONSTRAINT `FK_81E928C9A76ED395` FOREIGN KEY (`user_id`) REFERENCES `supla_user` (`id`),
    CONSTRAINT `FK_81E928C9CB4C938` FOREIGN KEY (`user_icon_id`) REFERENCES `supla_user_icons` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`%`*/ /*!50003 TRIGGER update_checksum_on_dev_channel_insert
    BEFORE INSERT
    ON supla_dev_channel
    FOR EACH ROW
BEGIN
    SET NEW.checksum = supla_calculate_channel_checksum(
            NEW.`caption`,
            NEW.`func`,
            NEW.`flist`,
            NEW.`param1`,
            NEW.`param2`,
            NEW.`param3`,
            NEW.`param4`,
            NEW.`text_param1`,
            NEW.`text_param2`,
            NEW.`text_param3`,
            NEW.`alt_icon`,
            NEW.`hidden`,
            NEW.`location_id`,
            NEW.`flags`,
            NEW.`user_icon_id`,
            NEW.`user_config`,
            NEW.`properties`,
            NEW.`sub_device_id`,
            NEW.`conflict_details`
                       );
end */;;
DELIMITER;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`%`*/ /*!50003 TRIGGER update_checksum_on_dev_channel_update
    BEFORE UPDATE
    ON supla_dev_channel
    FOR EACH ROW
BEGIN
    SET NEW.checksum = supla_calculate_channel_checksum(
            NEW.`caption`,
            NEW.`func`,
            NEW.`flist`,
            NEW.`param1`,
            NEW.`param2`,
            NEW.`param3`,
            NEW.`param4`,
            NEW.`text_param1`,
            NEW.`text_param2`,
            NEW.`text_param3`,
            NEW.`alt_icon`,
            NEW.`hidden`,
            NEW.`location_id`,
            NEW.`flags`,
            NEW.`user_icon_id`,
            NEW.`user_config`,
            NEW.`properties`,
            NEW.`sub_device_id`,
            NEW.`conflict_details`
                       );
end */;;
DELIMITER;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `supla_dev_channel_extended_value`
--

DROP TABLE IF EXISTS `supla_dev_channel_extended_value`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_dev_channel_extended_value`
(
    `channel_id`  int(11) NOT NULL,
    `user_id`     int(11) NOT NULL,
    `update_time` datetime DEFAULT NULL COMMENT '(DC2Type:utcdatetime)',
    `type`        tinyint(4) NOT NULL COMMENT '(DC2Type:tinyint)',
    `value`       varbinary(1024) DEFAULT NULL,
    PRIMARY KEY (`channel_id`),
    KEY           `IDX_3207F134A76ED395` (`user_id`),
    CONSTRAINT `FK_3207F13472F5A1AA` FOREIGN KEY (`channel_id`) REFERENCES `supla_dev_channel` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_3207F134A76ED395` FOREIGN KEY (`user_id`) REFERENCES `supla_user` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_dev_channel_group`
--

DROP TABLE IF EXISTS `supla_dev_channel_group`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_dev_channel_group`
(
    `id`           int(11) NOT NULL AUTO_INCREMENT,
    `user_id`      int(11) NOT NULL,
    `caption`      varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    `func`         int(11) NOT NULL,
    `hidden`       tinyint(1) NOT NULL DEFAULT 0,
    `location_id`  int(11) NOT NULL,
    `alt_icon`     int(11) DEFAULT NULL,
    `user_icon_id` int(11) DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY            `IDX_6B2EFCE5A76ED395` (`user_id`),
    KEY            `IDX_6B2EFCE564D218E` (`location_id`),
    KEY            `IDX_6B2EFCE5CB4C938` (`user_icon_id`),
    CONSTRAINT `FK_6B2EFCE564D218E` FOREIGN KEY (`location_id`) REFERENCES `supla_location` (`id`),
    CONSTRAINT `FK_6B2EFCE5A76ED395` FOREIGN KEY (`user_id`) REFERENCES `supla_user` (`id`),
    CONSTRAINT `FK_6B2EFCE5CB4C938` FOREIGN KEY (`user_icon_id`) REFERENCES `supla_user_icons` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_dev_channel_state`
--

DROP TABLE IF EXISTS `supla_dev_channel_state`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_dev_channel_state`
(
    `channel_id`  int(11) NOT NULL,
    `user_id`     int(11) NOT NULL,
    `update_time` datetime DEFAULT NULL COMMENT '(DC2Type:utcdatetime)',
    `state`       text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    PRIMARY KEY (`channel_id`),
    KEY           `IDX_A57D6ADBA76ED395` (`user_id`),
    CONSTRAINT `FK_A57D6ADB72F5A1AA` FOREIGN KEY (`channel_id`) REFERENCES `supla_dev_channel` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_A57D6ADBA76ED395` FOREIGN KEY (`user_id`) REFERENCES `supla_user` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_dev_channel_value`
--

DROP TABLE IF EXISTS `supla_dev_channel_value`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_dev_channel_value`
(
    `channel_id`  int(11) NOT NULL,
    `update_time` datetime DEFAULT NULL COMMENT '(DC2Type:utcdatetime)',
    `valid_to`    datetime DEFAULT NULL COMMENT '(DC2Type:utcdatetime)',
    `value`       varbinary(8) NOT NULL,
    `user_id`     int(11) NOT NULL,
    PRIMARY KEY (`channel_id`),
    KEY           `IDX_1B99E014A76ED395` (`user_id`),
    CONSTRAINT `FK_1B99E01472F5A1AA` FOREIGN KEY (`channel_id`) REFERENCES `supla_dev_channel` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_1B99E014A76ED395` FOREIGN KEY (`user_id`) REFERENCES `supla_user` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_direct_link`
--

DROP TABLE IF EXISTS `supla_direct_link`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_direct_link`
(
    `id`               int(11) NOT NULL AUTO_INCREMENT,
    `user_id`          int(11) NOT NULL,
    `channel_id`       int(11) DEFAULT NULL,
    `channel_group_id` int(11) DEFAULT NULL,
    `slug`             varchar(255) NOT NULL,
    `caption`          varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    `allowed_actions`  varchar(255) NOT NULL,
    `active_from`      datetime                                                      DEFAULT NULL COMMENT '(DC2Type:utcdatetime)',
    `active_to`        datetime                                                      DEFAULT NULL COMMENT '(DC2Type:utcdatetime)',
    `executions_limit` int(11) DEFAULT NULL,
    `last_used`        datetime                                                      DEFAULT NULL COMMENT '(DC2Type:utcdatetime)',
    `last_ipv4`        int(10) unsigned DEFAULT NULL COMMENT '(DC2Type:ipaddress)',
    `enabled`          tinyint(1) NOT NULL,
    `disable_http_get` tinyint(1) NOT NULL DEFAULT 0,
    `scene_id`         int(11) DEFAULT NULL,
    `schedule_id`      int(11) DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY                `IDX_6AE7809FA76ED395` (`user_id`),
    KEY                `IDX_6AE7809F72F5A1AA` (`channel_id`),
    KEY                `IDX_6AE7809F89E4AAEE` (`channel_group_id`),
    KEY                `IDX_6AE7809F166053B4` (`scene_id`),
    KEY                `IDX_6AE7809FA40BC2D5` (`schedule_id`),
    CONSTRAINT `FK_6AE7809F166053B4` FOREIGN KEY (`scene_id`) REFERENCES `supla_scene` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_6AE7809F72F5A1AA` FOREIGN KEY (`channel_id`) REFERENCES `supla_dev_channel` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_6AE7809F89E4AAEE` FOREIGN KEY (`channel_group_id`) REFERENCES `supla_dev_channel_group` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_6AE7809FA40BC2D5` FOREIGN KEY (`schedule_id`) REFERENCES `supla_schedule` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_6AE7809FA76ED395` FOREIGN KEY (`user_id`) REFERENCES `supla_user` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_em_current_log`
--

DROP TABLE IF EXISTS `supla_em_current_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_em_current_log`
(
    `channel_id` int(11) NOT NULL,
    `date`       datetime      NOT NULL COMMENT '(DC2Type:stringdatetime)',
    `phase_no`   tinyint(4) NOT NULL COMMENT '(DC2Type:tinyint)',
    `min`        decimal(6, 3) NOT NULL,
    `max`        decimal(6, 3) NOT NULL,
    `avg`        decimal(6, 3) NOT NULL,
    PRIMARY KEY (`channel_id`, `date`, `phase_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_em_log`
--

DROP TABLE IF EXISTS `supla_em_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_em_log`
(
    `channel_id`   int(11) NOT NULL,
    `date`         datetime NOT NULL COMMENT '(DC2Type:stringdatetime)',
    `phase1_fae`   bigint(20) DEFAULT NULL,
    `phase1_rae`   bigint(20) DEFAULT NULL,
    `phase1_fre`   bigint(20) DEFAULT NULL,
    `phase1_rre`   bigint(20) DEFAULT NULL,
    `phase2_fae`   bigint(20) DEFAULT NULL,
    `phase2_rae`   bigint(20) DEFAULT NULL,
    `phase2_fre`   bigint(20) DEFAULT NULL,
    `phase2_rre`   bigint(20) DEFAULT NULL,
    `phase3_fae`   bigint(20) DEFAULT NULL,
    `phase3_rae`   bigint(20) DEFAULT NULL,
    `phase3_fre`   bigint(20) DEFAULT NULL,
    `phase3_rre`   bigint(20) DEFAULT NULL,
    `fae_balanced` bigint(20) DEFAULT NULL,
    `rae_balanced` bigint(20) DEFAULT NULL,
    PRIMARY KEY (`channel_id`, `date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_em_power_active_log`
--

DROP TABLE IF EXISTS `supla_em_power_active_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_em_power_active_log`
(
    `channel_id` int(11) NOT NULL,
    `date`       datetime       NOT NULL COMMENT '(DC2Type:stringdatetime)',
    `phase_no`   tinyint(4) NOT NULL COMMENT '(DC2Type:tinyint)',
    `min`        decimal(11, 5) NOT NULL,
    `max`        decimal(11, 5) NOT NULL,
    `avg`        decimal(11, 5) NOT NULL,
    PRIMARY KEY (`channel_id`, `date`, `phase_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_em_voltage_aberration_log`
--

DROP TABLE IF EXISTS `supla_em_voltage_aberration_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_em_voltage_aberration_log`
(
    `channel_id`           int(11) NOT NULL,
    `date`                 datetime      NOT NULL COMMENT '(DC2Type:stringdatetime)',
    `phase_no`             tinyint(4) NOT NULL COMMENT '(DC2Type:tinyint)',
    `count_total`          int(11) NOT NULL,
    `count_above`          int(11) NOT NULL,
    `count_below`          int(11) NOT NULL,
    `sec_above`            int(11) NOT NULL,
    `sec_below`            int(11) NOT NULL,
    `max_sec_above`        int(11) NOT NULL,
    `max_sec_below`        int(11) NOT NULL,
    `min_voltage`          decimal(7, 2) NOT NULL,
    `max_voltage`          decimal(7, 2) NOT NULL,
    `avg_voltage`          decimal(7, 2) NOT NULL,
    `measurement_time_sec` int(11) NOT NULL,
    PRIMARY KEY (`channel_id`, `date`, `phase_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_em_voltage_log`
--

DROP TABLE IF EXISTS `supla_em_voltage_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_em_voltage_log`
(
    `channel_id` int(11) NOT NULL,
    `date`       datetime      NOT NULL COMMENT '(DC2Type:stringdatetime)',
    `phase_no`   tinyint(4) NOT NULL COMMENT '(DC2Type:tinyint)',
    `min`        decimal(5, 2) NOT NULL,
    `max`        decimal(5, 2) NOT NULL,
    `avg`        decimal(5, 2) NOT NULL,
    PRIMARY KEY (`channel_id`, `date`, `phase_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_email_notifications`
--

DROP TABLE IF EXISTS `supla_email_notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_email_notifications`
(
    `id`           bigint(20) NOT NULL AUTO_INCREMENT,
    `body`         longtext     NOT NULL,
    `headers`      longtext     NOT NULL,
    `queue_name`   varchar(190) NOT NULL,
    `created_at`   datetime     NOT NULL,
    `available_at` datetime     NOT NULL,
    `delivered_at` datetime DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY            `IDX_7C77A74CFB7336F0` (`queue_name`),
    KEY            `IDX_7C77A74CE3BD61CE` (`available_at`),
    KEY            `IDX_7C77A74C16BA31DB` (`delivered_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_energy_price_log`
--

DROP TABLE IF EXISTS `supla_energy_price_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_energy_price_log`
(
    `date_from`      datetime NOT NULL COMMENT '(DC2Type:stringdatetime)',
    `date_to`        datetime NOT NULL COMMENT '(DC2Type:stringdatetime)',
    `rce`            decimal(8, 4) DEFAULT NULL,
    `fixing1`        decimal(8, 4) DEFAULT NULL,
    `fixing2`        decimal(8, 4) DEFAULT NULL,
    `pdgsz`          tinyint(1) DEFAULT NULL COMMENT '(DC2Type:tinyint)',
    `fixing1_hourly` decimal(8, 4) DEFAULT NULL,
    `fixing2_hourly` decimal(8, 4) DEFAULT NULL,
    PRIMARY KEY (`date_from`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_google_home`
--

DROP TABLE IF EXISTS `supla_google_home`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_google_home`
(
    `id`           int(11) NOT NULL AUTO_INCREMENT,
    `user_id`      int(11) NOT NULL,
    `reg_date`     datetime NOT NULL COMMENT '(DC2Type:utcdatetime)',
    `access_token` varchar(255) DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `UNIQ_98090074A76ED395` (`user_id`),
    CONSTRAINT `FK_98090074A76ED395` FOREIGN KEY (`user_id`) REFERENCES `supla_user` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_gp_measurement_log`
--

DROP TABLE IF EXISTS `supla_gp_measurement_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_gp_measurement_log`
(
    `channel_id` int(11) NOT NULL,
    `date`       datetime NOT NULL COMMENT '(DC2Type:stringdatetime)',
    `open_value` double NOT NULL,
    `close_value` double NOT NULL,
    `avg_value` double NOT NULL,
    `max_value` double NOT NULL,
    `min_value` double NOT NULL,
    PRIMARY KEY (`channel_id`, `date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_gp_meter_log`
--

DROP TABLE IF EXISTS `supla_gp_meter_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_gp_meter_log`
(
    `channel_id` int(11) NOT NULL,
    `date`       datetime NOT NULL COMMENT '(DC2Type:stringdatetime)',
    `value` double NOT NULL,
    PRIMARY KEY (`channel_id`, `date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_ic_log`
--

DROP TABLE IF EXISTS `supla_ic_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_ic_log`
(
    `channel_id`       int(11) NOT NULL,
    `date`             datetime NOT NULL COMMENT '(DC2Type:stringdatetime)',
    `counter`          bigint(20) NOT NULL,
    `calculated_value` bigint(20) NOT NULL,
    PRIMARY KEY (`channel_id`, `date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_iodevice`
--

DROP TABLE IF EXISTS `supla_iodevice`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_iodevice`
(
    `id`                       int(11) NOT NULL AUTO_INCREMENT,
    `location_id`              int(11) NOT NULL,
    `user_id`                  int(11) NOT NULL,
    `guid`                     varbinary(16) NOT NULL,
    `name`                     varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci  DEFAULT NULL,
    `enabled`                  tinyint(1) NOT NULL,
    `comment`                  varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci  DEFAULT NULL,
    `reg_date`                 datetime                                       NOT NULL COMMENT '(DC2Type:utcdatetime)',
    `reg_ipv4`                 int(10) unsigned DEFAULT NULL COMMENT '(DC2Type:ipaddress)',
    `last_connected`           datetime                                                       DEFAULT NULL COMMENT '(DC2Type:utcdatetime)',
    `last_ipv4`                int(10) unsigned DEFAULT NULL COMMENT '(DC2Type:ipaddress)',
    `software_version`         varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci   DEFAULT NULL,
    `protocol_version`         int(11) NOT NULL,
    `original_location_id`     int(11) DEFAULT NULL,
    `auth_key`                 varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci   DEFAULT NULL,
    `flags`                    int(11) DEFAULT NULL,
    `manufacturer_id`          smallint(6) DEFAULT NULL,
    `product_id`               smallint(6) DEFAULT NULL,
    `user_config`              varchar(4096) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    `properties`               varchar(2048) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    `channel_addition_blocked` tinyint(1) NOT NULL DEFAULT 0,
    `pairing_result`           varchar(512) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci  DEFAULT NULL,
    `is_virtual`               tinyint(1) NOT NULL DEFAULT 0,
    `checksum`                 char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL        DEFAULT '',
    `suplan_root_epoch`        int(10) unsigned DEFAULT NULL,
    `suplan_accepted_channels` varbinary(512) DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `UNIQUE_USER_GUID` (`user_id`,`guid`),
    KEY                        `IDX_793D49D64D218E` (`location_id`),
    KEY                        `IDX_793D49DA76ED395` (`user_id`),
    KEY                        `IDX_793D49DF142C1A4` (`original_location_id`),
    CONSTRAINT `FK_793D49D64D218E` FOREIGN KEY (`location_id`) REFERENCES `supla_location` (`id`),
    CONSTRAINT `FK_793D49DA76ED395` FOREIGN KEY (`user_id`) REFERENCES `supla_user` (`id`),
    CONSTRAINT `FK_793D49DF142C1A4` FOREIGN KEY (`original_location_id`) REFERENCES `supla_location` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`%`*/ /*!50003 TRIGGER update_checksum_on_device_insert
    BEFORE INSERT
    ON supla_iodevice
    FOR EACH ROW
BEGIN
    SET NEW.checksum = supla_calculate_device_checksum(
            NEW.`location_id`,
            NEW.`name`,
            NEW.`enabled`,
            NEW.`comment`,
            NEW.`last_ipv4`,
            NEW.`software_version`,
            NEW.`protocol_version`,
            NEW.`flags`,
            NEW.`user_config`,
            NEW.`properties`
                       );
end */;;
DELIMITER;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`%`*/ /*!50003 TRIGGER update_checksum_on_device_update
    BEFORE UPDATE
    ON supla_iodevice
    FOR EACH ROW
BEGIN
    SET NEW.checksum = supla_calculate_device_checksum(
            NEW.`location_id`,
            NEW.`name`,
            NEW.`enabled`,
            NEW.`comment`,
            NEW.`last_ipv4`,
            NEW.`software_version`,
            NEW.`protocol_version`,
            NEW.`flags`,
            NEW.`user_config`,
            NEW.`properties`
                       );
end */;;
DELIMITER;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `supla_location`
--

DROP TABLE IF EXISTS `supla_location`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_location`
(
    `id`       int(11) NOT NULL AUTO_INCREMENT,
    `user_id`  int(11) NOT NULL,
    `password` varchar(32) NOT NULL,
    `caption`  varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    `enabled`  tinyint(1) NOT NULL,
    PRIMARY KEY (`id`),
    KEY        `IDX_3698128EA76ED395` (`user_id`),
    CONSTRAINT `FK_3698128EA76ED395` FOREIGN KEY (`user_id`) REFERENCES `supla_user` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_oauth_access_tokens`
--

DROP TABLE IF EXISTS `supla_oauth_access_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_oauth_access_tokens`
(
    `id`                           int(11) NOT NULL AUTO_INCREMENT,
    `client_id`                    int(11) DEFAULT NULL,
    `user_id`                      int(11) DEFAULT NULL,
    `token`                        varchar(255)  NOT NULL,
    `expires_at`                   int(11) DEFAULT NULL,
    `scope`                        varchar(2000) NOT NULL,
    `name`                         varchar(100) DEFAULT NULL,
    `access_id`                    int(11) DEFAULT NULL,
    `api_client_authorization_id`  int(11) DEFAULT NULL,
    `issued_with_refresh_token_id` int(11) DEFAULT NULL,
    `issuer_ip`                    int(10) unsigned DEFAULT NULL COMMENT '(DC2Type:ipaddress)',
    `issuer_browser_string`        varchar(255) DEFAULT NULL,
    `issued_for`                   varchar(255) DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `UNIQ_2402564B5F37A13B` (`token`),
    KEY                            `IDX_2402564B19EB6921` (`client_id`),
    KEY                            `IDX_2402564BA76ED395` (`user_id`),
    KEY                            `IDX_2402564B4FEA67CF` (`access_id`),
    KEY                            `IDX_2402564BCA22CF77` (`api_client_authorization_id`),
    KEY                            `IDX_2402564BD2B4D7C8` (`issued_with_refresh_token_id`),
    CONSTRAINT `FK_2402564B19EB6921` FOREIGN KEY (`client_id`) REFERENCES `supla_oauth_clients` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_2402564B4FEA67CF` FOREIGN KEY (`access_id`) REFERENCES `supla_accessid` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_2402564BA76ED395` FOREIGN KEY (`user_id`) REFERENCES `supla_user` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_2402564BCA22CF77` FOREIGN KEY (`api_client_authorization_id`) REFERENCES `supla_oauth_client_authorizations` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_2402564BD2B4D7C8` FOREIGN KEY (`issued_with_refresh_token_id`) REFERENCES `supla_oauth_refresh_tokens` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_oauth_auth_codes`
--

DROP TABLE IF EXISTS `supla_oauth_auth_codes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_oauth_auth_codes`
(
    `id`                  int(11) NOT NULL AUTO_INCREMENT,
    `client_id`           int(11) NOT NULL,
    `user_id`             int(11) NOT NULL,
    `token`               varchar(255) NOT NULL,
    `redirect_uri`        longtext     NOT NULL,
    `expires_at`          int(11) DEFAULT NULL,
    `scope`               varchar(255) DEFAULT NULL,
    `codeChallenge`       varchar(128) DEFAULT NULL,
    `codeChallengeMethod` varchar(20)  DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `UNIQ_48E00E5D5F37A13B` (`token`),
    KEY                   `IDX_48E00E5D19EB6921` (`client_id`),
    KEY                   `IDX_48E00E5DA76ED395` (`user_id`),
    CONSTRAINT `FK_48E00E5D19EB6921` FOREIGN KEY (`client_id`) REFERENCES `supla_oauth_clients` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_48E00E5DA76ED395` FOREIGN KEY (`user_id`) REFERENCES `supla_user` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_oauth_client_authorizations`
--

DROP TABLE IF EXISTS `supla_oauth_client_authorizations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_oauth_client_authorizations`
(
    `id`                        int(11) NOT NULL AUTO_INCREMENT,
    `user_id`                   int(11) NOT NULL,
    `client_id`                 int(11) NOT NULL,
    `scope`                     varchar(2000) NOT NULL,
    `authorization_date`        datetime      NOT NULL COMMENT '(DC2Type:utcdatetime)',
    `mqtt_broker_auth_password` varchar(128) DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `UNIQUE_USER_CLIENT` (`user_id`,`client_id`),
    KEY                         `IDX_6B787396A76ED395` (`user_id`),
    KEY                         `IDX_6B78739619EB6921` (`client_id`),
    CONSTRAINT `FK_6B78739619EB6921` FOREIGN KEY (`client_id`) REFERENCES `supla_oauth_clients` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_6B787396A76ED395` FOREIGN KEY (`user_id`) REFERENCES `supla_user` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_oauth_clients`
--

DROP TABLE IF EXISTS `supla_oauth_clients`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_oauth_clients`
(
    `id`                  int(11) NOT NULL AUTO_INCREMENT,
    `random_id`           varchar(255) NOT NULL,
    `redirect_uris`       longtext     NOT NULL COMMENT '(DC2Type:array)',
    `secret`              varchar(255) NOT NULL,
    `allowed_grant_types` longtext     NOT NULL COMMENT '(DC2Type:array)',
    `type`                int(11) NOT NULL,
    `user_id`             int(11) DEFAULT NULL,
    `name`                varchar(255) DEFAULT NULL,
    `description`         longtext     DEFAULT NULL,
    `public_client_id`    varchar(255) DEFAULT NULL,
    `long_description`    longtext     DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `supla_oauth_clients_public_client_id_uniq` (`public_client_id`),
    KEY                   `IDX_4035AD80A76ED395` (`user_id`),
    KEY                   `supla_oauth_clients_random_id_idx` (`random_id`),
    KEY                   `supla_oauth_clients_type_idx` (`type`),
    CONSTRAINT `FK_4035AD80A76ED395` FOREIGN KEY (`user_id`) REFERENCES `supla_user` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_oauth_refresh_tokens`
--

DROP TABLE IF EXISTS `supla_oauth_refresh_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_oauth_refresh_tokens`
(
    `id`                          int(11) NOT NULL AUTO_INCREMENT,
    `client_id`                   int(11) NOT NULL,
    `user_id`                     int(11) NOT NULL,
    `token`                       varchar(255)  NOT NULL,
    `expires_at`                  int(11) DEFAULT NULL,
    `scope`                       varchar(2000) NOT NULL,
    `api_client_authorization_id` int(11) DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `UNIQ_B809538C5F37A13B` (`token`),
    KEY                           `IDX_B809538C19EB6921` (`client_id`),
    KEY                           `IDX_B809538CA76ED395` (`user_id`),
    KEY                           `IDX_B809538CCA22CF77` (`api_client_authorization_id`),
    CONSTRAINT `FK_B809538C19EB6921` FOREIGN KEY (`client_id`) REFERENCES `supla_oauth_clients` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_B809538CA76ED395` FOREIGN KEY (`user_id`) REFERENCES `supla_user` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_B809538CCA22CF77` FOREIGN KEY (`api_client_authorization_id`) REFERENCES `supla_oauth_client_authorizations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_push_notification`
--

DROP TABLE IF EXISTS `supla_push_notification`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_push_notification`
(
    `id`                int(11) NOT NULL AUTO_INCREMENT,
    `user_id`           int(11) DEFAULT NULL,
    `channel_id`        int(11) DEFAULT NULL,
    `iodevice_id`       int(11) DEFAULT NULL,
    `managed_by_device` tinyint(1) NOT NULL DEFAULT 0,
    `title`             varchar(5000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    `body`              varchar(5000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    `sound`             int(11) DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY                 `IDX_2B227408A76ED395` (`user_id`),
    KEY                 `IDX_2B22740872F5A1AA` (`channel_id`),
    KEY                 `IDX_2B227408125F95D6` (`iodevice_id`),
    CONSTRAINT `FK_2B227408125F95D6` FOREIGN KEY (`iodevice_id`) REFERENCES `supla_iodevice` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_2B22740872F5A1AA` FOREIGN KEY (`channel_id`) REFERENCES `supla_dev_channel` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_2B227408A76ED395` FOREIGN KEY (`user_id`) REFERENCES `supla_user` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_rel_aid_pushnotification`
--

DROP TABLE IF EXISTS `supla_rel_aid_pushnotification`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_rel_aid_pushnotification`
(
    `push_notification_id` int(11) NOT NULL,
    `access_id`            int(11) NOT NULL,
    PRIMARY KEY (`push_notification_id`, `access_id`),
    KEY                    `IDX_4A24B3E04E328CBE` (`push_notification_id`),
    KEY                    `IDX_4A24B3E04FEA67CF` (`access_id`),
    CONSTRAINT `FK_4A24B3E04E328CBE` FOREIGN KEY (`push_notification_id`) REFERENCES `supla_push_notification` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_4A24B3E04FEA67CF` FOREIGN KEY (`access_id`) REFERENCES `supla_accessid` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_rel_aidloc`
--

DROP TABLE IF EXISTS `supla_rel_aidloc`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_rel_aidloc`
(
    `location_id` int(11) NOT NULL,
    `access_id`   int(11) NOT NULL,
    PRIMARY KEY (`location_id`, `access_id`),
    KEY           `IDX_2B15904164D218E` (`location_id`),
    KEY           `IDX_2B1590414FEA67CF` (`access_id`),
    CONSTRAINT `FK_2B1590414FEA67CF` FOREIGN KEY (`access_id`) REFERENCES `supla_accessid` (`id`),
    CONSTRAINT `FK_2B15904164D218E` FOREIGN KEY (`location_id`) REFERENCES `supla_location` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_rel_cg`
--

DROP TABLE IF EXISTS `supla_rel_cg`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_rel_cg`
(
    `channel_id` int(11) NOT NULL,
    `group_id`   int(11) NOT NULL,
    PRIMARY KEY (`group_id`, `channel_id`),
    KEY          `IDX_BE981CD772F5A1AA` (`channel_id`),
    KEY          `IDX_BE981CD7FE54D947` (`group_id`),
    CONSTRAINT `FK_BE981CD772F5A1AA` FOREIGN KEY (`channel_id`) REFERENCES `supla_dev_channel` (`id`),
    CONSTRAINT `FK_BE981CD7FE54D947` FOREIGN KEY (`group_id`) REFERENCES `supla_dev_channel_group` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_scene`
--

DROP TABLE IF EXISTS `supla_scene`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_scene`
(
    `id`                       int(11) NOT NULL AUTO_INCREMENT,
    `user_id`                  int(11) NOT NULL,
    `location_id`              int(11) NOT NULL,
    `caption`                  varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci  DEFAULT NULL,
    `enabled`                  tinyint(1) NOT NULL,
    `user_icon_id`             int(11) DEFAULT NULL,
    `alt_icon`                 tinyint(3) unsigned NOT NULL DEFAULT 0 COMMENT '(DC2Type:tinyint)',
    `estimated_execution_time` int(11) NOT NULL DEFAULT 0,
    `hidden`                   tinyint(1) NOT NULL DEFAULT 0,
    `user_config`              varchar(2048) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    `active_from`              datetime                                                       DEFAULT NULL COMMENT '(DC2Type:utcdatetime)',
    `active_to`                datetime                                                       DEFAULT NULL COMMENT '(DC2Type:utcdatetime)',
    `active_hours`             varchar(768) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci  DEFAULT NULL,
    `activity_conditions`      varchar(1024) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY                        `IDX_A4825857A76ED395` (`user_id`),
    KEY                        `IDX_A482585764D218E` (`location_id`),
    KEY                        `IDX_A4825857CB4C938` (`user_icon_id`),
    CONSTRAINT `FK_A482585764D218E` FOREIGN KEY (`location_id`) REFERENCES `supla_location` (`id`),
    CONSTRAINT `FK_A4825857A76ED395` FOREIGN KEY (`user_id`) REFERENCES `supla_user` (`id`),
    CONSTRAINT `FK_A4825857CB4C938` FOREIGN KEY (`user_icon_id`) REFERENCES `supla_user_icons` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_scene_operation`
--

DROP TABLE IF EXISTS `supla_scene_operation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_scene_operation`
(
    `id`                   int(11) NOT NULL AUTO_INCREMENT,
    `owning_scene_id`      int(11) NOT NULL,
    `channel_id`           int(11) DEFAULT NULL,
    `channel_group_id`     int(11) DEFAULT NULL,
    `scene_id`             int(11) DEFAULT NULL,
    `action`               int(11) NOT NULL,
    `action_param`         varchar(255) DEFAULT NULL,
    `delay_ms`             int(11) NOT NULL DEFAULT 0,
    `user_delay_ms`        int(11) NOT NULL DEFAULT 0,
    `wait_for_completion`  tinyint(1) NOT NULL DEFAULT 0,
    `schedule_id`          int(11) DEFAULT NULL,
    `push_notification_id` int(11) DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `UNIQ_64A50CF54E328CBE` (`push_notification_id`),
    KEY                    `IDX_64A50CF5E019BC26` (`owning_scene_id`),
    KEY                    `IDX_64A50CF572F5A1AA` (`channel_id`),
    KEY                    `IDX_64A50CF589E4AAEE` (`channel_group_id`),
    KEY                    `IDX_64A50CF5166053B4` (`scene_id`),
    KEY                    `IDX_64A50CF5A40BC2D5` (`schedule_id`),
    CONSTRAINT `FK_64A50CF5166053B4` FOREIGN KEY (`scene_id`) REFERENCES `supla_scene` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_64A50CF54E328CBE` FOREIGN KEY (`push_notification_id`) REFERENCES `supla_push_notification` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_64A50CF572F5A1AA` FOREIGN KEY (`channel_id`) REFERENCES `supla_dev_channel` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_64A50CF589E4AAEE` FOREIGN KEY (`channel_group_id`) REFERENCES `supla_dev_channel_group` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_64A50CF5A40BC2D5` FOREIGN KEY (`schedule_id`) REFERENCES `supla_schedule` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_64A50CF5E019BC26` FOREIGN KEY (`owning_scene_id`) REFERENCES `supla_scene` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_schedule`
--

DROP TABLE IF EXISTS `supla_schedule`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_schedule`
(
    `id`                    int(11) NOT NULL AUTO_INCREMENT,
    `user_id`               int(11) NOT NULL,
    `channel_id`            int(11) DEFAULT NULL,
    `mode`                  varchar(15) NOT NULL,
    `date_start`            datetime    NOT NULL COMMENT '(DC2Type:utcdatetime)',
    `date_end`              datetime                                                      DEFAULT NULL COMMENT '(DC2Type:utcdatetime)',
    `enabled`               tinyint(1) NOT NULL,
    `next_calculation_date` datetime                                                      DEFAULT NULL COMMENT '(DC2Type:utcdatetime)',
    `caption`               varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    `retry`                 tinyint(1) NOT NULL DEFAULT 1,
    `channel_group_id`      int(11) DEFAULT NULL,
    `scene_id`              int(11) DEFAULT NULL,
    `config`                varchar(2048)                                                 DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY                     `IDX_323E8ABEA76ED395` (`user_id`),
    KEY                     `IDX_323E8ABE72F5A1AA` (`channel_id`),
    KEY                     `next_calculation_date_idx` (`next_calculation_date`),
    KEY                     `enabled_idx` (`enabled`),
    KEY                     `date_start_idx` (`date_start`),
    KEY                     `IDX_323E8ABE89E4AAEE` (`channel_group_id`),
    KEY                     `IDX_323E8ABE166053B4` (`scene_id`),
    CONSTRAINT `FK_323E8ABE166053B4` FOREIGN KEY (`scene_id`) REFERENCES `supla_scene` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_323E8ABE72F5A1AA` FOREIGN KEY (`channel_id`) REFERENCES `supla_dev_channel` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_323E8ABE89E4AAEE` FOREIGN KEY (`channel_group_id`) REFERENCES `supla_dev_channel_group` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_323E8ABEA76ED395` FOREIGN KEY (`user_id`) REFERENCES `supla_user` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_scheduled_executions`
--

DROP TABLE IF EXISTS `supla_scheduled_executions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_scheduled_executions`
(
    `id`                int(11) NOT NULL AUTO_INCREMENT,
    `schedule_id`       int(11) NOT NULL,
    `planned_timestamp` datetime     DEFAULT NULL COMMENT '(DC2Type:utcdatetime)',
    `fetched_timestamp` datetime     DEFAULT NULL COMMENT '(DC2Type:utcdatetime)',
    `retry_timestamp`   datetime     DEFAULT NULL COMMENT '(DC2Type:utcdatetime)',
    `retry_count`       int(11) DEFAULT NULL,
    `result_timestamp`  datetime     DEFAULT NULL COMMENT '(DC2Type:utcdatetime)',
    `consumed`          tinyint(1) NOT NULL,
    `result`            int(11) DEFAULT NULL,
    `action`            int(11) NOT NULL,
    `action_param`      varchar(255) DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY                 `IDX_FB21DBDCA40BC2D5` (`schedule_id`),
    KEY                 `result_idx` (`result`),
    KEY                 `result_timestamp_idx` (`result_timestamp`),
    KEY                 `planned_timestamp_idx` (`planned_timestamp`),
    KEY                 `retry_timestamp_idx` (`retry_timestamp`),
    KEY                 `fetched_timestamp_idx` (`fetched_timestamp`),
    KEY                 `consumed_idx` (`consumed`),
    CONSTRAINT `FK_FB21DBDCA40BC2D5` FOREIGN KEY (`schedule_id`) REFERENCES `supla_schedule` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_settings_string`
--

DROP TABLE IF EXISTS `supla_settings_string`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_settings_string`
(
    `id`    int(11) NOT NULL AUTO_INCREMENT,
    `name`  varchar(50)   NOT NULL,
    `value` varchar(1024) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `UNIQ_814604C95E237E06` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_state_webhooks`
--

DROP TABLE IF EXISTS `supla_state_webhooks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_state_webhooks`
(
    `id`            int(11) NOT NULL AUTO_INCREMENT,
    `client_id`     int(11) DEFAULT NULL,
    `user_id`       int(11) DEFAULT NULL,
    `url`           varchar(255)  NOT NULL,
    `access_token`  varchar(255)  NOT NULL,
    `refresh_token` varchar(255)  NOT NULL,
    `expires_at`    datetime      NOT NULL COMMENT '(DC2Type:utcdatetime)',
    `functions_ids` varchar(1024) NOT NULL,
    `enabled`       tinyint(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (`id`),
    KEY             `IDX_3C9361E019EB6921` (`client_id`),
    KEY             `IDX_3C9361E0A76ED395` (`user_id`),
    CONSTRAINT `FK_3C9361E019EB6921` FOREIGN KEY (`client_id`) REFERENCES `supla_oauth_clients` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_3C9361E0A76ED395` FOREIGN KEY (`user_id`) REFERENCES `supla_user` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_subdevice`
--

DROP TABLE IF EXISTS `supla_subdevice`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_subdevice`
(
    `id`               int(11) NOT NULL,
    `iodevice_id`      int(11) NOT NULL,
    `reg_date`         datetime NOT NULL COMMENT '(DC2Type:utcdatetime)',
    `updated_at`       datetime                                                      DEFAULT NULL COMMENT '(DC2Type:utcdatetime)',
    `name`             varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    `software_version` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci  DEFAULT NULL,
    `product_code`     varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci  DEFAULT NULL,
    `serial_number`    varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci  DEFAULT NULL,
    PRIMARY KEY (`id`, `iodevice_id`),
    KEY                `IDX_698D8D2F125F95D6` (`iodevice_id`),
    CONSTRAINT `FK_698D8D2F125F95D6` FOREIGN KEY (`iodevice_id`) REFERENCES `supla_iodevice` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_suplan_acl`
--

DROP TABLE IF EXISTS `supla_suplan_acl`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_suplan_acl`
(
    `id`                        int(11) NOT NULL AUTO_INCREMENT,
    `user_id`                   int(11) NOT NULL,
    `source_device_id`          int(11) NOT NULL,
    `source_channel_id`         int(11) NOT NULL,
    `destination_device_id`     int(11) NOT NULL,
    `configuration_channel_id`  int(11) DEFAULT NULL,
    `binding_target_channel_id` int(11) DEFAULT NULL,
    `origin`                    tinyint(3) unsigned NOT NULL COMMENT '(DC2Type:tinyint)',
    `configuration_key`         varchar(64) DEFAULT NULL,
    `permissions`               tinyint(3) unsigned NOT NULL COMMENT '(DC2Type:tinyint)',
    `status`                    tinyint(3) unsigned NOT NULL COMMENT '(DC2Type:tinyint)',
    `peer_requested`            tinyint(1) DEFAULT NULL,
    `source_type`               int(11) NOT NULL,
    `source_function`           int(11) NOT NULL,
    `revision`                  int(10) unsigned NOT NULL DEFAULT 1,
    `created_at`                datetime NOT NULL COMMENT '(DC2Type:utcdatetime)',
    `decided_at`                datetime    DEFAULT NULL COMMENT '(DC2Type:utcdatetime)',
    `open_request`              tinyint(1) DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `suplan_acl_configuration` (`configuration_channel_id`,`configuration_key`),
    UNIQUE KEY `suplan_acl_open_request` (`user_id`,`destination_device_id`,`source_channel_id`,`open_request`),
    KEY                         `IDX_7B5040DBA76ED395` (`user_id`),
    KEY                         `IDX_7B5040DBFC3A541A` (`source_device_id`),
    KEY                         `IDX_7B5040DBE41D08E` (`source_channel_id`),
    KEY                         `IDX_7B5040DBC524772E` (`destination_device_id`),
    KEY                         `IDX_7B5040DB8EC62DFA` (`configuration_channel_id`),
    KEY                         `IDX_7B5040DB284CEE0B` (`binding_target_channel_id`),
    KEY                         `suplan_acl_destination` (`user_id`,`destination_device_id`,`status`,`id`),
    KEY                         `suplan_acl_resource` (`user_id`,`source_channel_id`,`status`),
    KEY                         `suplan_acl_source` (`user_id`,`source_device_id`,`destination_device_id`),
    CONSTRAINT `FK_7B5040DB284CEE0B` FOREIGN KEY (`binding_target_channel_id`) REFERENCES `supla_dev_channel` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_7B5040DB8EC62DFA` FOREIGN KEY (`configuration_channel_id`) REFERENCES `supla_dev_channel` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_7B5040DBA76ED395` FOREIGN KEY (`user_id`) REFERENCES `supla_user` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_7B5040DBC524772E` FOREIGN KEY (`destination_device_id`) REFERENCES `supla_iodevice` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_7B5040DBE41D08E` FOREIGN KEY (`source_channel_id`) REFERENCES `supla_dev_channel` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_7B5040DBFC3A541A` FOREIGN KEY (`source_device_id`) REFERENCES `supla_iodevice` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_suplan_peer_state`
--

DROP TABLE IF EXISTS `supla_suplan_peer_state`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_suplan_peer_state`
(
    `id`                          int(11) NOT NULL AUTO_INCREMENT,
    `user_id`                     int(11) NOT NULL,
    `source_device_id`            int(11) NOT NULL,
    `destination_device_id`       int(11) NOT NULL,
    `lifecycle`                   tinyint(3) unsigned NOT NULL DEFAULT 3 COMMENT '(DC2Type:tinyint)',
    `peer_generation`             int(10) unsigned NOT NULL DEFAULT 1,
    `acl_revision`                int(10) unsigned NOT NULL DEFAULT 1,
    `change_revision`             bigint(20) unsigned NOT NULL DEFAULT 0,
    `provisioned_root_epoch`      int(10) unsigned NOT NULL DEFAULT 0,
    `provisioned_peer_generation` int(10) unsigned NOT NULL DEFAULT 0,
    `canonical_acl`               varbinary(534) NOT NULL,
    `source_empty_acked`          tinyint(1) NOT NULL DEFAULT 0,
    `destination_empty_acked`     tinyint(1) NOT NULL DEFAULT 0,
    `source_removed`              tinyint(1) NOT NULL DEFAULT 0,
    `destination_removed`         tinyint(1) NOT NULL DEFAULT 0,
    `dirty`                       tinyint(1) NOT NULL DEFAULT 0,
    `canonical_bindings`          varbinary(560) DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `suplan_peer_pair` (`source_device_id`,`destination_device_id`),
    KEY                           `IDX_F87ABC4AA76ED395` (`user_id`),
    KEY                           `suplan_peer_dirty` (`user_id`,`dirty`,`id`),
    KEY                           `suplan_peer_source` (`user_id`,`source_device_id`,`lifecycle`),
    KEY                           `suplan_peer_destination` (`user_id`,`destination_device_id`,`lifecycle`),
    CONSTRAINT `FK_F87ABC4AA76ED395` FOREIGN KEY (`user_id`) REFERENCES `supla_user` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_temperature_log`
--

DROP TABLE IF EXISTS `supla_temperature_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_temperature_log`
(
    `channel_id`  int(11) NOT NULL,
    `date`        datetime      NOT NULL COMMENT '(DC2Type:stringdatetime)',
    `temperature` decimal(8, 4) NOT NULL,
    PRIMARY KEY (`channel_id`, `date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_temphumidity_log`
--

DROP TABLE IF EXISTS `supla_temphumidity_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_temphumidity_log`
(
    `channel_id`  int(11) NOT NULL,
    `date`        datetime      NOT NULL COMMENT '(DC2Type:stringdatetime)',
    `temperature` decimal(8, 4) NOT NULL,
    `humidity`    decimal(8, 4) NOT NULL,
    PRIMARY KEY (`channel_id`, `date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_thermostat_log`
--

DROP TABLE IF EXISTS `supla_thermostat_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_thermostat_log`
(
    `channel_id`           int(11) NOT NULL,
    `date`                 datetime      NOT NULL COMMENT '(DC2Type:stringdatetime)',
    `on`                   tinyint(1) NOT NULL,
    `measured_temperature` decimal(5, 2) NOT NULL,
    `preset_temperature`   decimal(5, 2) NOT NULL,
    PRIMARY KEY (`channel_id`, `date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_user`
--

DROP TABLE IF EXISTS `supla_user`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_user`
(
    `id`                                int(11) NOT NULL AUTO_INCREMENT,
    `short_unique_id`                   char(32)      NOT NULL,
    `long_unique_id`                    char(200)     NOT NULL,
    `salt`                              varchar(32)   NOT NULL,
    `email`                             varchar(255)  NOT NULL,
    `password`                          varchar(64)            DEFAULT NULL,
    `enabled`                           tinyint(1) NOT NULL,
    `reg_date`                          datetime      NOT NULL COMMENT '(DC2Type:utcdatetime)',
    `token`                             varchar(255)           DEFAULT NULL,
    `password_requested_at`             datetime               DEFAULT NULL COMMENT '(DC2Type:utcdatetime)',
    `limit_aid`                         int(11) NOT NULL DEFAULT 10,
    `limit_loc`                         int(11) NOT NULL DEFAULT 10,
    `limit_iodev`                       int(11) NOT NULL DEFAULT 100,
    `limit_client`                      int(11) NOT NULL DEFAULT 200,
    `timezone`                          varchar(50)   NOT NULL,
    `limit_schedule`                    int(11) NOT NULL DEFAULT 20,
    `legacy_password`                   varchar(64)            DEFAULT NULL,
    `iodevice_reg_enabled`              datetime               DEFAULT NULL COMMENT '(DC2Type:utcdatetime)',
    `client_reg_enabled`                datetime               DEFAULT NULL COMMENT '(DC2Type:utcdatetime)',
    `limit_channel_group`               int(11) NOT NULL DEFAULT 20,
    `limit_channel_per_group`           int(11) NOT NULL DEFAULT 10,
    `rules_agreement`                   tinyint(1) NOT NULL DEFAULT 0,
    `cookies_agreement`                 tinyint(1) NOT NULL DEFAULT 0,
    `oauth_compat_username`             varchar(64)            DEFAULT NULL COMMENT 'For backward compatibility purpose',
    `oauth_compat_password`             varchar(64)            DEFAULT NULL COMMENT 'For backward compatibility purpose',
    `limit_direct_link`                 int(11) NOT NULL DEFAULT 50,
    `limit_oauth_client`                int(11) NOT NULL DEFAULT 20,
    `locale`                            varchar(5)             DEFAULT NULL,
    `account_removal_requested_at`      datetime               DEFAULT NULL COMMENT '(DC2Type:utcdatetime)',
    `limit_scene`                       int(11) NOT NULL DEFAULT 50,
    `api_rate_limit`                    varchar(100)           DEFAULT NULL,
    `mqtt_broker_enabled`               tinyint(1) NOT NULL DEFAULT 0,
    `mqtt_broker_auth_password`         varchar(128)           DEFAULT NULL,
    `limit_actions_per_schedule`        int(11) NOT NULL DEFAULT 20,
    `preferences`                       varchar(4096) NOT NULL DEFAULT '{}',
    `limit_operations_per_scene`        int(11) NOT NULL DEFAULT 20,
    `limit_push_notifications`          int(11) NOT NULL DEFAULT 200,
    `limit_push_notifications_per_hour` int(11) NOT NULL DEFAULT 20,
    `limit_value_based_triggers`        int(11) NOT NULL DEFAULT 50,
    `home_latitude`                     decimal(9, 6) NOT NULL,
    `home_longitude`                    decimal(9, 6) NOT NULL,
    `limit_virtual_channels`            int(11) NOT NULL DEFAULT 20,
    PRIMARY KEY (`id`),
    UNIQUE KEY `UNIQ_71BAEAC6E7927C74` (`email`),
    UNIQUE KEY `UNIQ_71BAEAC69DAF5974` (`short_unique_id`),
    UNIQUE KEY `UNIQ_71BAEAC6AB4C1E2D` (`long_unique_id`),
    KEY                                 `client_reg_enabled_idx` (`client_reg_enabled`),
    KEY                                 `iodevice_reg_enabled_idx` (`iodevice_reg_enabled`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supla_user_icons`
--

DROP TABLE IF EXISTS `supla_user_icons`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_user_icons`
(
    `id`          int(11) NOT NULL AUTO_INCREMENT,
    `user_id`     int(11) NOT NULL,
    `func`        int(11) NOT NULL,
    `image1`      longblob NOT NULL,
    `image2`      longblob DEFAULT NULL,
    `image3`      longblob DEFAULT NULL,
    `image4`      longblob DEFAULT NULL,
    `image_dark1` longblob DEFAULT NULL,
    `image_dark2` longblob DEFAULT NULL,
    `image_dark3` longblob DEFAULT NULL,
    `image_dark4` longblob DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY           `IDX_27B32ACA76ED395` (`user_id`),
    CONSTRAINT `FK_EEB07467A76ED395` FOREIGN KEY (`user_id`) REFERENCES `supla_user` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Temporary table structure for view `supla_v_accessid_active`
--

DROP TABLE IF EXISTS `supla_v_accessid_active`;
/*!50001 DROP VIEW IF EXISTS `supla_v_accessid_active`*/;
SET
@saved_cs_client     = @@character_set_client;
SET
character_set_client = utf8mb4;
/*!50001 CREATE VIEW `supla_v_accessid_active` AS SELECT
 1 AS `id`,
  1 AS `user_id`,
  1 AS `password`,
  1 AS `caption`,
  1 AS `enabled`,
  1 AS `active_from`,
  1 AS `active_to`,
  1 AS `active_hours`,
  1 AS `is_now_active` */;
SET
character_set_client = @saved_cs_client;

--
-- Temporary table structure for view `supla_v_auto_gate_closing`
--

DROP TABLE IF EXISTS `supla_v_auto_gate_closing`;
/*!50001 DROP VIEW IF EXISTS `supla_v_auto_gate_closing`*/;
SET
@saved_cs_client     = @@character_set_client;
SET
character_set_client = utf8mb4;
/*!50001 CREATE VIEW `supla_v_auto_gate_closing` AS SELECT
 1 AS `user_id`,
  1 AS `enabled`,
  1 AS `device_id`,
  1 AS `channel_id`,
  1 AS `is_now_active`,
  1 AS `max_time_open`,
  1 AS `seconds_open`,
  1 AS `closing_attempt`,
  1 AS `last_seen_open` */;
SET
character_set_client = @saved_cs_client;

--
-- Temporary table structure for view `supla_v_client`
--

DROP TABLE IF EXISTS `supla_v_client`;
/*!50001 DROP VIEW IF EXISTS `supla_v_client`*/;
SET
@saved_cs_client     = @@character_set_client;
SET
character_set_client = utf8mb4;
/*!50001 CREATE VIEW `supla_v_client` AS SELECT
 1 AS `id`,
  1 AS `access_id`,
  1 AS `guid`,
  1 AS `name`,
  1 AS `reg_ipv4`,
  1 AS `reg_date`,
  1 AS `last_access_ipv4`,
  1 AS `last_access_date`,
  1 AS `software_version`,
  1 AS `protocol_version`,
  1 AS `enabled`,
  1 AS `user_id` */;
SET
character_set_client = @saved_cs_client;

--
-- Temporary table structure for view `supla_v_client_channel`
--

DROP TABLE IF EXISTS `supla_v_client_channel`;
/*!50001 DROP VIEW IF EXISTS `supla_v_client_channel`*/;
SET
@saved_cs_client     = @@character_set_client;
SET
character_set_client = utf8mb4;
/*!50001 CREATE VIEW `supla_v_client_channel` AS SELECT
 1 AS `id`,
  1 AS `type`,
  1 AS `func`,
  1 AS `param1`,
  1 AS `param2`,
  1 AS `caption`,
  1 AS `param3`,
  1 AS `param4`,
  1 AS `text_param1`,
  1 AS `text_param2`,
  1 AS `text_param3`,
  1 AS `manufacturer_id`,
  1 AS `product_id`,
  1 AS `user_icon_id`,
  1 AS `user_id`,
  1 AS `channel_number`,
  1 AS `iodevice_id`,
  1 AS `client_id`,
  1 AS `location_id`,
  1 AS `alt_icon`,
  1 AS `protocol_version`,
  1 AS `flags`,
  1 AS `device_flags`,
  1 AS `value`,
  1 AS `validity_time_sec`,
  1 AS `user_config`,
  1 AS `properties`,
  1 AS `is_virtual` */;
SET
character_set_client = @saved_cs_client;

--
-- Temporary table structure for view `supla_v_client_channel_group`
--

DROP TABLE IF EXISTS `supla_v_client_channel_group`;
/*!50001 DROP VIEW IF EXISTS `supla_v_client_channel_group`*/;
SET
@saved_cs_client     = @@character_set_client;
SET
character_set_client = utf8mb4;
/*!50001 CREATE VIEW `supla_v_client_channel_group` AS SELECT
 1 AS `id`,
  1 AS `func`,
  1 AS `caption`,
  1 AS `user_id`,
  1 AS `location_id`,
  1 AS `alt_icon`,
  1 AS `user_icon_id`,
  1 AS `client_id` */;
SET
character_set_client = @saved_cs_client;

--
-- Temporary table structure for view `supla_v_client_location`
--

DROP TABLE IF EXISTS `supla_v_client_location`;
/*!50001 DROP VIEW IF EXISTS `supla_v_client_location`*/;
SET
@saved_cs_client     = @@character_set_client;
SET
character_set_client = utf8mb4;
/*!50001 CREATE VIEW `supla_v_client_location` AS SELECT
 1 AS `id`,
  1 AS `caption`,
  1 AS `client_id` */;
SET
character_set_client = @saved_cs_client;

--
-- Temporary table structure for view `supla_v_device_accessid`
--

DROP TABLE IF EXISTS `supla_v_device_accessid`;
/*!50001 DROP VIEW IF EXISTS `supla_v_device_accessid`*/;
SET
@saved_cs_client     = @@character_set_client;
SET
character_set_client = utf8mb4;
/*!50001 CREATE VIEW `supla_v_device_accessid` AS SELECT
 1 AS `id`,
  1 AS `user_id`,
  1 AS `enabled`,
  1 AS `password`,
  1 AS `limit_client` */;
SET
character_set_client = @saved_cs_client;

--
-- Temporary table structure for view `supla_v_device_location`
--

DROP TABLE IF EXISTS `supla_v_device_location`;
/*!50001 DROP VIEW IF EXISTS `supla_v_device_location`*/;
SET
@saved_cs_client     = @@character_set_client;
SET
character_set_client = utf8mb4;
/*!50001 CREATE VIEW `supla_v_device_location` AS SELECT
 1 AS `id`,
  1 AS `user_id`,
  1 AS `enabled`,
  1 AS `limit_iodev`,
  1 AS `password` */;
SET
character_set_client = @saved_cs_client;

--
-- Temporary table structure for view `supla_v_rel_cg`
--

DROP TABLE IF EXISTS `supla_v_rel_cg`;
/*!50001 DROP VIEW IF EXISTS `supla_v_rel_cg`*/;
SET
@saved_cs_client     = @@character_set_client;
SET
character_set_client = utf8mb4;
/*!50001 CREATE VIEW `supla_v_rel_cg` AS SELECT
 1 AS `group_id`,
  1 AS `channel_id`,
  1 AS `iodevice_id`,
  1 AS `protocol_version`,
  1 AS `client_id`,
  1 AS `channel_hidden` */;
SET
character_set_client = @saved_cs_client;

--
-- Temporary table structure for view `supla_v_suplan_valid_acl`
--

DROP TABLE IF EXISTS `supla_v_suplan_valid_acl`;
/*!50001 DROP VIEW IF EXISTS `supla_v_suplan_valid_acl`*/;
SET
@saved_cs_client     = @@character_set_client;
SET
character_set_client = utf8mb4;
/*!50001 CREATE VIEW `supla_v_suplan_valid_acl` AS SELECT
 1 AS `id`,
  1 AS `user_id`,
  1 AS `source_device_id`,
  1 AS `destination_device_id`,
  1 AS `source_channel_id`,
  1 AS `permissions`,
  1 AS `origin`,
  1 AS `configuration_channel_id`,
  1 AS `configuration_key`,
  1 AS `binding_target_channel_id` */;
SET
character_set_client = @saved_cs_client;

--
-- Temporary table structure for view `supla_v_user_channel_group`
--

DROP TABLE IF EXISTS `supla_v_user_channel_group`;
/*!50001 DROP VIEW IF EXISTS `supla_v_user_channel_group`*/;
SET
@saved_cs_client     = @@character_set_client;
SET
character_set_client = utf8mb4;
/*!50001 CREATE VIEW `supla_v_user_channel_group` AS SELECT
 1 AS `id`,
  1 AS `func`,
  1 AS `caption`,
  1 AS `user_id`,
  1 AS `location_id`,
  1 AS `alt_icon`,
  1 AS `channel_id`,
  1 AS `iodevice_id`,
  1 AS `hidden` */;
SET
character_set_client = @saved_cs_client;

--
-- Table structure for table `supla_value_based_trigger`
--

DROP TABLE IF EXISTS `supla_value_based_trigger`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supla_value_based_trigger`
(
    `id`                   int(11) NOT NULL AUTO_INCREMENT,
    `user_id`              int(11) DEFAULT NULL,
    `owning_channel_id`    int(11) NOT NULL,
    `channel_id`           int(11) DEFAULT NULL,
    `channel_group_id`     int(11) DEFAULT NULL,
    `scene_id`             int(11) DEFAULT NULL,
    `schedule_id`          int(11) DEFAULT NULL,
    `push_notification_id` int(11) DEFAULT NULL,
    `trigger`              varchar(2048) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    `action`               int(11) NOT NULL,
    `action_param`         varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci  DEFAULT NULL,
    `enabled`              tinyint(1) NOT NULL DEFAULT 1,
    `active_from`          datetime                                                       DEFAULT NULL COMMENT '(DC2Type:utcdatetime)',
    `active_to`            datetime                                                       DEFAULT NULL COMMENT '(DC2Type:utcdatetime)',
    `active_hours`         varchar(768) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci  DEFAULT NULL,
    `activity_conditions`  varchar(1024) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `UNIQ_1DFF99CA4E328CBE` (`push_notification_id`),
    KEY                    `IDX_1DFF99CAA76ED395` (`user_id`),
    KEY                    `IDX_1DFF99CA13740A2` (`owning_channel_id`),
    KEY                    `IDX_1DFF99CA72F5A1AA` (`channel_id`),
    KEY                    `IDX_1DFF99CA89E4AAEE` (`channel_group_id`),
    KEY                    `IDX_1DFF99CA166053B4` (`scene_id`),
    KEY                    `IDX_1DFF99CAA40BC2D5` (`schedule_id`),
    CONSTRAINT `FK_1DFF99CA13740A2` FOREIGN KEY (`owning_channel_id`) REFERENCES `supla_dev_channel` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_1DFF99CA166053B4` FOREIGN KEY (`scene_id`) REFERENCES `supla_scene` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_1DFF99CA4E328CBE` FOREIGN KEY (`push_notification_id`) REFERENCES `supla_push_notification` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_1DFF99CA72F5A1AA` FOREIGN KEY (`channel_id`) REFERENCES `supla_dev_channel` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_1DFF99CA89E4AAEE` FOREIGN KEY (`channel_group_id`) REFERENCES `supla_dev_channel_group` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_1DFF99CAA40BC2D5` FOREIGN KEY (`schedule_id`) REFERENCES `supla_schedule` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_1DFF99CAA76ED395` FOREIGN KEY (`user_id`) REFERENCES `supla_user` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping routines for database 'supla'
--
/*!50003 SET @saved_sql_mode       = @@sql_mode */;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP FUNCTION IF EXISTS `supla_calculate_channel_checksum` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER;;
CREATE
DEFINER=`root`@`%` FUNCTION `supla_calculate_channel_checksum`(`caption` VARCHAR(100) CHARSET UTF8MB4,
    `func` int(11),
    `flist` int(11),
    `param1` int(11),
    `param2` int(11),
    `param3` int(11),
    `param4` int(11),
    `text_param1` varchar(255) CHARSET UTF8MB4,
    `text_param2` varchar(255) CHARSET UTF8MB4,
    `text_param3` varchar(255) CHARSET UTF8MB4,
    `alt_icon` int(11),
    `hidden` tinyint(1),
    `location_id` int(11),
    `flags` bigint(20) unsigned,
    `user_icon_id` int(11),
    `user_config` TEXT CHARSET UTF8MB4,
    `properties` TEXT CHARSET UTF8MB4,
    `sub_device_id` smallint(5) unsigned,
    `conflict_details` varchar(256) CHARSET UTF8MB4
) RETURNS char(32) CHARSET utf8mb3 COLLATE utf8mb3_unicode_ci
    NO SQL
BEGIN
    DECLARE
checksum CHAR(32) DEFAULT '';
SELECT MD5(CONCAT_WS('|',
                     `caption`,
                     `func`,
                     `flist`,
                     `param1`,
                     `param2`,
                     `param3`,
                     `param4`,
                     `text_param1`,
                     `text_param2`,
                     `text_param3`,
                     `alt_icon`,
                     `hidden`,
                     `location_id`,
                     `flags`,
                     `user_icon_id`,
                     `user_config`,
                     `properties`,
                     `sub_device_id`,
                     `conflict_details`
           ))
INTO checksum;
RETURN checksum;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP FUNCTION IF EXISTS `supla_calculate_device_checksum` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` FUNCTION `supla_calculate_device_checksum`(`location_id` int(11),
    `name` VARCHAR(100) CHARSET UTF8MB4,
    `enabled` tinyint(1),
    `comment` VARCHAR(200) CHARSET UTF8MB4,
    `last_ipv4` int(10) unsigned,
    `software_version` VARCHAR(20) CHARSET UTF8MB4,
    `protocol_version` int(11),
    `flags` int(11),
    `user_config` varchar(4096) CHARSET UTF8MB4,
    `properties` varchar(2048) CHARSET UTF8MB4
) RETURNS char(32) CHARSET utf8mb3 COLLATE utf8mb3_unicode_ci
    NO SQL
BEGIN
    DECLARE
checksum CHAR(32) DEFAULT '';
SELECT MD5(CONCAT_WS('|',
                     `location_id`,
                     `name`,
                     `enabled`,
                     `comment`,
                     `last_ipv4`,
                     `software_version`,
                     `protocol_version`,
                     `flags`,
                     `user_config`,
                     `properties`
           ))
INTO checksum;
RETURN checksum;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP FUNCTION IF EXISTS `supla_current_weekday_hour` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` FUNCTION `supla_current_weekday_hour`(`user_timezone` VARCHAR(50)) RETURNS varchar(3) CHARSET utf8mb3 COLLATE utf8mb3_unicode_ci
    NO SQL
BEGIN
    DECLARE
current_weekday INT;
    DECLARE
current_hour INT;
    DECLARE
current_time_in_user_timezone DATETIME;
SELECT COALESCE(CONVERT_TZ(UTC_TIMESTAMP, 'UTC', `user_timezone`), UTC_TIMESTAMP)
INTO current_time_in_user_timezone;
SELECT (WEEKDAY(current_time_in_user_timezone) + 1)
INTO current_weekday;
SELECT HOUR (current_time_in_user_timezone)
INTO current_hour;
RETURN CONCAT(current_weekday, current_hour);
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP FUNCTION IF EXISTS `supla_is_now_active` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` FUNCTION `supla_is_now_active`(`active_from` DATETIME,
    `active_to` DATETIME,
    `active_hours` VARCHAR(768),
    `user_timezone` VARCHAR(50)
) RETURNS int(11)
    NO SQL
BEGIN
    DECLARE
res INT DEFAULT 1;
    IF
`active_from` IS NOT NULL THEN
SELECT (active_from <= UTC_TIMESTAMP)
INTO res;
END IF;
    IF
res = 1 AND `active_to` IS NOT NULL THEN
SELECT (active_to >= UTC_TIMESTAMP)
INTO res;
END IF;
    IF
res = 1 AND `active_hours` IS NOT NULL THEN
SELECT (`active_hours` LIKE CONCAT('%,', supla_current_weekday_hour(`user_timezone`), ',%') COLLATE utf8mb4_unicode_ci)
INTO res;
END IF;
RETURN res;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP FUNCTION IF EXISTS `version_to_int` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` FUNCTION `version_to_int`(`version` VARCHAR(20)) RETURNS int(11)
    NO SQL
BEGIN
DECLARE
result INT DEFAULT 0;
DECLARE
n INT DEFAULT 0;
DECLARE
m INT DEFAULT 0;
DECLARE
dot_count INT DEFAULT 0;
DECLARE
last_dot_pos INT DEFAULT 0;
DECLARE
c VARCHAR(1);

WHILE
n < LENGTH(version) DO
    SET n = n+1;
    SET
c = SUBSTRING(version, n, 1);
    
    IF
c <> '.' AND ( ASCII(c) < 48 OR ASCII(c) > 57 )
      THEN 
         SET result = 0;
RETURN 0;
END IF;
      
    
   IF
c = '.' THEN
     SET dot_count = dot_count+1;
     IF
dot_count > 2 THEN
        SET result = 0;
RETURN 0;
END IF;
END IF;

   IF
c = '.' OR n = LENGTH(version) THEN

      SET m = n-last_dot_pos-1;
      
      IF
c <> '.' THEN
        SET m = n-last_dot_pos;
        SET
dot_count = dot_count+1;
END IF;
      
          SET
result = result + POWER(10, 9-dot_count*3) * SUBSTRING(version, last_dot_pos+1, m);
      
      SET
last_dot_pos = n;
END IF;

END WHILE;
RETURN result;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_add_channel` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_add_channel`(IN `_type` INT, IN `_func` INT, IN `_param1` INT, IN `_param2` INT, IN `_param3` INT,
                                     IN `_user_id` INT, IN `_channel_number` INT, IN `_iodevice_id` INT, IN `_flist` INT, IN `_flags` BIGINT,
                                     IN `_alt_icon` INT, IN `_sub_device_id` SMALLINT UNSIGNED)
    MODIFIES SQL DATA
BEGIN
INSERT INTO `supla_dev_channel` (`type`, `func`, `param1`, `param2`, `param3`, `user_id`, `channel_number`, `iodevice_id`, `flist`,
                                 `flags`, `alt_icon`, `sub_device_id`)
VALUES (_type, _func, _param1, _param2, _param3, _user_id, _channel_number, _iodevice_id, _flist, _flags, _alt_icon, _sub_device_id);
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_add_client` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_add_client`(IN `_access_id` INT(11), IN `_guid` VARBINARY(16), IN `_name` VARCHAR(100) CHARSET utf8mb4,
                                    IN `_reg_ipv4` INT(10) UNSIGNED, IN `_software_version` VARCHAR(20) CHARSET utf8,
                                    IN `_protocol_version` INT(11), IN `_user_id` INT(11),
                                    IN `_auth_key` VARCHAR(64) CHARSET utf8, OUT `_id` INT(11))
    MODIFIES SQL DATA
BEGIN

INSERT INTO `supla_client`(`access_id`, `guid`, `name`, `enabled`, `reg_ipv4`, `reg_date`, `last_access_ipv4`,
                           `last_access_date`, `software_version`, `protocol_version`, `user_id`, `auth_key`)
VALUES (_access_id, _guid, _name, 1, _reg_ipv4, UTC_TIMESTAMP(), _reg_ipv4, UTC_TIMESTAMP(), _software_version, _protocol_version,
        _user_id, _auth_key);

SELECT LAST_INSERT_ID()
INTO _id;

SELECT CONCAT('{"template": "new_client_app", "userId": ', _user_id, ', "data": {"clientAppId": ', _id, '}}')
INTO @notification_data;
INSERT INTO `supla_email_notifications` (`body`, `headers`, `queue_name`, `created_at`, `available_at`)
VALUES (@notification_data, '[]', 'supla-server', NOW(), NOW());

END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_add_em_current_log_item` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_add_em_current_log_item`(
    IN `_date` DATETIME,
    IN `_channel_id` INT(11),
    IN `_phase_no` TINYINT,
    IN `_min` NUMERIC(6, 3),
    IN `_max` NUMERIC(6, 3),
    IN `_avg` NUMERIC(6, 3)
)
    MODIFIES SQL DATA
BEGIN
INSERT INTO `supla_em_current_log` (`date`, channel_id, phase_no, min, max, avg)
VALUES (_date, _channel_id, _phase_no, _min, _max, _avg);
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_add_em_log_item` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_add_em_log_item`(IN `_channel_id` INT(11), IN `_phase1_fae` BIGINT, IN `_phase1_rae` BIGINT,
IN `_phase1_fre` BIGINT, IN `_phase1_rre` BIGINT, IN `_phase2_fae` BIGINT, IN `_phase2_rae` BIGINT, IN `_phase2_fre` BIGINT, 
IN `_phase2_rre` BIGINT, IN `_phase3_fae` BIGINT, IN `_phase3_rae` BIGINT, IN `_phase3_fre` BIGINT, IN `_phase3_rre` BIGINT,
IN `_fae_balanced` BIGINT, IN `_rae_balanced` BIGINT)
    NO SQL
BEGIN

INSERT INTO `supla_em_log`(`channel_id`, `date`, `phase1_fae`, `phase1_rae`, `phase1_fre`, `phase1_rre`, `phase2_fae`,
                           `phase2_rae`, `phase2_fre`, `phase2_rre`, `phase3_fae`, `phase3_rae`, `phase3_fre`, `phase3_rre`, `fae_balanced`,
                           `rae_balanced`)
VALUES (_channel_id, UTC_TIMESTAMP(), _phase1_fae, _phase1_rae, _phase1_fre, _phase1_rre,
        _phase2_fae, _phase2_rae, _phase2_fre, _phase2_rre, _phase3_fae, _phase3_rae, _phase3_fre, _phase3_rre,
        _fae_balanced, _rae_balanced);

END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_add_em_power_active_log_item` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_add_em_power_active_log_item`(
    IN `_date` DATETIME,
    IN `_channel_id` INT(11),
    IN `_phase_no` TINYINT,
    IN `_min` NUMERIC(11, 5),
    IN `_max` NUMERIC(11, 5),
    IN `_avg` NUMERIC(11, 5)
)
    MODIFIES SQL DATA
BEGIN
INSERT INTO `supla_em_power_active_log` (`date`, channel_id, phase_no, min, max, avg)
VALUES (_date, _channel_id, _phase_no, _min, _max, _avg);
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_add_em_voltage_aberration_log_item` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_add_em_voltage_aberration_log_item`(
    IN `_date` DATETIME,
    IN `_channel_id` INT(11),
    IN `_phase_no` TINYINT,
    IN `_count_total` INT(11),
    IN `_count_above` INT(11),
    IN `_count_below` INT(11),
    IN `_sec_above` INT(11),
    IN `_sec_below` INT(11),
    IN `_max_sec_above` INT(11),
    IN `_max_sec_below` INT(11),
    IN `_min_voltage` NUMERIC(7, 2),
    IN `_max_voltage` NUMERIC(7, 2),
    IN `_avg_voltage` NUMERIC(7, 2),
    IN `_measurement_time_sec` INT(11)
)
    MODIFIES SQL DATA
BEGIN
INSERT INTO `supla_em_voltage_aberration_log` (`date`, channel_id, phase_no, count_total, count_above, count_below, sec_above,
                                               sec_below,
                                               max_sec_above, max_sec_below, min_voltage, max_voltage, avg_voltage,
                                               measurement_time_sec)
VALUES (_date, _channel_id, _phase_no, _count_total, _count_above, _count_below, _sec_above, _sec_below, _max_sec_above, _max_sec_below,
        _min_voltage, _max_voltage, _avg_voltage, _measurement_time_sec);

END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_add_em_voltage_log_item` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_add_em_voltage_log_item`(
    IN `_date` DATETIME,
    IN `_channel_id` INT(11),
    IN `_phase_no` TINYINT,
    IN `_min` NUMERIC(5, 2),
    IN `_max` NUMERIC(5, 2),
    IN `_avg` NUMERIC(5, 2)
)
    MODIFIES SQL DATA
BEGIN
INSERT INTO `supla_em_voltage_log` (`date`, channel_id, phase_no, min, max, avg)
VALUES (_date, _channel_id, _phase_no, _min, _max, _avg);

END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_add_gp_measurement_log_item` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_add_gp_measurement_log_item`(IN `_channel_id` INT, IN `_open_value` DOUBLE, IN `_close_value` DOUBLE, IN `_avg_value` DOUBLE, IN `_max_value` DOUBLE, IN `_min_value` DOUBLE)
INSERT INTO `supla_gp_measurement_log`(`channel_id`, `date`, `open_value`, `close_value`, `avg_value`, `max_value`, `min_value`) VALUES (_channel_id, UTC_TIMESTAMP(),_open_value, _close_value, _avg_value, _max_value, _min_value) ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_add_gp_meter_log_item` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_add_gp_meter_log_item`(IN `_channel_id` INT, IN `_value` DOUBLE)
INSERT INTO `supla_gp_meter_log`(`channel_id`, `date`, `value`) VALUES (_channel_id, UTC_TIMESTAMP(), _value) ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_add_ic_log_item` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_add_ic_log_item`(IN `_channel_id` INT(11), IN `_counter` BIGINT, IN `_calculated_value` BIGINT)
    NO SQL
BEGIN

INSERT INTO `supla_ic_log`(`channel_id`, `date`, `counter`, `calculated_value`)
VALUES (_channel_id, UTC_TIMESTAMP(), _counter, _calculated_value);

END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_add_iodevice` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_add_iodevice`(IN `_location_id` INT(11), IN `_user_id` INT(11), IN `_guid` VARBINARY(16),
                                      IN `_name` VARCHAR(100) CHARSET utf8mb4, IN `_reg_ipv4` INT(10) UNSIGNED,
                                      IN `_software_version` VARCHAR(20), IN `_protocol_version` INT(11), IN `_product_id` SMALLINT,
                                      IN `_manufacturer_id` SMALLINT, IN `_original_location_id` INT(11), IN `_auth_key` VARCHAR(64),
                                      IN `_flags` INT(11), OUT `_id` INT(11))
    MODIFIES SQL DATA
BEGIN
    SET
@mfr_id = _manufacturer_id;
    IF
_manufacturer_id = 0 THEN
        IF _name LIKE '%sonoff%' THEN
SELECT 6
INTO @mfr_id;
END IF;
        IF
_name LIKE 'NICE %' THEN
SELECT 5
INTO @mfr_id;
END IF;
        IF
_name LIKE 'ZAMEL %' THEN
SELECT 4
INTO @mfr_id;
END IF;
END IF;
INSERT INTO `supla_iodevice`(`location_id`, `user_id`, `guid`, `name`, `enabled`, `reg_date`, `reg_ipv4`, `last_connected`, `last_ipv4`,
                             `software_version`, `protocol_version`, `manufacturer_id`, `product_id`, `original_location_id`,
                             `auth_key`,
                             `flags`)
VALUES (_location_id, _user_id, _guid, _name, 1, UTC_TIMESTAMP(), _reg_ipv4, UTC_TIMESTAMP(), _reg_ipv4, _software_version,
        _protocol_version, @mfr_id, _product_id, _original_location_id, _auth_key, _flags);
SELECT LAST_INSERT_ID()
INTO _id;
SELECT CONCAT('{"template": "new_io_device", "userId": ', _user_id, ', "data": {"ioDeviceId": ', _id, '}}')
INTO @notification_data;
INSERT INTO `supla_email_notifications` (`body`, `headers`, `queue_name`, `created_at`, `available_at`)
VALUES (@notification_data, '[]', 'supla-server', NOW(), NOW());
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_add_temperature_log_item` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_add_temperature_log_item`(IN `_channel_id` INT(11), IN `_temperature` DECIMAL(8,4))
    NO SQL
BEGIN

INSERT INTO `supla_temperature_log`(`channel_id`, `date`, `temperature`)
VALUES (_channel_id, UTC_TIMESTAMP(), _temperature);

END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_add_temphumidity_log_item` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_add_temphumidity_log_item`(IN `_channel_id` INT(11), IN `_temperature` DECIMAL(8,4),
IN `_humidity` DECIMAL(8,4))
    NO SQL
BEGIN

INSERT INTO `supla_temphumidity_log`(`channel_id`, `date`, `temperature`, `humidity`)
VALUES (_channel_id, UTC_TIMESTAMP(), _temperature, _humidity);

END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_add_thermostat_log_item` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_add_thermostat_log_item`(IN `_channel_id` INT(11), IN `_measured_temperature` DECIMAL(5,2), IN `_preset_temperature` DECIMAL(5,2), IN `_on` TINYINT)
    NO SQL
BEGIN
INSERT INTO `supla_thermostat_log`(`channel_id`, `date`, `measured_temperature`, `preset_temperature`, `on`)
VALUES (_channel_id, UTC_TIMESTAMP(), _measured_temperature, _preset_temperature, _on);
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_check_authentication_allowed` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_check_authentication_allowed`(
    IN `_username` VARCHAR(255), IN `_ip` VARCHAR(45), IN `_brute_force_prevention_enabled` BOOLEAN,
    IN `_max_attempts` INT, IN `_block_seconds` INT, OUT `_reason` INT
)
    READS SQL DATA
BEGIN
    DECLARE
_packed_ip BINARY(16);
    DECLARE
_attempts INT DEFAULT 0;
    DECLARE
_failures INT DEFAULT 0;
    DECLARE
_user_id INT DEFAULT NULL;
    DECLARE
_user_enabled BOOLEAN DEFAULT NULL;

    IF
_username IS NULL OR _brute_force_prevention_enabled IS NULL OR _brute_force_prevention_enabled NOT IN (0, 1)
        OR _max_attempts IS NULL OR _max_attempts < 1
        OR _block_seconds IS NULL OR _block_seconds < 1
        OR (_ip IS NOT NULL AND INET6_ATON(_ip) IS NULL) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid authentication check parameters';
END IF;
    SET
_packed_ip = IF(INET_ATON(_ip) IS NOT NULL,
        CONCAT(UNHEX('00000000000000000000FFFF'), INET6_ATON(_ip)), INET6_ATON(_ip));
    SET
_reason = NULL;
    IF
_brute_force_prevention_enabled THEN
SELECT COUNT(*), COALESCE(SUM(recent.event = 2), 0)
INTO _attempts, _failures
FROM (SELECT event
      FROM supla_audit
      WHERE text_param = _username
        AND event IN (1, 2, 3)
        AND created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL _block_seconds SECOND)
        AND (int_param IS NULL OR int_param <> 3)
        AND (_ip IS NULL OR ip = _packed_ip)
      ORDER BY created_at DESC, id DESC LIMIT _max_attempts) recent;
IF
_attempts = _max_attempts AND _failures = _max_attempts THEN
            SET _reason = 3; -- BLOCKED
END IF;
END IF;
    IF
_reason IS NULL THEN
SELECT id, enabled
INTO _user_id, _user_enabled
FROM supla_user
WHERE email = _username LIMIT 1;
IF
_user_id IS NULL THEN
            SET _reason = 1; -- NOT_EXISTS
        ELSEIF
NOT _user_enabled THEN
            SET _reason = 4; -- DISABLED
END IF;
END IF;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_delete_calcfg_queue` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_delete_calcfg_queue`(IN `_user_id` INT, IN `_iodevice_id` INT)
    MODIFIES SQL DATA
DELETE
FROM `supla_calcfg_queue`
WHERE `user_id` = _user_id
  AND `iodevice_id` = _iodevice_id;;
DELIMITER;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_disable_schedule` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_disable_schedule`(IN `_user_id` INT, IN `_id` INT)
BEGIN
UPDATE supla_schedule
SET enabled = 0
WHERE id = _id
  AND user_id = _user_id;
DELETE
FROM supla_scheduled_executions
WHERE schedule_id = _id
  AND planned_timestamp >= UTC_TIMESTAMP();
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_enable_schedule` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_enable_schedule`(IN `_user_id` INT, IN `_id` INT)
UPDATE supla_schedule
SET enabled               = 1,
    next_calculation_date = UTC_TIMESTAMP()
WHERE id = _id
  AND user_id = _user_id
  AND enabled != 1;;
DELIMITER;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_get_device_firmware_url` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_get_device_firmware_url`(IN `in_device_id` INT, IN `in_platform` TINYINT, IN `in_fparam1` INT, IN `in_fparam2` INT, IN `in_fparam3` INT, IN `in_fparam4` INT, OUT `out_protocols` TINYINT, OUT `out_host` VARCHAR(100), OUT `out_port` INT, OUT `out_path` VARCHAR(100))
    NO SQL
BEGIN

SET
@var_protocols = 0;
SET
@var_host = '';
SET
@var_port = 0;
SET
@var_path = '';

SET
@fparam1 = in_fparam1;
SET
@fparam2 = in_fparam2;
SET
@fparam3 = in_fparam3;
SET
@fparam4 = in_fparam4;
SET
@platform = in_platform;
SET
@device_id = in_device_id;

SET
@update_count = 0;
SELECT COUNT(*)
INTO @update_count
FROM `esp_update_log`
WHERE `device_id` = @device_id
  AND `date` + INTERVAL 30 MINUTE >= NOW();

IF
@update_count = 0 THEN

SELECT u.`protocols`, u.`host`, u.`port`, u.`path`
INTO @var_protocols, @var_host, @var_port, @var_path
FROM supla_iodevice AS d,
     esp_update AS u
WHERE d.id = @device_id
  AND u.`platform` = @platform
  AND u.`fparam1` = @fparam1
  AND u.`fparam2` = @fparam2
  AND @fparam3 = u.`fparam3`
  AND @fparam4 = u.`fparam4`
  AND u.`device_name` = d.name
  AND u.`latest_software_version` != d.`software_version` AND

(
version_to_int(d.`software_version`) = 0 OR
version_to_int(u.`latest_software_version`) = 0 OR
version_to_int(u.`latest_software_version`) > version_to_int(d.`software_version`)
)

AND ( u.`device_id` = 0 OR u.`device_id` = @device_id ) LIMIT 1;

END IF;

INSERT INTO `esp_update_log`(`date`, `device_id`, `platform`, `fparam1`, `fparam2`, `fparam3`, `fparam4`)
VALUES (NOW(), in_device_id, in_platform, in_fparam1, in_fparam2, in_fparam3, in_fparam4);

SET
out_protocols = @var_protocols;
SET
out_host = @var_host;
SET
out_port = @var_port;
SET
out_path = @var_path;

END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_mark_gate_closed` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_mark_gate_closed`(IN `_channel_id` INT)
    MODIFIES SQL DATA
UPDATE
    `supla_auto_gate_closing`
SET seconds_open    = NULL,
    closing_attempt = NULL,
    last_seen_open  = NULL
WHERE channel_id = _channel_id;;
DELIMITER;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_mark_gate_open` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_mark_gate_open`(IN `_channel_id` INT)
    MODIFIES SQL DATA
BEGIN
    -- We assume the server will mark open gates at least every minute.
UPDATE
    `supla_auto_gate_closing`
SET seconds_open    = NULL,
    closing_attempt = NULL,
    last_seen_open  = NULL
WHERE channel_id = _channel_id
  AND last_seen_open IS NOT NULL
  AND TIMESTAMPDIFF(MINUTE, last_seen_open, UTC_TIMESTAMP()) >= 4;

UPDATE
    `supla_auto_gate_closing`
SET seconds_open   = IFNULL(seconds_open, 0) + IFNULL(
        UNIX_TIMESTAMP(UTC_TIMESTAMP()) - UNIX_TIMESTAMP(last_seen_open),
        0),
    last_seen_open = UTC_TIMESTAMP()
WHERE channel_id = _channel_id;

SELECT max_time_open - seconds_open AS `seconds_left`
FROM `supla_auto_gate_closing`
WHERE channel_id = _channel_id;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_mqtt_broker_auth` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_mqtt_broker_auth`(IN `in_suid` VARCHAR(255) CHARSET utf8mb4, IN `in_password` VARCHAR(255) CHARSET utf8mb4)
    READS SQL DATA
BEGIN
    SET
@hashed_password = SHA2(in_password, 512);
SELECT 1
FROM supla_user su
         LEFT JOIN supla_oauth_client_authorizations soca ON su.id = soca.user_id
WHERE mqtt_broker_enabled = 1
  AND short_unique_id = BINARY in_suid
      AND (su.mqtt_broker_auth_password = @hashed_password COLLATE utf8mb4_unicode_ci OR soca.mqtt_broker_auth_password = @hashed_password COLLATE utf8mb4_unicode_ci)
    LIMIT 1;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_oauth_add_client_for_app` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_oauth_add_client_for_app`(IN `_random_id` VARCHAR(255) CHARSET utf8, IN `_secret` VARCHAR(255) CHARSET utf8, OUT `_id` INT(11))
    NO SQL
BEGIN
SET
@lck = 0;
SET
@id_exists = 0;
SELECT GET_LOCK('oauth_add_client', 2)
INTO @lck;
IF
@lck = 1 THEN
SELECT id
INTO @id_exists
FROM `supla_oauth_clients`
WHERE `type` = 2 LIMIT 1;
IF
@id_exists <> 0 THEN
SELECT @id_exists
INTO _id;
ELSE
     INSERT INTO `supla_oauth_clients`(
         `random_id`, `redirect_uris`,
         `secret`, `allowed_grant_types`, `type`) VALUES
     (_random_id, 'a:0:{}', _secret,'a:2:{i:0;s:8:"password";i:1;s:13:"refresh_token";}',2);

SELECT LAST_INSERT_ID()
INTO _id;
SELECT RELEASE_LOCK('oauth_add_client')
INTO @lck;
END IF;
END IF;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_oauth_add_token_for_alexa_discover` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_oauth_add_token_for_alexa_discover`(IN `_user_id` INT)
BEGIN
    DECLARE
characters VARCHAR(62) DEFAULT 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    DECLARE
i INT DEFAULT 1;
    DECLARE
svr VARCHAR(168) DEFAULT '';
    DECLARE
token VARCHAR(255) DEFAULT NULL;
    DECLARE
client_id INT DEFAULT 0;

SELECT t.client_id, SUBSTRING_INDEX(t.token, '.', -1)
INTO client_id, svr
FROM `supla_oauth_refresh_tokens` t
WHERE t.user_id = _user_id
  AND t.client_id IN (SELECT id FROM `supla_oauth_clients` WHERE name = 'AMAZON ALEXA')
ORDER BY expires_at DESC LIMIT 1;

SELECT t.token
INTO token
FROM `supla_oauth_access_tokens` t
WHERE t.client_id = client_id
  AND name = 'ALEXA DISCOVER'
  AND user_id = _user_id
  AND expires_at - UNIX_TIMESTAMP() >= 60;

IF
token IS NOT NULL THEN
SELECT token;
ELSE
        SET token = '';

        WHILE
i <= 86
            DO
                SET token = CONCAT(token, SUBSTRING(characters, FLOOR(RAND() * 62) + 1, 1));
                SET
i = i + 1;
END WHILE;

        IF
client_id > 0 THEN
            SET token = CONCAT(token, '.', svr);

INSERT INTO `supla_oauth_access_tokens`(`client_id`, `user_id`, `token`, `expires_at`, `scope`, `name`, `access_id`,
                                        `issuer_browser_string`)
VALUES (client_id, _user_id, token, UNIX_TIMESTAMP() + 3600, 'channels_r iodevices_r locations_r account_r scenes_r',
        'ALEXA DISCOVER', NULL, 'supla-server');

SELECT token;
END IF;
END IF;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_oauth_add_token_for_app` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_oauth_add_token_for_app`(IN `_user_id` INT(11), IN `_token` VARCHAR(255) CHARSET utf8, IN `_expires_at` INT(11), IN `_access_id` INT(11), OUT `_id` INT(11))
    NO SQL
BEGIN
SET
@client_id = 0;
SELECT `id`
INTO @client_id
FROM `supla_oauth_clients`
WHERE `type` = 2 LIMIT 1;
IF
@client_id <> 0 AND EXISTS(SELECT 1 FROM `supla_accessid` WHERE `user_id` = _user_id AND `id` = _access_id) THEN
  INSERT INTO `supla_oauth_access_tokens`(`client_id`, `user_id`, `token`, `expires_at`, `scope`, `access_id`) VALUES
   (@client_id, _user_id, _token, _expires_at, 'channels_r channels_files', _access_id);
SELECT LAST_INSERT_ID()
INTO _id;
END IF;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_on_authentication_failure` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_on_authentication_failure`(
    IN `_username` VARCHAR(255), IN `_ip` VARCHAR(45), IN `_reason` INT
)
    MODIFIES SQL DATA
BEGIN
    DECLARE
_user_id INT DEFAULT NULL;
    DECLARE
_user_enabled BOOLEAN DEFAULT NULL;
    DECLARE
_packed_ip BINARY(16);
    IF
_username IS NULL OR _reason IS NULL OR _reason NOT IN (0, 1, 2, 3, 4)
        OR (_ip IS NOT NULL AND INET6_ATON(_ip) IS NULL) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid authentication result parameters';
END IF;
    SET
_packed_ip = IF(INET_ATON(_ip) IS NOT NULL,
        CONCAT(UNHEX('00000000000000000000FFFF'), INET6_ATON(_ip)), INET6_ATON(_ip));
SELECT id, enabled
INTO _user_id, _user_enabled
FROM supla_user
WHERE email = _username LIMIT 1;
INSERT INTO supla_audit (user_id, event, created_at, ip, text_param, int_param)
VALUES (_user_id, 2, UTC_TIMESTAMP(), _packed_ip, _username, _reason);
IF
_user_id IS NOT NULL AND _user_enabled AND _reason <> 3 THEN
        INSERT INTO supla_email_notifications (body, headers, queue_name, created_at, available_at)
        VALUES (JSON_OBJECT('template', 'failed_auth_attempt', 'userId', _user_id,
                    'data', JSON_OBJECT('ip', _ip)), '[]', 'supla-server', NOW(), NOW());
END IF;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_on_authentication_success` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_on_authentication_success`(IN `_username` VARCHAR(255), IN `_ip` VARCHAR(45))
    MODIFIES SQL DATA
BEGIN
    DECLARE
_user_id INT DEFAULT NULL;
    DECLARE
_packed_ip BINARY(16);
    IF
_username IS NULL OR (_ip IS NOT NULL AND INET6_ATON(_ip) IS NULL) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid authentication result parameters';
END IF;
    SET
_packed_ip = IF(INET_ATON(_ip) IS NOT NULL,
        CONCAT(UNHEX('00000000000000000000FFFF'), INET6_ATON(_ip)), INET6_ATON(_ip));
SELECT id
INTO _user_id
FROM supla_user
WHERE email = _username LIMIT 1;
INSERT INTO supla_audit (user_id, event, created_at, ip, text_param, int_param)
VALUES (_user_id, 1, UTC_TIMESTAMP(), _packed_ip, _username, NULL);
IF
_user_id IS NOT NULL THEN
        INSERT INTO supla_email_notifications (body, headers, queue_name, created_at, available_at)
        VALUES (JSON_OBJECT('template', 'successful_auth_attempt', 'userId', _user_id,
                    'data', JSON_OBJECT('ip', _ip)), '[]', 'supla-server', NOW(), NOW());
END IF;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_on_channeladded` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_on_channeladded`(IN `_device_id` INT, IN `_channel_id` INT)
    NO SQL
BEGIN
                SET
@type = NULL;
SELECT type
INTO @type
FROM supla_dev_channel
WHERE `func` = 0
  AND id = _channel_id;
IF
@type = 3000 THEN
UPDATE supla_dev_channel
SET `func` = 40
WHERE id = _channel_id;
END IF;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_on_newclient` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_on_newclient`(IN `_client_id` INT)
    NO SQL
BEGIN
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_on_newdevice` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_on_newdevice`(IN `_device_id` INT)
    MODIFIES SQL DATA
BEGIN
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_register_device_managed_push` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_register_device_managed_push`(IN `_user_id` INT, IN `_device_id` INT, IN `_channel_id` INT, IN `_sm_title` TINYINT,
                                                      IN `_sm_body` TINYINT, IN `_sm_sound` TINYINT)
INSERT INTO `supla_push_notification`(`user_id`,
                                      `iodevice_id`,
                                      `channel_id`,
                                      `managed_by_device`,
                                      `title`,
                                      `body`,
                                      `sound`)
SELECT _user_id,
       _device_id,
       CASE _channel_id
           WHEN 0 THEN NULL
           ELSE _channel_id END,
       1,
       CASE _sm_title WHEN 0 THEN NULL ELSE '' END,
       CASE _sm_body WHEN 0 THEN NULL ELSE '' END,
       CASE _sm_sound WHEN 0 THEN NULL ELSE 0 END
FROM DUAL
WHERE NOT EXISTS(SELECT id
                 FROM `supla_push_notification`
                 WHERE user_id = _user_id
                   AND iodevice_id = _device_id
                   AND managed_by_device = 1
                   AND ((_channel_id = 0 AND channel_id IS NULL)
                     OR (channel_id != 0 AND channel_id =
                                             _channel_id))
    LIMIT 1);;
DELIMITER;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_remove_push_recipients` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_remove_push_recipients`(IN `_user_id` INT, IN `_client_id` INT)
UPDATE supla_client
SET push_token = NULL
WHERE id = _client_id
  AND user_id = _user_id;;
DELIMITER;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_resource_access_pending` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_resource_access_pending`(
    IN p_user INT, IN p_destination INT, IN p_channel INT,
    IN p_permissions INT, IN p_mode INT, IN p_allow BOOLEAN
)
    MODIFIES SQL DATA
proc:
BEGIN
    DECLARE
v_done BOOLEAN DEFAULT FALSE;
    DECLARE
v_lock INT DEFAULT NULL;
    DECLARE
v_source INT DEFAULT NULL;
    DECLARE
v_type INT;
    DECLARE
v_function INT;
    DECLARE
v_source_virtual BOOLEAN;
    DECLARE
v_device_virtual BOOLEAN;
    DECLARE
v_flags INT;
    DECLARE
v_root BIGINT UNSIGNED;
    DECLARE
v_channels VARBINARY(512);
    DECLARE
v_actions INT;
    DECLARE
v_offset INT DEFAULT 1;
    DECLARE
v_found BOOLEAN DEFAULT FALSE;
    DECLARE
v_entry INT DEFAULT NULL;
    DECLARE
v_status INT;
    DECLARE
v_old_permissions INT;
    DECLARE
v_peer BOOLEAN;
    DECLARE
v_old_source INT;
    DECLARE
v_old_type INT;
    DECLARE
v_old_function INT;
    DECLARE
v_grant INT;
    DECLARE
v_coverage INT DEFAULT 0;
    DECLARE
v_missing INT;
    DECLARE
accepted CURSOR FOR
SELECT a.permissions
FROM supla_suplan_acl a
         JOIN supla_dev_channel c ON c.id = a.source_channel_id AND c.user_id = a.user_id
    AND c.iodevice_id = a.source_device_id AND c.type = a.source_type AND c.func = a.source_function AND c.func <> 0
         LEFT JOIN supla_dev_channel b ON b.id = a.binding_target_channel_id
    AND b.user_id = a.user_id AND b.iodevice_id = a.destination_device_id
         LEFT JOIN supla_dev_channel cfg ON cfg.id = a.configuration_channel_id AND cfg.user_id = a.user_id
WHERE a.user_id = p_user
  AND a.destination_device_id = p_destination
  AND a.source_channel_id = p_channel
  AND a.source_device_id = v_source
  AND a.status = 2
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
DECLARE
CONTINUE HANDLER FOR NOT FOUND SET v_done = TRUE;
    IF
@@in_transaction = 0 OR p_permissions IS NULL OR p_permissions NOT BETWEEN 1 AND 7
        OR p_mode IS NULL OR p_mode NOT IN (1, 2) OR (p_mode = 2 AND p_permissions <> 1)
        OR p_allow IS NULL OR p_allow NOT IN (0, 1) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid SupLAN demand';
END IF;
SELECT id
INTO v_lock
FROM supla_user
WHERE id = p_user FOR UPDATE;
IF
v_lock IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unknown SupLAN account';
END IF;
    SET
v_lock = NULL;
SELECT id
INTO v_lock
FROM supla_iodevice
WHERE id = p_destination
  AND user_id = p_user
  AND is_virtual = 0
  AND (flags & 524288) <> 0 FOR UPDATE;
IF
v_lock IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid SupLAN destination';
END IF;
    SET
v_done = FALSE;
SELECT c.iodevice_id,
       c.type,
       c.func,
       c.is_virtual,
       s.is_virtual,
       s.flags,
       s.suplan_root_epoch,
       s.suplan_accepted_channels,
       COALESCE(JSON_LENGTH(JSON_EXTRACT(c.properties, '$.actionTriggerCapabilities')), 0)
INTO v_source, v_type, v_function, v_source_virtual, v_device_virtual, v_flags, v_root, v_channels, v_actions
FROM supla_dev_channel c
         JOIN supla_iodevice s ON s.id = c.iodevice_id AND s.user_id = c.user_id
WHERE c.id = p_channel
  AND c.user_id = p_user
  AND c.func <> 0
  AND c.iodevice_id <> p_destination FOR UPDATE;
IF
v_source IS NULL OR ((p_permissions & 4) <> 0 AND (v_type <> 11000 OR v_function <> 700 OR v_actions = 0)) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid SupLAN resource';
END IF;
    IF
p_mode = 1 THEN
        WHILE v_offset <= OCTET_LENGTH(v_channels) DO
            IF SUBSTRING(v_channels, v_offset, 4) = UNHEX(LPAD(HEX(p_channel), 8, '0')) THEN SET v_found = TRUE;
END IF;
            SET
v_offset = v_offset + 4;
END WHILE;
        IF
v_device_virtual <> 0 OR v_source_virtual <> 0 OR (v_flags & 524288) = 0
            OR v_root IS NULL OR v_root NOT BETWEEN 1 AND 4294967294 OR v_channels IS NULL
            OR MOD(OCTET_LENGTH(v_channels), 4) <> 0 OR NOT v_found THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid SupLAN peer resource';
END IF;
END IF;
    IF
NOT p_allow THEN LEAVE proc;
END IF;
    SET
v_done = FALSE;
OPEN accepted;
coverage_loop
: LOOP
        FETCH accepted INTO v_grant;
        IF
v_done THEN LEAVE coverage_loop;
END IF;
        SET
v_coverage = v_coverage | v_grant;
END LOOP;
CLOSE accepted;
IF
(v_coverage & 2) <> 0 THEN SET v_coverage = v_coverage | 1;
END IF;
    SET
v_missing = p_permissions & ~v_coverage;
    IF
(v_missing & 2) <> 0 THEN SET v_missing = v_missing & 6;
END IF;
    IF
v_missing = 0 THEN LEAVE proc;
END IF;
    SET
v_done = FALSE;
SELECT id, status, permissions, peer_requested, source_device_id, source_type, source_function
INTO v_entry, v_status, v_old_permissions, v_peer, v_old_source, v_old_type, v_old_function
FROM supla_suplan_acl
WHERE user_id = p_user
  AND destination_device_id = p_destination
  AND source_channel_id = p_channel
  AND open_request = 1 FOR UPDATE;
IF
v_entry IS NULL THEN
        INSERT INTO supla_suplan_acl (user_id, source_device_id, source_channel_id, destination_device_id,
            origin, permissions, status, peer_requested, source_type, source_function, revision, created_at, open_request)
        VALUES (p_user, v_source, p_channel, p_destination, 2, v_missing, 1, p_mode = 1, v_type, v_function, 1, UTC_TIMESTAMP(), 1);
    ELSEIF
v_status = 1 THEN
        IF v_old_source <> v_source OR v_old_type <> v_type OR v_old_function <> v_function OR v_peer IS NULL THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Stale SupLAN request';
END IF;
        SET
v_missing = v_old_permissions | v_missing;
        IF
(v_missing & 2) <> 0 THEN SET v_missing = v_missing & 6;
END IF;
        IF
v_missing <> v_old_permissions OR (p_mode = 1 AND NOT v_peer) THEN
UPDATE supla_suplan_acl
SET permissions    = v_missing,
    peer_requested = (v_peer OR p_mode = 1),
    revision       = revision + 1
WHERE id = v_entry;
END IF;
END IF;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_set_channel_caption` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_set_channel_caption`(IN `_user_id` INT, IN `_channel_id` INT, IN `_caption` VARCHAR(100) CHARSET utf8mb4,
                                             IN `_only_when_not_null` BIT)
    MODIFIES SQL DATA
BEGIN
UPDATE supla_dev_channel
SET caption = _caption
WHERE id = _channel_id
  AND user_id = _user_id
  AND (caption IS NULL OR _only_when_not_null = 0);
SELECT ROW_COUNT();
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_set_channel_function` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_set_channel_function`(IN `_user_id` INT, IN `_channel_id` INT, IN `_func` INT)
    NO SQL
UPDATE supla_dev_channel
SET func = _func
WHERE id = _channel_id
  AND user_id = _user_id
  AND type = 8000;;
DELIMITER;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_set_channel_group_caption` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_set_channel_group_caption`(
    IN `_user_id` INT,
    IN `_channel_group_id` INT,
    IN `_caption` VARCHAR(255) CHARSET utf8mb4
)
    MODIFIES SQL DATA
BEGIN
UPDATE
    supla_dev_channel_group
SET caption = _caption
WHERE id = _channel_group_id
  AND user_id = _user_id;
SELECT ROW_COUNT();
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_set_channel_json_config` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_set_channel_json_config`(IN `_user_id` INT, IN `_channel_id` INT, IN `_user_config` TEXT CHARSET utf8mb4,
                                                 IN `_user_config_md5` VARCHAR(32), IN `_properties` TEXT CHARSET utf8mb4,
                                                 IN `_properties_md5` VARCHAR(32))
    MODIFIES SQL DATA
BEGIN
UPDATE supla_dev_channel
SET user_config = _user_config,
    properties  = _properties
WHERE id = _channel_id
  AND user_id = _user_id
  AND MD5(IFNULL(user_config, '')) = _user_config_md5
  AND MD5(IFNULL(properties, '')) = _properties_md5;
SELECT ABS(STRCMP(user_config, _user_config COLLATE utf8mb4_unicode_ci)) + ABS(STRCMP(properties, _properties COLLATE utf8mb4_unicode_ci))
FROM supla_dev_channel
WHERE id = _channel_id
  AND user_id = _user_id;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_set_closing_attempt` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_set_closing_attempt`(IN `_channel_id` INT)
    MODIFIES SQL DATA
UPDATE
    `supla_auto_gate_closing`
SET closing_attempt = UTC_TIMESTAMP()
WHERE channel_id = _channel_id;;
DELIMITER;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_set_device_json_config` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_set_device_json_config`(IN `_user_id` INT, IN `_device_id` INT, IN `_user_config` VARCHAR(4096),
                                                IN `_user_config_md5` VARCHAR(32), IN `_properties` VARCHAR(2048),
                                                IN `_properties_md5` VARCHAR(32))
    MODIFIES SQL DATA
BEGIN
UPDATE supla_iodevice
SET user_config = _user_config,
    properties  = _properties
WHERE id = _device_id
  AND user_id = _user_id
  AND MD5(IFNULL(user_config, '')) = _user_config_md5
  AND MD5(IFNULL(properties, '')) = _properties_md5;
SELECT ABS(STRCMP(user_config, _user_config)) + ABS(STRCMP(properties, _properties))
FROM supla_iodevice
WHERE id = _device_id
  AND user_id = _user_id;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_set_location_caption` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_set_location_caption`(
    IN `_user_id` INT,
    IN `_location_id` INT,
    IN `_caption` VARCHAR(100) CHARSET utf8mb4
)
    MODIFIES SQL DATA
BEGIN
UPDATE
    supla_location
SET caption = _caption
WHERE id = _location_id
  AND user_id = _user_id;
SELECT ROW_COUNT();
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_set_registration_enabled` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_set_registration_enabled`(IN `user_id` INT, IN `iodevice_sec` INT, IN `client_sec` INT)
    NO SQL
BEGIN IF
iodevice_sec >= 0 THEN SET @date = NULL; IF
iodevice_sec > 0 THEN SET @date = DATE_ADD(UTC_TIMESTAMP, INTERVAL iodevice_sec SECOND);
END IF;
UPDATE supla_user
SET iodevice_reg_enabled = @date
WHERE id = user_id;
END IF; IF
client_sec >= 0 THEN SET @date = NULL; IF
client_sec > 0 THEN SET @date = DATE_ADD(UTC_TIMESTAMP, INTERVAL client_sec SECOND);
END IF;
UPDATE supla_user
SET client_reg_enabled = @date
WHERE id = user_id;
END IF;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_set_scene_caption` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_set_scene_caption`(
    IN `_user_id` INT,
    IN `_scene_id` INT,
    IN `_caption` VARCHAR(255) CHARSET utf8mb4
)
    MODIFIES SQL DATA
BEGIN
UPDATE
    supla_scene
SET caption = _caption
WHERE id = _scene_id
  AND user_id = _user_id;
SELECT ROW_COUNT();
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_suplan_accept_identity` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_suplan_accept_identity`(
    IN p_user INT, IN p_device INT, IN p_root BIGINT UNSIGNED, IN p_channels BLOB
)
    MODIFIES SQL DATA
BEGIN
    DECLARE
v_lock INT DEFAULT NULL;
    DECLARE
v_channel BIGINT UNSIGNED;
    DECLARE
v_previous BIGINT UNSIGNED DEFAULT 0;
    DECLARE
v_offset INT DEFAULT 1;

    IF
@@in_transaction = 0 OR p_root IS NULL OR p_root NOT BETWEEN 1 AND 4294967294
        OR p_channels IS NULL OR OCTET_LENGTH(p_channels) > 512 OR MOD(OCTET_LENGTH(p_channels), 4) <> 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid accepted SupLAN identity';
END IF;

SELECT id
INTO v_lock
FROM supla_user
WHERE id = p_user FOR UPDATE;
IF
v_lock IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unknown SupLAN account';
END IF;

    SET
v_lock = NULL;
SELECT id
INTO v_lock
FROM supla_iodevice
WHERE id = p_device
  AND user_id = p_user
  AND is_virtual = 0
  AND (flags & 524288) <> 0 FOR UPDATE;
IF
v_lock IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid SupLAN identity device';
END IF;

    WHILE
v_offset <= OCTET_LENGTH(p_channels) DO
        SET v_channel = CONV(HEX(SUBSTRING(p_channels, v_offset, 4)), 16, 10);
        IF
v_channel <= v_previous OR v_channel > 2147483647 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid SupLAN identity channel order';
END IF;
        SET
v_lock = NULL;
SELECT id
INTO v_lock
FROM supla_dev_channel
WHERE id = v_channel
  AND user_id = p_user
  AND iodevice_id = p_device FOR UPDATE;
IF
v_lock IS NULL THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid SupLAN identity channel owner';
END IF;
        SET
v_previous = v_channel;
        SET
v_offset = v_offset + 4;
END WHILE;

UPDATE supla_iodevice
SET suplan_root_epoch        = p_root,
    suplan_accepted_channels = p_channels
WHERE id = p_device
  AND user_id = p_user
  AND NOT (suplan_root_epoch <=> p_root AND suplan_accepted_channels <=> p_channels);
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_suplan_changed_ack` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_suplan_changed_ack`(
    IN p_user INT, IN p_peer INT, IN p_revision BIGINT UNSIGNED
)
    MODIFIES SQL DATA
BEGIN
    DECLARE
v_lock INT DEFAULT NULL;
    IF
@@in_transaction = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'SupLAN requires caller transaction';
END IF;
SELECT id
INTO v_lock
FROM supla_user
WHERE id = p_user FOR UPDATE;
IF
v_lock IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unknown SupLAN account';
END IF;
UPDATE supla_suplan_peer_state
SET dirty = 0
WHERE user_id = p_user
  AND id = p_peer
  AND change_revision = p_revision
  AND dirty = 1;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_suplan_cleanup` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_suplan_cleanup`(IN p_user INT, IN p_device INT)
    MODIFIES SQL DATA
BEGIN
    DECLARE
v_done BOOLEAN DEFAULT FALSE;
    DECLARE
v_lock INT DEFAULT NULL;
    DECLARE
v_existing INT DEFAULT NULL;
    DECLARE
v_id INT;
    DECLARE
v_source INT;
    DECLARE
v_destination INT;
    DECLARE
pairs CURSOR FOR
SELECT id, source_device_id, destination_device_id
FROM supla_suplan_peer_state
WHERE user_id = p_user
  AND (source_device_id = p_device OR destination_device_id = p_device)
ORDER BY source_device_id, destination_device_id FOR UPDATE;
DECLARE
CONTINUE HANDLER FOR NOT FOUND SET v_done = TRUE;
    IF
@@in_transaction = 0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'SupLAN requires caller transaction';
END IF;
SELECT id
INTO v_lock
FROM supla_user
WHERE id = p_user FOR UPDATE;
IF
v_lock IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unknown SupLAN account';
END IF;
    SET
v_done = FALSE;
SELECT id
INTO v_existing
FROM supla_iodevice
WHERE id = p_device
  AND user_id = p_user FOR UPDATE;
IF
v_existing IS NOT NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'SupLAN device still exists';
END IF;
    SET
v_done = FALSE;
OPEN pairs;
pair_loop
: LOOP
        FETCH pairs INTO v_id, v_source, v_destination;
        IF
v_done THEN LEAVE pair_loop;
END IF;
UPDATE supla_suplan_peer_state
SET source_removed      = IF(v_source = p_device, 1, source_removed),
    destination_removed = IF(v_destination = p_device, 1, destination_removed)
WHERE id = v_id;
CALL supla_suplan_project(p_user, v_source, v_destination, FALSE);
UPDATE supla_suplan_peer_state
SET source_empty_acked      = IF(v_source = p_device, 1, source_empty_acked),
    destination_empty_acked = IF(v_destination = p_device, 1, destination_empty_acked)
WHERE id = v_id;
UPDATE supla_suplan_peer_state
SET destination_empty_acked = 1
WHERE id = v_id
  AND source_removed = 1
  AND provisioned_root_epoch = 0
  AND provisioned_peer_generation = 0;
DELETE
FROM supla_suplan_peer_state
WHERE id = v_id
  AND source_empty_acked = 1
  AND destination_empty_acked = 1;
END LOOP;
CLOSE pairs;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_suplan_observe_root` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_suplan_observe_root`(IN p_user INT, IN p_peer INT)
    MODIFIES SQL DATA
BEGIN
    DECLARE
v_lock INT DEFAULT NULL;
    IF
@@in_transaction = 0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'SupLAN requires caller transaction';
END IF;
SELECT id
INTO v_lock
FROM supla_user
WHERE id = p_user FOR UPDATE;
IF
v_lock IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unknown SupLAN account';
END IF;
UPDATE supla_suplan_peer_state a LEFT JOIN supla_iodevice s
ON s.id = a.source_device_id AND s.user_id = a.user_id
    SET a.source_empty_acked = 1
WHERE a.user_id = p_user
  AND a.id = p_peer
  AND a.lifecycle = 2
  AND a.source_empty_acked = 0
  AND (a.source_removed = 1
   OR (a.provisioned_root_epoch <> 0
  AND s.suplan_root_epoch IS NOT NULL
  AND s.suplan_accepted_channels IS NOT NULL
  AND s.suplan_root_epoch <> a.provisioned_root_epoch));
DELETE
FROM supla_suplan_peer_state
WHERE user_id = p_user
  AND id = p_peer
  AND source_empty_acked = 1
  AND destination_empty_acked = 1
  AND (source_removed = 1 OR destination_removed = 1);
UPDATE supla_suplan_peer_state
SET lifecycle = 3
WHERE user_id = p_user
  AND id = p_peer
  AND source_empty_acked = 1
  AND destination_empty_acked = 1;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_suplan_peer_ack` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_suplan_peer_ack`(
    IN p_user INT, IN p_peer INT, IN p_root BIGINT UNSIGNED, IN p_generation BIGINT UNSIGNED,
    IN p_revision BIGINT UNSIGNED, IN p_side INT, IN p_empty BOOLEAN
)
    MODIFIES SQL DATA
BEGIN
    DECLARE
v_lock INT DEFAULT NULL;
    DECLARE
v_peer INT DEFAULT NULL;
    IF
@@in_transaction = 0 OR p_side IS NULL OR p_side NOT IN (1, 2) OR p_empty IS NULL
        OR p_empty NOT IN (0, 1) OR p_root IS NULL OR p_root NOT BETWEEN 1 AND 4294967294 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid SupLAN ACK';
END IF;
SELECT id
INTO v_lock
FROM supla_user
WHERE id = p_user FOR UPDATE;
IF
v_lock IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unknown SupLAN account';
END IF;
SELECT a.id
INTO v_peer
FROM supla_suplan_peer_state a
         LEFT JOIN supla_iodevice s ON s.id = a.source_device_id AND s.user_id = a.user_id
WHERE a.id = p_peer
  AND a.user_id = p_user
  AND a.peer_generation = p_generation
  AND a.acl_revision = p_revision
  AND ((p_empty = 1 AND OCTET_LENGTH(a.canonical_acl) = 0 AND a.lifecycle IN (2, 3) AND a.provisioned_root_epoch = p_root)
    OR (p_empty = 0 AND OCTET_LENGTH(a.canonical_acl) > 0 AND a.lifecycle = 1
        AND a.source_removed = 0 AND a.destination_removed = 0 AND s.suplan_root_epoch = p_root
        AND s.suplan_accepted_channels IS NOT NULL
        AND (p_side = 1 OR (a.provisioned_root_epoch = p_root AND a.provisioned_peer_generation = p_generation))))
    FOR UPDATE;
IF
v_peer IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Stale SupLAN ACK';
END IF;
    IF
p_empty THEN
UPDATE supla_suplan_peer_state
SET source_empty_acked      = IF(p_side = 1, 1, source_empty_acked),
    destination_empty_acked = IF(p_side = 2, 1, destination_empty_acked)
WHERE id = v_peer;
DELETE
FROM supla_suplan_peer_state
WHERE id = v_peer
  AND source_empty_acked = 1
  AND destination_empty_acked = 1
  AND (source_removed = 1 OR destination_removed = 1);
UPDATE supla_suplan_peer_state
SET lifecycle = 3
WHERE id = v_peer
  AND source_empty_acked = 1
  AND destination_empty_acked = 1;
ELSEIF
p_side = 1 THEN
UPDATE supla_suplan_peer_state
SET provisioned_root_epoch      = p_root,
    provisioned_peer_generation = p_generation
WHERE id = v_peer;
END IF;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_suplan_peer_demand` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_suplan_peer_demand`(IN p_user INT, IN p_destination INT, IN p_channel INT)
    MODIFIES SQL DATA
BEGIN
    DECLARE
v_lock INT DEFAULT NULL;
    DECLARE
v_source INT DEFAULT NULL;
    DECLARE
v_acl VARBINARY(534) DEFAULT NULL;
    DECLARE
v_offset INT DEFAULT 1;
    DECLARE
v_found BOOLEAN DEFAULT FALSE;
    IF
@@in_transaction = 0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'SupLAN requires caller transaction';
END IF;
SELECT id
INTO v_lock
FROM supla_user
WHERE id = p_user FOR UPDATE;
IF
v_lock IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unknown SupLAN account';
END IF;
SELECT iodevice_id
INTO v_source
FROM supla_dev_channel
WHERE id = p_channel
  AND user_id = p_user FOR UPDATE;
IF
v_source IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unknown SupLAN channel';
END IF;
CALL supla_suplan_project(p_user, v_source, p_destination, TRUE);
SELECT canonical_acl
INTO v_acl
FROM supla_suplan_peer_state
WHERE user_id = p_user
  AND source_device_id = v_source
  AND destination_device_id = p_destination FOR UPDATE;
WHILE
v_offset <= OCTET_LENGTH(v_acl) DO
        IF SUBSTRING(v_acl, v_offset, 5) = CONCAT(X'01', UNHEX(LPAD(HEX(p_channel), 8, '0'))) THEN
            SET v_found = TRUE;
END IF;
        SET
v_offset = v_offset + 6;
END WHILE;
    IF
NOT v_found THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'No committed SupLAN authority';
END IF;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_suplan_peer_distrust` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_suplan_peer_distrust`(
    IN p_user INT, IN p_peer INT, IN p_generation BIGINT UNSIGNED, IN p_revision BIGINT UNSIGNED
)
    MODIFIES SQL DATA
BEGIN
    DECLARE
v_lock INT DEFAULT NULL;
    DECLARE
v_peer INT DEFAULT NULL;
    IF
@@in_transaction = 0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'SupLAN requires caller transaction';
END IF;
SELECT id
INTO v_lock
FROM supla_user
WHERE id = p_user FOR UPDATE;
IF
v_lock IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unknown SupLAN account';
END IF;
SELECT id
INTO v_peer
FROM supla_suplan_peer_state
WHERE user_id = p_user
  AND id = p_peer
  AND peer_generation = p_generation
  AND acl_revision = p_revision
  AND peer_generation < 4294967295
  AND change_revision < 18446744073709551615 FOR UPDATE;
IF
v_peer IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Stale or exhausted SupLAN distrust';
END IF;
UPDATE supla_suplan_peer_state
SET peer_generation         = peer_generation + 1,
    acl_revision            = 1,
    source_empty_acked      = 0,
    destination_empty_acked = 0,
    dirty                   = 1,
    change_revision         = change_revision + 1
WHERE id = v_peer;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_suplan_peer_prepare` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_suplan_peer_prepare`(
    IN p_user INT, IN p_peer INT, IN p_generation BIGINT UNSIGNED, IN p_revision BIGINT UNSIGNED, IN p_root BIGINT UNSIGNED
)
    MODIFIES SQL DATA
BEGIN
    DECLARE
v_lock INT DEFAULT NULL;
    DECLARE
v_peer INT DEFAULT NULL;
    IF
@@in_transaction = 0 OR p_root IS NULL OR p_root NOT BETWEEN 1 AND 4294967294 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid SupLAN preparation';
END IF;
SELECT id
INTO v_lock
FROM supla_user
WHERE id = p_user FOR UPDATE;
IF
v_lock IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unknown SupLAN account';
END IF;
SELECT a.id
INTO v_peer
FROM supla_suplan_peer_state a
         JOIN supla_iodevice s ON s.id = a.source_device_id AND s.user_id = a.user_id
WHERE a.id = p_peer
  AND a.user_id = p_user
  AND a.peer_generation = p_generation
  AND a.acl_revision = p_revision
  AND s.suplan_root_epoch = p_root
  AND s.suplan_accepted_channels IS NOT NULL
  AND a.lifecycle = 1
  AND a.source_removed = 0
  AND a.destination_removed = 0 FOR UPDATE;
IF
v_peer IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Stale SupLAN preparation';
END IF;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_suplan_project` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_suplan_project`(
    IN p_user INT, IN p_source INT, IN p_destination INT, IN p_create BOOLEAN
)
    MODIFIES SQL DATA
proc:
BEGIN
    DECLARE
v_done BOOLEAN DEFAULT FALSE;
    DECLARE
v_lock INT DEFAULT NULL;
    DECLARE
v_id INT DEFAULT NULL;
    DECLARE
v_source_removed BOOLEAN DEFAULT FALSE;
    DECLARE
v_destination_removed BOOLEAN DEFAULT FALSE;
    DECLARE
v_channel INT;
    DECLARE
v_permissions INT;
    DECLARE
v_target INT;
    DECLARE
v_pair BINARY(8);
    DECLARE
v_previous BINARY(8);
    DECLARE
v_bindings VARBINARY(560) DEFAULT NULL;
    DECLARE
v_old_bindings VARBINARY(560);
    DECLARE
v_current INT DEFAULT 0;
    DECLARE
v_union INT DEFAULT 0;
    DECLARE
v_count INT DEFAULT 0;
    DECLARE
v_offset INT;
    DECLARE
v_member BOOLEAN;
    DECLARE
v_channels VARBINARY(512);
    DECLARE
v_root BIGINT UNSIGNED DEFAULT NULL;
    DECLARE
v_acl VARBINARY(534) DEFAULT X'';
    DECLARE
v_old VARBINARY(534);
    DECLARE
v_lifecycle INT;
    DECLARE
v_generation BIGINT UNSIGNED;
    DECLARE
v_revision BIGINT UNSIGNED;
    DECLARE
v_provisioned BIGINT UNSIGNED;
    DECLARE
entries CURSOR FOR
SELECT a.source_channel_id, a.permissions, a.binding_target_channel_id
FROM supla_v_suplan_valid_acl a
         JOIN supla_dev_channel c ON c.id = a.source_channel_id AND c.is_virtual = 0
         JOIN supla_iodevice s ON s.id = a.source_device_id AND s.user_id = a.user_id
    AND s.is_virtual = 0 AND (s.flags & 524288) <> 0
         JOIN supla_iodevice d ON d.id = a.destination_device_id AND d.user_id = a.user_id
    AND d.is_virtual = 0 AND (d.flags & 524288) <> 0
WHERE a.user_id = p_user
  AND a.source_device_id = p_source
  AND a.destination_device_id = p_destination
  AND v_source_removed = 0
  AND v_destination_removed = 0
ORDER BY a.source_channel_id, a.binding_target_channel_id, a.id FOR UPDATE;
DECLARE
CONTINUE HANDLER FOR NOT FOUND SET v_done = TRUE;

    IF
@@in_transaction = 0 OR p_source = p_destination OR p_create IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid SupLAN projection';
END IF;
SELECT id
INTO v_lock
FROM supla_user
WHERE id = p_user FOR UPDATE;
IF
v_lock IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unknown SupLAN account';
END IF;

    SET
v_done = FALSE;
SELECT id, source_removed, destination_removed
INTO v_id, v_source_removed, v_destination_removed
FROM supla_suplan_peer_state
WHERE user_id = p_user
  AND source_device_id = p_source
  AND destination_device_id = p_destination FOR UPDATE;
SET
v_done = FALSE;
SELECT suplan_root_epoch, suplan_accepted_channels
INTO v_root, v_channels
FROM supla_iodevice
WHERE id = p_source
  AND user_id = p_user FOR UPDATE;
SET
v_done = FALSE;

OPEN entries;
entry_loop
: LOOP
        FETCH entries INTO v_channel, v_permissions, v_target;
        IF
v_done THEN LEAVE entry_loop;
END IF;
        SET
v_member = FALSE;
        SET
v_offset = 1;
        WHILE
v_offset <= OCTET_LENGTH(v_channels) DO
            IF SUBSTRING(v_channels, v_offset, 4) = UNHEX(LPAD(HEX(v_channel), 8, '0')) THEN
                SET v_member = TRUE;
END IF;
            SET
v_offset = v_offset + 4;
END WHILE;
        IF
v_root BETWEEN 1 AND 4294967294 AND v_channels IS NOT NULL
            AND MOD(OCTET_LENGTH(v_channels), 4) = 0 AND v_member THEN
            IF v_current <> 0 AND v_current <> v_channel THEN
                SET v_count = v_count + 1;
                IF
v_count > 89 THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'SupLAN ACL capacity exceeded';
END IF;
                SET
v_acl = CONCAT(v_acl, X'01', UNHEX(LPAD(HEX(v_current), 8, '0')),
                    UNHEX(LPAD(HEX(IF((v_union & 2) <> 0, v_union & 6, v_union)), 2, '0')));
                SET
v_union = 0;
END IF;
            IF
v_target IS NOT NULL THEN
                SET v_pair = UNHEX(CONCAT(LPAD(HEX(v_channel), 8, '0'), LPAD(HEX(v_target), 8, '0')));
                IF
NOT (v_previous <=> v_pair) THEN
                    IF OCTET_LENGTH(v_bindings) >= 560 THEN
                        SIGNAL SQLSTATE '45001' SET MESSAGE_TEXT = 'SupLAN binding capacity exceeded';
END IF;
                    SET
v_bindings = CONCAT(IFNULL(v_bindings, X''), v_pair);
                    SET
v_previous = v_pair;
END IF;
END IF;
            SET
v_current = v_channel;
            SET
v_union = v_union | v_permissions;
END IF;
END LOOP;
CLOSE entries;
IF
v_current <> 0 THEN
        SET v_count = v_count + 1;
        IF
v_count > 89 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'SupLAN ACL capacity exceeded';
END IF;
        SET
v_acl = CONCAT(v_acl, X'01', UNHEX(LPAD(HEX(v_current), 8, '0')),
            UNHEX(LPAD(HEX(IF((v_union & 2) <> 0, v_union & 6, v_union)), 2, '0')));
END IF;

    IF
v_id IS NULL THEN
        IF NOT p_create OR OCTET_LENGTH(v_acl) = 0 THEN LEAVE proc;
END IF;
INSERT INTO supla_suplan_peer_state (user_id, source_device_id, destination_device_id, canonical_acl)
VALUES (p_user, p_source, p_destination, X'');
SET
v_id = LAST_INSERT_ID();
END IF;
SELECT lifecycle, peer_generation, acl_revision, canonical_acl, canonical_bindings, provisioned_root_epoch
INTO v_lifecycle, v_generation, v_revision, v_old, v_old_bindings, v_provisioned
FROM supla_suplan_peer_state
WHERE id = v_id FOR UPDATE;
-- NULL means never managed. Keep an explicit withdrawal for offline Destinations.
IF
v_bindings IS NULL AND v_old_bindings IS NOT NULL AND OCTET_LENGTH(v_acl) > 0 THEN
        SET v_bindings = X'';
END IF;
    IF
v_acl = v_old THEN
        IF NOT (v_bindings <=> v_old_bindings) THEN
UPDATE supla_suplan_peer_state
SET canonical_bindings = v_bindings,
    dirty              = 1,
    change_revision    = change_revision + 1
WHERE id = v_id;
END IF;
        LEAVE
proc;
END IF;
    IF
OCTET_LENGTH(v_acl) > 0 AND v_lifecycle <> 1 THEN
        IF v_root IS NOT NULL AND v_root = v_provisioned THEN SET v_generation = v_generation + 1;
END IF;
        SET
v_revision = 1;
        SET
v_lifecycle = 1;
    ELSEIF
v_revision = 4294967295 THEN
        SET v_generation = v_generation + 1;
        SET
v_revision = 1;
ELSE
        SET v_revision = v_revision + 1;
END IF;
    IF
v_generation > 4294967295 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'SupLAN generation exhausted';
END IF;
    IF
OCTET_LENGTH(v_acl) = 0 THEN SET v_lifecycle = 2;
END IF;
UPDATE supla_suplan_peer_state
SET lifecycle               = v_lifecycle,
    peer_generation         = v_generation,
    acl_revision            = v_revision,
    canonical_acl           = v_acl,
    canonical_bindings      = v_bindings,
    dirty                   = 1,
    change_revision         = change_revision + 1,
    source_empty_acked      = 0,
    destination_empty_acked = 0,
    provisioned_root_epoch  = IF(OCTET_LENGTH(v_acl) = 0 AND v_root BETWEEN 1 AND 4294967294, v_root, provisioned_root_epoch)
WHERE id = v_id;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_suplan_resource_cleanup` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_suplan_resource_cleanup`(IN p_user INT, IN p_channel INT)
    MODIFIES SQL DATA
BEGIN
    DECLARE
v_done BOOLEAN DEFAULT FALSE;
    DECLARE
v_lock INT DEFAULT NULL;
    DECLARE
v_existing INT DEFAULT NULL;
    DECLARE
v_source INT;
    DECLARE
v_destination INT;
    DECLARE
pairs CURSOR FOR
SELECT source_device_id, destination_device_id
FROM supla_suplan_peer_state
WHERE user_id = p_user
ORDER BY source_device_id, destination_device_id FOR UPDATE;
DECLARE
CONTINUE HANDLER FOR NOT FOUND SET v_done = TRUE;
    IF
@@in_transaction = 0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'SupLAN requires caller transaction';
END IF;
SELECT id
INTO v_lock
FROM supla_user
WHERE id = p_user FOR UPDATE;
IF
v_lock IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unknown SupLAN account';
END IF;
    SET
v_done = FALSE;
SELECT id
INTO v_existing
FROM supla_dev_channel
WHERE id = p_channel
  AND user_id = p_user FOR UPDATE;
IF
v_existing IS NOT NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'SupLAN channel still exists';
END IF;
    SET
v_done = FALSE;
OPEN pairs;
pair_loop
: LOOP
        FETCH pairs INTO v_source, v_destination;
        IF
v_done THEN LEAVE pair_loop;
END IF;
CALL supla_suplan_project(p_user, v_source, v_destination, FALSE);
END LOOP;
CLOSE pairs;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_update_amazon_alexa` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_update_amazon_alexa`(IN `_access_token` VARCHAR(1024) CHARSET utf8, IN `_refresh_token` VARCHAR(1024) CHARSET utf8, IN `_expires_in` INT, IN `_user_id` INT)
    NO SQL
BEGIN
UPDATE supla_amazon_alexa
SET `access_token`  = _access_token,
    `refresh_token` = _refresh_token,
    `expires_at`    = DATE_ADD(UTC_TIMESTAMP(), INTERVAL _expires_in second)
WHERE `user_id` = _user_id;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_update_calcfg_queue` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_update_calcfg_queue`(
    IN `_user_id` INT,
    IN `_iodevice_id` INT,
    IN `_queue` LONGTEXT CHARSET utf8mb4,
    IN `_valid_until` DATETIME
)
    MODIFIES SQL DATA
INSERT INTO `supla_calcfg_queue`
    (`user_id`, `iodevice_id`, `queue`, `valid_until`, `updated_at`)
VALUES
    (_user_id, _iodevice_id, _queue, _valid_until, UTC_TIMESTAMP())
ON DUPLICATE KEY
UPDATE
    `user_id` = _user_id,
    `queue` = _queue,
    `valid_until` = _valid_until,
    `updated_at` = UTC_TIMESTAMP();;
DELIMITER;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_update_channel_conflict_details` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_update_channel_conflict_details`(IN `_iodevice_id` INT, IN `_channel_number` INT,
                                                         IN `_details` VARCHAR(256) CHARSET utf8mb4)
    MODIFIES SQL DATA
UPDATE `supla_dev_channel`
SET `conflict_details` = _details
WHERE `iodevice_id` = _iodevice_id
  AND `channel_number` = _channel_number;;
DELIMITER;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_update_channel_extended_value` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_update_channel_extended_value`(
    IN `_id` INT,
    IN `_user_id` INT,
    IN `_type` TINYINT,
    IN `_value` VARBINARY(1024)
)
    NO SQL
BEGIN
UPDATE `supla_dev_channel_extended_value`
SET `update_time` = UTC_TIMESTAMP(),
    `type`        = _type,
    `value`       = _value
WHERE user_id = _user_id
  AND channel_id = _id;

IF
ROW_COUNT() = 0 THEN
        INSERT INTO `supla_dev_channel_extended_value` (`channel_id`, `user_id`, `update_time`, `type`, `value`)
        VALUES (_id, _user_id, UTC_TIMESTAMP(), _type, _value)
        ON DUPLICATE KEY
UPDATE `type` = _type, `value` = _value, `update_time` = UTC_TIMESTAMP();
END IF;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_update_channel_flags` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_update_channel_flags`(
    IN `_channel_id` INT,
    IN `_user_id` INT,
    IN `_flags` BIGINT
)
    NO SQL
UPDATE
    supla_dev_channel
SET flags = IFNULL(flags, 0) | IFNULL(_flags, 0)
WHERE
    id = _channel_id
  AND user_id = _user_id;;
DELIMITER;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_update_channel_functions` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_update_channel_functions`(IN `_channel_id` INT, IN `_user_id` INT, IN `_flist` INT)
    MODIFIES SQL DATA
UPDATE supla_dev_channel
SET flist = IFNULL(flist, 0) | IFNULL(_flist, 0)
WHERE id = _channel_id
  AND user_id = _user_id;;
DELIMITER;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_update_channel_params` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_update_channel_params`(
    IN `_id` INT,
    IN `_user_id` INT,
    IN `_param1` INT,
    IN `_param2` INT,
    IN `_param3` INT,
    IN `_param4` INT
)
    NO SQL
BEGIN
UPDATE
    supla_dev_channel
SET param1 = _param1,
    param2 = _param2,
    param3 = _param3,
    param4 = _param4
WHERE id = _id
  AND user_id = _user_id;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_update_channel_properties` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_update_channel_properties`(
    IN `_id` INT,
    IN `_user_id` INT,
    IN `_properties` VARCHAR(2048)
)
    NO SQL
BEGIN
UPDATE supla_dev_channel
SET properties = _properties
WHERE id = _id
  AND user_id = _user_id;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_update_channel_state` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_update_channel_state`(
    IN `_id` INT,
    IN `_user_id` INT,
    IN `_state` TEXT CHARSET utf8mb4
)
    NO SQL
BEGIN

UPDATE `supla_dev_channel_state`
SET `update_time` = UTC_TIMESTAMP(),
    `state`       = _state
WHERE user_id = _user_id
  AND channel_id = _id;

IF
ROW_COUNT() = 0 THEN
      INSERT INTO `supla_dev_channel_state` (`channel_id`, `user_id`, `update_time`, `state`)
         VALUES(_id, _user_id, UTC_TIMESTAMP(), _state)
      ON DUPLICATE KEY
UPDATE `state` = _state, update_time = UTC_TIMESTAMP();
END IF;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_update_channel_value` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_update_channel_value`(
    IN `_id` INT,
    IN `_user_id` INT,
    IN `_value` VARBINARY(8),
    IN `_validity_time_sec` INT
)
    NO SQL
BEGIN
    IF
_validity_time_sec > 0 THEN
        SET @valid_to = DATE_ADD(UTC_TIMESTAMP(), INTERVAL _validity_time_sec SECOND);
END IF;

UPDATE `supla_dev_channel_value`
SET `update_time` = UTC_TIMESTAMP(),
    `valid_to`    = @valid_to,
    `value`       = _value
WHERE user_id = _user_id
  AND channel_id = _id;

IF
ROW_COUNT() = 0 THEN
        INSERT INTO `supla_dev_channel_value` (`channel_id`, `user_id`, `update_time`, `valid_to`, `value`)
        VALUES (_id, _user_id, UTC_TIMESTAMP(), @valid_to, _value)
        ON DUPLICATE KEY
UPDATE `value` = _value, update_time = UTC_TIMESTAMP(), valid_to = @valid_to;
END IF;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_update_client` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_update_client`(IN `_access_id` INT(11), IN `_name` VARCHAR(100) CHARSET utf8mb4,
                                       IN `_last_ipv4` INT(10) UNSIGNED, IN `_software_version` VARCHAR(20) CHARSET utf8,
                                       IN `_protocol_version` INT(11), IN `_auth_key` VARCHAR(64) CHARSET utf8, IN `_id` INT(11))
    MODIFIES SQL DATA
BEGIN

UPDATE `supla_client`

SET `access_id`        = _access_id,
    `name`             = _name,
    `last_access_date` = UTC_TIMESTAMP(),
    `last_access_ipv4` = _last_ipv4,
    `software_version` = _software_version,
    `protocol_version` = _protocol_version
WHERE `id` = _id;

IF
_auth_key IS NOT NULL THEN
UPDATE `supla_client`
SET `auth_key` = _auth_key
WHERE `id` = _id
  AND `auth_key` IS NULL;
END IF;

END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_update_device_pairing_result` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_update_device_pairing_result`(IN `_iodevice_id` INT, IN `_pairing_result` VARCHAR(512) CHARSET utf8mb4)
    MODIFIES SQL DATA
UPDATE `supla_iodevice`
SET `pairing_result` = _pairing_result
WHERE `id` = _iodevice_id;;
DELIMITER;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_update_google_home` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_update_google_home`(IN `_access_token` VARCHAR(255) CHARSET utf8, IN `_user_id` INT)
    NO SQL
BEGIN
UPDATE supla_google_home
SET `access_token` = _access_token
WHERE `user_id` = _user_id;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_update_iodevice` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_update_iodevice`(IN `_name` VARCHAR(100) CHARSET utf8mb4, IN `_last_ipv4` INT(10) UNSIGNED,
                                         IN `_software_version` VARCHAR(20) CHARSET utf8, IN `_protocol_version` INT(11),
                                         IN `_original_location_id` INT(11), IN `_auth_key` VARCHAR(64) CHARSET utf8, IN `_id` INT(11),
                                         IN `_flags` INT(11))
    MODIFIES SQL DATA
BEGIN
    SET
@user_id = NULL;
    SET
@properies = NULL;
    SET
@user_config = NULL;

SELECT user_id,
       user_config,
       properties
INTO @user_id, @user_config, @properties
FROM `supla_iodevice`
WHERE id = _id
  AND software_version != _software_version
          AND properties LIKE '%otaUpdate%';

IF
@user_id IS NOT NULL THEN
        CALL supla_set_device_json_config(@user_id, _id,
                                              @user_config,
                                              MD5(IFNULL(@user_config, '')),
                                              JSON_REMOVE(@properties, '$.otaUpdate'),
                                              MD5(IFNULL(@properties, '')));

END IF;

UPDATE `supla_iodevice`
SET `name`               = _name,
    `last_connected`     = UTC_TIMESTAMP(),
    `last_ipv4`          = _last_ipv4,
    `software_version`   = _software_version,
    `protocol_version`   = _protocol_version,
    original_location_id = _original_location_id,
    `flags`              = IFNULL(`flags`, 0) | IFNULL(_flags, 0),
        channel_addition_blocked = 0
WHERE `id` = _id;

IF
_auth_key IS NOT NULL THEN
UPDATE `supla_iodevice`
SET `auth_key` = _auth_key
WHERE `id` = _id
  AND `auth_key` IS NULL;
END IF;

UPDATE `supla_dev_channel`
SET conflict_details = NULL
WHERE `iodevice_id` = _id
  AND conflict_details IS NOT NULL;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_update_push_notification_client_token` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_update_push_notification_client_token`(IN `_user_id` INT, IN `_client_id` INT,
                                                               IN `_token` VARCHAR(255) CHARSET utf8mb4, IN `_platform` TINYINT,
                                                               IN `_app_id` INT, IN `_devel_env` TINYINT,
                                                               IN `_profile_name` VARCHAR(50) CHARSET utf8mb4)
    MODIFIES SQL DATA
UPDATE supla_client
SET push_token             = _token,
    push_token_update_time = UTC_TIMESTAMP(),
    platform               = _platform,
    app_id                 = _app_id,
    devel_env              = _devel_env,
    profile_name           = _profile_name
WHERE id = _client_id
  AND user_id = _user_id;;
DELIMITER;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_update_state_webhook` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_update_state_webhook`(IN `_access_token` VARCHAR(255) CHARSET utf8, IN `_refresh_token` VARCHAR(255) CHARSET utf8, IN `_expires_in` INT, IN `_user_id` INT)
    NO SQL
BEGIN
UPDATE supla_state_webhooks
SET `access_token`  = _access_token,
    `refresh_token` = _refresh_token,
    `expires_at`    = DATE_ADD(UTC_TIMESTAMP(), INTERVAL _expires_in second)
WHERE `user_id` = _user_id;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `supla_update_subdevice` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
CREATE
DEFINER=`root`@`%` PROCEDURE `supla_update_subdevice`(IN `_id` INT, IN `_iodevice_id` INT, IN `_name` VARCHAR(200) CHARSET utf8mb4,
                                          IN `_software_version` VARCHAR(20) CHARSET utf8mb4,
                                          IN `_product_code` VARCHAR(50) CHARSET utf8mb4, IN `_serial_number` VARCHAR(50) CHARSET utf8mb4)
    MODIFIES SQL DATA
BEGIN
UPDATE supla_subdevice
SET updated_at = UTC_TIMESTAMP()
WHERE id = _id
  AND iodevice_id = _iodevice_id
  AND (!(name <=> NULLIF (_name, '') COLLATE utf8mb4_unicode_ci)
    OR !(software_version <=> NULLIF (_software_version, '') COLLATE utf8mb4_unicode_ci)
    OR !(product_code <=> NULLIF (_product_code, '') COLLATE utf8mb4_unicode_ci)
    OR !(serial_number <=> NULLIF (_serial_number, '') COLLATE utf8mb4_unicode_ci));

INSERT INTO supla_subdevice (id, iodevice_id, reg_date, name, software_version, product_code, serial_number)
VALUES (_id, _iodevice_id, UTC_TIMESTAMP(), NULLIF(_name, ''), NULLIF(_software_version, ''), NULLIF(_product_code, ''),
        NULLIF(_serial_number, '')) ON DUPLICATE KEY
UPDATE name = NULLIF (_name, ''),
    software_version = NULLIF (_software_version, ''),
    product_code = NULLIF (_product_code, ''),
    serial_number = NULLIF (_serial_number, '');
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Final view structure for view `supla_v_accessid_active`
--

/*!50001 DROP VIEW IF EXISTS `supla_v_accessid_active`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_uca1400_ai_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`%` SQL SECURITY DEFINER */
/*!50001 VIEW `supla_v_accessid_active` AS select `sa`.`id` AS `id`,`sa`.`user_id` AS `user_id`,`sa`.`password` AS `password`,`sa`.`caption` AS `caption`,`sa`.`enabled` AS `enabled`,`sa`.`active_from` AS `active_from`,`sa`.`active_to` AS `active_to`,`sa`.`active_hours` AS `active_hours`,`supla_is_now_active`(`sa`.`active_from`,`sa`.`active_to`,`sa`.`active_hours`,`su`.`timezone`) AS `is_now_active` from (`supla_accessid` `sa` join `supla_user` `su` on(`su`.`id` = `sa`.`user_id`)) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `supla_v_auto_gate_closing`
--

/*!50001 DROP VIEW IF EXISTS `supla_v_auto_gate_closing`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_uca1400_ai_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`%` SQL SECURITY DEFINER */
/*!50001 VIEW `supla_v_auto_gate_closing` AS select `c`.`user_id` AS `user_id`,`c`.`enabled` AS `enabled`,`dc`.`iodevice_id` AS `device_id`,`c`.`channel_id` AS `channel_id`,`supla_is_now_active`(`c`.`active_from`,`c`.`active_to`,`c`.`active_hours`,`u`.`timezone`) AS `is_now_active`,`c`.`max_time_open` AS `max_time_open`,`c`.`seconds_open` AS `seconds_open`,`c`.`closing_attempt` AS `closing_attempt`,`c`.`last_seen_open` AS `last_seen_open` from ((`supla_auto_gate_closing` `c` join `supla_user` `u`) join `supla_dev_channel` `dc`) where `c`.`user_id` = `u`.`id` and `c`.`channel_id` = `dc`.`id` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `supla_v_client`
--

/*!50001 DROP VIEW IF EXISTS `supla_v_client`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_uca1400_ai_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`%` SQL SECURITY DEFINER */
/*!50001 VIEW `supla_v_client` AS select `c`.`id` AS `id`,`c`.`access_id` AS `access_id`,`c`.`guid` AS `guid`,`c`.`name` AS `name`,`c`.`reg_ipv4` AS `reg_ipv4`,`c`.`reg_date` AS `reg_date`,`c`.`last_access_ipv4` AS `last_access_ipv4`,`c`.`last_access_date` AS `last_access_date`,`c`.`software_version` AS `software_version`,`c`.`protocol_version` AS `protocol_version`,`c`.`enabled` AS `enabled`,`a`.`user_id` AS `user_id` from (`supla_client` `c` join `supla_accessid` `a` on(`a`.`id` = `c`.`access_id`)) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `supla_v_client_channel`
--

/*!50001 DROP VIEW IF EXISTS `supla_v_client_channel`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_uca1400_ai_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`%` SQL SECURITY DEFINER */
/*!50001 VIEW `supla_v_client_channel` AS select `c`.`id` AS `id`,`c`.`type` AS `type`,`c`.`func` AS `func`,ifnull(`c`.`param1`,0) AS `param1`,ifnull(`c`.`param2`,0) AS `param2`,`c`.`caption` AS `caption`,ifnull(`c`.`param3`,0) AS `param3`,ifnull(`c`.`param4`,0) AS `param4`,`c`.`text_param1` AS `text_param1`,`c`.`text_param2` AS `text_param2`,`c`.`text_param3` AS `text_param3`,ifnull(`d`.`manufacturer_id`,0) AS `manufacturer_id`,ifnull(`d`.`product_id`,0) AS `product_id`,ifnull(`c`.`user_icon_id`,0) AS `user_icon_id`,`c`.`user_id` AS `user_id`,`c`.`channel_number` AS `channel_number`,`c`.`iodevice_id` AS `iodevice_id`,`cl`.`id` AS `client_id`,case ifnull(`c`.`location_id`,0) when 0 then `d`.`location_id` else `c`.`location_id` end AS `location_id`,ifnull(`c`.`alt_icon`,0) AS `alt_icon`,`d`.`protocol_version` AS `protocol_version`,ifnull(`c`.`flags`,0) AS `flags`,ifnull(`d`.`flags`,0) AS `device_flags`,`v`.`value` AS `value`,case when `v`.`valid_to` >= utc_timestamp() then time_to_sec(timediff(`v`.`valid_to`,utc_timestamp())) else NULL end AS `validity_time_sec`,`c`.`user_config` AS `user_config`,`c`.`properties` AS `properties`,`c`.`is_virtual` AS `is_virtual` from ((((((`supla_dev_channel` `c` join `supla_iodevice` `d` on(`d`.`id` = `c`.`iodevice_id`)) join `supla_location` `l` on(`l`.`id` = case ifnull(`c`.`location_id`,0) when 0 then `d`.`location_id` else `c`.`location_id` end)) join `supla_rel_aidloc` `r` on(`r`.`location_id` = `l`.`id`)) join `supla_accessid` `a` on(`a`.`id` = `r`.`access_id`)) join `supla_client` `cl` on(`cl`.`access_id` = `r`.`access_id`)) left join `supla_dev_channel_value` `v` on(`c`.`id` = `v`.`channel_id`)) where (`c`.`func` is not null and `c`.`func` <> 0 or `c`.`type` = 8000) and ifnull(`c`.`hidden`,0) = 0 and `d`.`enabled` = 1 and `l`.`enabled` = 1 and `a`.`enabled` = 1 */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `supla_v_client_channel_group`
--

/*!50001 DROP VIEW IF EXISTS `supla_v_client_channel_group`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_uca1400_ai_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`%` SQL SECURITY DEFINER */
/*!50001 VIEW `supla_v_client_channel_group` AS select `g`.`id` AS `id`,`g`.`func` AS `func`,`g`.`caption` AS `caption`,`g`.`user_id` AS `user_id`,`g`.`location_id` AS `location_id`,ifnull(`g`.`alt_icon`,0) AS `alt_icon`,ifnull(`g`.`user_icon_id`,0) AS `user_icon_id`,`cl`.`id` AS `client_id` from ((((`supla_dev_channel_group` `g` join `supla_location` `l` on(`l`.`id` = `g`.`location_id`)) join `supla_rel_aidloc` `r` on(`r`.`location_id` = `l`.`id`)) join `supla_accessid` `a` on(`a`.`id` = `r`.`access_id`)) join `supla_client` `cl` on(`cl`.`access_id` = `r`.`access_id`)) where `g`.`func` is not null and ifnull(`g`.`hidden`,0) = 0 and `g`.`func` <> 0 and `l`.`enabled` = 1 and `a`.`enabled` = 1 */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `supla_v_client_location`
--

/*!50001 DROP VIEW IF EXISTS `supla_v_client_location`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_uca1400_ai_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`%` SQL SECURITY DEFINER */
/*!50001 VIEW `supla_v_client_location` AS select `l`.`id` AS `id`,`l`.`caption` AS `caption`,`c`.`id` AS `client_id` from ((`supla_rel_aidloc` `al` join `supla_location` `l` on(`l`.`id` = `al`.`location_id`)) join `supla_client` `c` on(`c`.`access_id` = `al`.`access_id`)) where `l`.`enabled` = 1 */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `supla_v_device_accessid`
--

/*!50001 DROP VIEW IF EXISTS `supla_v_device_accessid`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_uca1400_ai_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`%` SQL SECURITY DEFINER */
/*!50001 VIEW `supla_v_device_accessid` AS select `a`.`id` AS `id`,`a`.`user_id` AS `user_id`,cast(`a`.`enabled` as unsigned) AS `enabled`,`a`.`password` AS `password`,`u`.`limit_client` AS `limit_client` from (`supla_accessid` `a` join `supla_user` `u` on(`u`.`id` = `a`.`user_id`)) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `supla_v_device_location`
--

/*!50001 DROP VIEW IF EXISTS `supla_v_device_location`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_uca1400_ai_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`%` SQL SECURITY DEFINER */
/*!50001 VIEW `supla_v_device_location` AS select `l`.`id` AS `id`,`l`.`user_id` AS `user_id`,cast(`l`.`enabled` as unsigned) AS `enabled`,`u`.`limit_iodev` AS `limit_iodev`,`l`.`password` AS `password` from (`supla_location` `l` join `supla_user` `u` on(`u`.`id` = `l`.`user_id`)) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `supla_v_rel_cg`
--

/*!50001 DROP VIEW IF EXISTS `supla_v_rel_cg`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_uca1400_ai_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`%` SQL SECURITY DEFINER */
/*!50001 VIEW `supla_v_rel_cg` AS select `r`.`group_id` AS `group_id`,`r`.`channel_id` AS `channel_id`,`c`.`iodevice_id` AS `iodevice_id`,`d`.`protocol_version` AS `protocol_version`,`g`.`client_id` AS `client_id`,`c`.`hidden` AS `channel_hidden` from (((`supla_v_client_channel_group` `g` join `supla_rel_cg` `r` on(`r`.`group_id` = `g`.`id`)) join `supla_dev_channel` `c` on(`c`.`id` = `r`.`channel_id`)) join `supla_iodevice` `d` on(`d`.`id` = `c`.`iodevice_id`)) where `d`.`enabled` = 1 */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `supla_v_suplan_valid_acl`
--

/*!50001 DROP VIEW IF EXISTS `supla_v_suplan_valid_acl`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_uca1400_ai_ci */;
/*!50001 CREATE ALGORITHM=MERGE */
/*!50013 DEFINER=`root`@`%` SQL SECURITY DEFINER */
/*!50001 VIEW `supla_v_suplan_valid_acl` AS select `a`.`id` AS `id`,`a`.`user_id` AS `user_id`,`a`.`source_device_id` AS `source_device_id`,`a`.`destination_device_id` AS `destination_device_id`,`a`.`source_channel_id` AS `source_channel_id`,`a`.`permissions` AS `permissions`,`a`.`origin` AS `origin`,`a`.`configuration_channel_id` AS `configuration_channel_id`,`a`.`configuration_key` AS `configuration_key`,`a`.`binding_target_channel_id` AS `binding_target_channel_id` from (((((`supla_suplan_acl` `a` join `supla_dev_channel` `c` on(`c`.`id` = `a`.`source_channel_id` and `c`.`user_id` = `a`.`user_id` and `c`.`iodevice_id` = `a`.`source_device_id` and `c`.`type` = `a`.`source_type` and `c`.`func` = `a`.`source_function` and `c`.`func` <> 0)) join `supla_iodevice` `s` on(`s`.`id` = `a`.`source_device_id` and `s`.`user_id` = `a`.`user_id`)) join `supla_iodevice` `d` on(`d`.`id` = `a`.`destination_device_id` and `d`.`user_id` = `a`.`user_id`)) left join `supla_dev_channel` `b` on(`b`.`id` = `a`.`binding_target_channel_id` and `b`.`user_id` = `a`.`user_id` and `b`.`iodevice_id` = `a`.`destination_device_id`)) left join `supla_dev_channel` `cfg` on(`cfg`.`id` = `a`.`configuration_channel_id` and `cfg`.`user_id` = `a`.`user_id`)) where `a`.`status` = 2 and `a`.`permissions` between 1 and 7 and (`a`.`origin` = 2 and `a`.`configuration_channel_id` is null and `a`.`configuration_key` is null and `a`.`binding_target_channel_id` is null or `a`.`origin` = 1 and `a`.`permissions` = 1 and `a`.`configuration_key` is not null and (`a`.`binding_target_channel_id` is null and `cfg`.`iodevice_id` = `a`.`destination_device_id` or `a`.`binding_target_channel_id` is not null and `cfg`.`id` = `a`.`source_channel_id`)) and (`a`.`binding_target_channel_id` is null or `b`.`type` = 2900 and (`a`.`configuration_key` = 'pumpSwitchChannelId' and `b`.`func` = 960 or `a`.`configuration_key` = 'heatOrColdSourceSwitchChannelId' and `b`.`func` = 970)) and (`a`.`permissions` & 4 = 0 or `c`.`type` = 11000 and `c`.`func` = 700 and coalesce(json_length(json_extract(`c`.`properties`,'$.actionTriggerCapabilities')),0) > 0) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `supla_v_user_channel_group`
--

/*!50001 DROP VIEW IF EXISTS `supla_v_user_channel_group`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_uca1400_ai_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`%` SQL SECURITY DEFINER */
/*!50001 VIEW `supla_v_user_channel_group` AS select `g`.`id` AS `id`,`g`.`func` AS `func`,`g`.`caption` AS `caption`,`g`.`user_id` AS `user_id`,`g`.`location_id` AS `location_id`,ifnull(`g`.`alt_icon`,0) AS `alt_icon`,`rel`.`channel_id` AS `channel_id`,`c`.`iodevice_id` AS `iodevice_id`,ifnull(`g`.`hidden`,0) AS `hidden` from ((((`supla_dev_channel_group` `g` join `supla_location` `l` on(`l`.`id` = `g`.`location_id`)) join `supla_rel_cg` `rel` on(`rel`.`group_id` = `g`.`id`)) join `supla_dev_channel` `c` on(`c`.`id` = `rel`.`channel_id`)) join `supla_iodevice` `d` on(`d`.`id` = `c`.`iodevice_id`)) where `g`.`func` is not null and `g`.`func` <> 0 and `l`.`enabled` = 1 and `d`.`enabled` = 1 */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*M!100616 SET NOTE_VERBOSITY=@OLD_NOTE_VERBOSITY */;

-- Dump completed on 2026-12-30 23:38:12
