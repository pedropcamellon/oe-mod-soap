<?php

use OpenEMR\Core\AbstractModuleActionListener;
use OpenEMR\Modules\Soap\Lifecycle\ModuleLifecycle;
use OpenEMR\Modules\Soap\Lifecycle\OpenEmrLifecycleGateway;

class ModuleManagerListener extends AbstractModuleActionListener
{
    public static function getModuleNamespace(): string
    {
        return 'OpenEMR\\Modules\\Soap\\';
    }

    public static function initListenerSelf(): ModuleManagerListener
    {
        return new self();
    }

    public function moduleManagerAction($methodName, $modId, string $currentActionStatus = 'Success'): string
    {
        $lifecycle = new ModuleLifecycle(new OpenEmrLifecycleGateway());

        try {
            switch ($methodName) {
                case 'install':
                    $lifecycle->install();
                    break;
                case 'upgrade_sql':
                    $lifecycle->upgrade();
                    break;
                case 'enable':
                    $lifecycle->enable();
                    break;
                case 'disable':
                    $lifecycle->disable();
                    break;
                case 'unregister':
                    $lifecycle->unregister();
                    break;
            }
        } catch (Throwable $exception) {
            error_log('[SOAP Note Tools] Lifecycle action failed: ' . $exception::class);
            return 'SOAP Note Tools lifecycle action failed. Check the server log.';
        }

        return $currentActionStatus;
    }
}
