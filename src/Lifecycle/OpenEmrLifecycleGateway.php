<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Soap\Lifecycle;

use RuntimeException;

final class OpenEmrLifecycleGateway implements LifecycleGateway
{
    public function ensureSettings(): void
    {
        \sqlStatementThrowException(
            "CREATE TABLE IF NOT EXISTS `mod_soap_settings` (
                `setting_key` varchar(64) NOT NULL,
                `setting_value` text NOT NULL,
                PRIMARY KEY (`setting_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            []
        );
        \sqlStatementThrowException(
            "INSERT INTO `mod_soap_settings` (`setting_key`, `setting_value`)
             VALUES ('lifecycle_initialized', '1')
             ON DUPLICATE KEY UPDATE `setting_key` = 'lifecycle_initialized'",
            []
        );
    }

    public function ensureAcl(): void
    {
        $outputBufferLevel = ob_get_level();
        ob_start();
        try {
            require_once dirname(__DIR__, 2) . '/acl/acl_setup.php';
        } finally {
            while (ob_get_level() > $outputBufferLevel) {
                ob_end_clean();
            }
        }

        $acl = new \OpenEMR\Gacl\GaclApi();
        if (
            !$acl->get_object_section_section_id('SOAP Note Tools', 'soap_tools', 'ACO')
            || !$acl->get_object_id('soap_tools', 'soap_note_refine', 'ACO')
        ) {
            throw new RuntimeException('SOAP Note Tools ACL registration did not complete.');
        }
    }

    public function removeAcl(): void
    {
        require_once dirname(__DIR__, 2) . '/acl/acl_remove.php';
    }

    public function removeAISettings(): void
    {
        \sqlStatementThrowException(
            "DELETE FROM `globals`
             WHERE LEFT(`gl_name`, CHAR_LENGTH('oe_mod_soap_ai_')) = 'oe_mod_soap_ai_'",
            []
        );
    }
}
