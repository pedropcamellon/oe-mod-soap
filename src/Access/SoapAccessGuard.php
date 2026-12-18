<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Soap\Access;

use Closure;
use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Common\Forms\EncounterSensitivityGuard;
use OpenEMR\Common\Session\EncounterSessionUtil;
use OpenEMR\Common\Session\PatientSessionUtil;

final class SoapAccessGuard
{
    /**
     * @param Closure(): bool $moduleAcl
     * @param Closure(): bool $formAcl
     * @param Closure(): int $sessionPid
     * @param Closure(): int $sessionEncounter
     * @param Closure(int, int): bool $mayOpen
     */
    public function __construct(
        private readonly Closure $moduleAcl,
        private readonly Closure $formAcl,
        private readonly Closure $sessionPid,
        private readonly Closure $sessionEncounter,
        private readonly Closure $mayOpen,
    ) {
    }

    public static function fromOpenEmr(): self
    {
        $sensitivityGuard = new EncounterSensitivityGuard();

        return new self(
            static fn(): bool => AclMain::aclCheckCore('soap_tools', 'soap_note_refine'),
            static fn(): bool => AclMain::aclCheckForm('soap'),
            static fn(): int => PatientSessionUtil::getPid(),
            static fn(): int => EncounterSessionUtil::getEncounter(),
            static fn(int $pid, int $encounter): bool => $sensitivityGuard->mayOpen($pid, $encounter),
        );
    }

    public function check(): AccessDecision
    {
        if (!$this->allows($this->moduleAcl)) {
            return AccessDecision::deny('module_acl');
        }
        if (!$this->allows($this->formAcl)) {
            return AccessDecision::deny('form_acl');
        }

        try {
            $pid = ($this->sessionPid)();
            $encounter = ($this->sessionEncounter)();
        } catch (\Throwable) {
            return AccessDecision::deny('session_context');
        }
        if ($pid <= 0) {
            return AccessDecision::deny('no_patient');
        }
        if ($encounter <= 0) {
            return AccessDecision::deny('no_encounter');
        }

        try {
            $allowed = ($this->mayOpen)($pid, $encounter);
        } catch (\Throwable) {
            $allowed = false;
        }
        return $allowed
            ? AccessDecision::allow()
            : AccessDecision::deny('sensitivity');
    }

    private function allows(Closure $check): bool
    {
        try {
            return $check() === true;
        } catch (\Throwable) {
            return false;
        }
    }
}
