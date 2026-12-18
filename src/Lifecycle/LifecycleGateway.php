<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Soap\Lifecycle;

interface LifecycleGateway
{
    public function ensureSettings(): void;

    public function ensureAcl(): void;

    public function removeAcl(): void;

    public function removeAISettings(): void;
}
