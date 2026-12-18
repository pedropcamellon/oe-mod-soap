<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Soap\Lifecycle;

final class ModuleLifecycle
{
    public function __construct(private LifecycleGateway $gateway)
    {
    }

    public function install(): void
    {
        $this->initializeOwnedState();
    }

    public function upgrade(): void
    {
        $this->initializeOwnedState();
    }

    public function enable(): void
    {
    }

    public function disable(): void
    {
    }

    public function unregister(): void
    {
        $this->gateway->removeAISettings();
        $this->gateway->removeAcl();
    }

    private function initializeOwnedState(): void
    {
        $this->gateway->ensureSettings();
        $this->gateway->ensureAcl();
    }
}
