<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class LifecycleSqlTest extends TestCase
{
    public function testInstallAndUpgradeScriptsOnlyCreateIdempotentModuleOwnedStorage(): void
    {
        $installSql = file_get_contents(dirname(__DIR__) . '/table.sql');
        $upgradeSql = file_get_contents(dirname(__DIR__) . '/sql/1_0_0-to-1_0_1_upgrade.sql');

        self::assertIsString($installSql);
        self::assertIsString($upgradeSql);
        foreach ([$installSql, $upgradeSql] as $sql) {
            self::assertStringContainsString('CREATE TABLE IF NOT EXISTS `mod_soap_settings`', $sql);
            self::assertStringContainsString('ON DUPLICATE KEY UPDATE', $sql);
            self::assertStringNotContainsString('ALTER TABLE `modules`', $sql);
            self::assertStringNotContainsString('DROP TABLE', $sql);
        }
    }
}
