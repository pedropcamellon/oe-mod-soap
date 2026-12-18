<?php

declare(strict_types=1);

use OpenEMR\Modules\Soap\Bootstrap;
use PHPUnit\Framework\TestCase;

final class BootstrapTest extends TestCase
{
    public function testAddsDraftScriptsInDependencyOrderWithSharedVersion(): void
    {
        $hadWebRoot = array_key_exists('webroot', $GLOBALS);
        $previousWebRoot = $GLOBALS['webroot'] ?? null;
        $GLOBALS['webroot'] = '/openemr';

        try {
            $event = new class {
                public array $scripts = ['/existing.js'];

                public function getPageName(): string
                {
                    return 'view_form.php';
                }

                public function getScripts(): array
                {
                    return $this->scripts;
                }

                public function setScripts(array $scripts): void
                {
                    $this->scripts = $scripts;
                }
            };

            $bootstrap = (new ReflectionClass(Bootstrap::class))->newInstanceWithoutConstructor();
            $bootstrap->addSoapDraftScript($event);

            self::assertSame([
                '/existing.js',
                '/openemr/interface/modules/custom_modules/oe-mod-soap/public/assets/js/soap-draft-format.js?v=1.0.1',
                '/openemr/interface/modules/custom_modules/oe-mod-soap/public/assets/js/soap-draft-api.js?v=1.0.1',
                '/openemr/interface/modules/custom_modules/oe-mod-soap/public/assets/js/soap-draft-dom.js?v=1.0.1',
                '/openemr/interface/modules/custom_modules/oe-mod-soap/public/assets/js/soap-draft.js?v=1.0.1',
            ], $event->scripts);
        } finally {
            if ($hadWebRoot) {
                $GLOBALS['webroot'] = $previousWebRoot;
            } else {
                unset($GLOBALS['webroot']);
            }
        }
    }
}
