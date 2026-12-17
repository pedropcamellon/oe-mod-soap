<?php

declare(strict_types=1);

use OpenEMR\Modules\Soap\Lifecycle\LifecycleGateway;
use OpenEMR\Modules\Soap\Lifecycle\ModuleLifecycle;
use PHPUnit\Framework\TestCase;

final class LifecycleTest extends TestCase
{
    public function testFreshInstallCreatesOneSettingsRowAndAclObject(): void
    {
        $gateway = new InMemoryLifecycleGateway();

        (new ModuleLifecycle($gateway))->install();

        self::assertSame(['lifecycle_initialized' => '1'], $gateway->settings);
        self::assertSame(['soap_note_refine'], $gateway->aclObjects);
    }

    public function testRepeatedInstallAndUpgradeDoNotDuplicateOwnedState(): void
    {
        $gateway = new InMemoryLifecycleGateway();
        $lifecycle = new ModuleLifecycle($gateway);

        $lifecycle->install();
        $lifecycle->install();
        $lifecycle->upgrade();
        $lifecycle->upgrade();

        self::assertSame(1, $gateway->settingsTableCount);
        self::assertSame(['lifecycle_initialized' => '1'], $gateway->settings);
        self::assertSame(['soap_note_refine'], $gateway->aclObjects);
    }

    public function testEnableAndDisableLeaveModuleDataUntouched(): void
    {
        $gateway = new InMemoryLifecycleGateway();
        $lifecycle = new ModuleLifecycle($gateway);
        $lifecycle->install();
        $gateway->settings['contributor_setting'] = 'kept';

        $lifecycle->enable();
        $lifecycle->disable();

        self::assertSame(
            ['lifecycle_initialized' => '1', 'contributor_setting' => 'kept'],
            $gateway->settings
        );
        self::assertSame(['soap_note_refine'], $gateway->aclObjects);
    }

    public function testUnregisterRemovesAclAndRetainsModuleSettings(): void
    {
        $gateway = new InMemoryLifecycleGateway();
        $lifecycle = new ModuleLifecycle($gateway);
        $lifecycle->install();
        $gateway->settings['contributor_setting'] = 'kept';

        $lifecycle->unregister();

        self::assertSame(
            ['lifecycle_initialized' => '1', 'contributor_setting' => 'kept'],
            $gateway->settings
        );
        self::assertSame([], $gateway->aclObjects);
    }
}

final class InMemoryLifecycleGateway implements LifecycleGateway
{
    /** @var array<string, string> */
    public array $settings = [];

    /** @var list<string> */
    public array $aclObjects = [];

    public int $settingsTableCount = 0;

    public function ensureSettings(): void
    {
        if ($this->settingsTableCount === 0) {
            $this->settingsTableCount = 1;
        }
        $this->settings['lifecycle_initialized'] ??= '1';
    }

    public function ensureAcl(): void
    {
        $this->aclObjects = ['soap_note_refine'];
    }

    public function removeAcl(): void
    {
        $this->aclObjects = [];
    }
}
