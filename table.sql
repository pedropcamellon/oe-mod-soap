#IfNotTable mod_soap_settings
CREATE TABLE IF NOT EXISTS `mod_soap_settings` (
  `setting_key` varchar(64) NOT NULL,
  `setting_value` text NOT NULL,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
#EndIf

INSERT INTO `mod_soap_settings` (`setting_key`, `setting_value`)
VALUES ('lifecycle_initialized', '1')
ON DUPLICATE KEY UPDATE `setting_key` = 'lifecycle_initialized';
