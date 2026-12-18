<?php

/**
 * OpenEMR SOAP Note Tools module bootstrap.
 *
 * @package OpenEMR
 * @license https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\Soap;

use OpenEMR\Events\Globals\GlobalsInitializedEvent;
use OpenEMR\Modules\Soap\AI\AIGlobalConfig;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

class Bootstrap
{
    private const MENU_UPDATE_EVENT = 'menu.update';

    private const SCRIPT_FILTER_EVENT = 'html.head.script.filter';

    private const SCRIPT_VERSION = '1.0.1';

    public function __construct(private readonly EventDispatcherInterface $eventDispatcher)
    {
    }

    public function subscribeToEvents(): void
    {
        $this->eventDispatcher->addListener(
            GlobalsInitializedEvent::EVENT_HANDLE,
            $this->registerAISettings(...)
        );
        $this->eventDispatcher->addListener(
            self::MENU_UPDATE_EVENT,
            $this->addSettingsMenuItem(...)
        );
        $this->eventDispatcher->addListener(
            self::SCRIPT_FILTER_EVENT,
            $this->addSoapDraftScript(...)
        );
    }

    /** @param object $event OpenEMR\Menu\MenuEvent */
    public function addSettingsMenuItem(object $event): object
    {
        if (!is_callable([$event, 'getMenu']) || !is_callable([$event, 'setMenu'])) {
            return $event;
        }

        $menu = call_user_func([$event, 'getMenu']);
        if (!is_array($menu)) {
            return $event;
        }

        foreach ($menu as $menuItem) {
            if (!$menuItem instanceof \stdClass) {
                continue;
            }
            if (($menuItem->menu_id ?? '') !== 'admimg' && ($menuItem->label ?? '') !== 'Admin') {
                continue;
            }

            $settingsItem = new \stdClass();
            $settingsItem->requirement = 0;
            $settingsItem->target = 'adm0';
            $settingsItem->menu_id = 'soapai0';
            $settingsItem->label = xlt('SOAP AI settings');
            $settingsItem->url = rtrim((string) ($GLOBALS['webroot'] ?? ''), '/')
                . '/interface/modules/custom_modules/oe-mod-soap/public/ai-settings.php';
            $settingsItem->children = [];
            $settingsItem->acl_req = ['admin', 'super'];
            $settingsItem->global_req = [];
            $children = $menuItem->children ?? [];
            $children = is_array($children) ? $children : [];
            $children[] = $settingsItem;
            $menuItem->children = $children;
            break;
        }

        call_user_func([$event, 'setMenu'], $menu);
        return $event;
    }

    /** @param object $event OpenEMR\Events\Core\ScriptFilterEvent */
    public function addSoapDraftScript(object $event): object
    {
        if (!is_callable([$event, 'getPageName']) || !is_callable([$event, 'getScripts']) || !is_callable([$event, 'setScripts'])) {
            return $event;
        }

        $pageName = call_user_func([$event, 'getPageName']);
        if (!is_string($pageName) || !in_array($pageName, ['view_form.php', 'load_form.php'], true)) {
            return $event;
        }

        $webRoot = rtrim((string) ($GLOBALS['webroot'] ?? ''), '/');
        $scripts = call_user_func([$event, 'getScripts']);
        if (!is_array($scripts)) {
            return $event;
        }
        $scriptRoot = $webRoot . '/interface/modules/custom_modules/oe-mod-soap/public/assets/js/';
        foreach (['soap-draft-format.js', 'soap-draft-api.js', 'soap-draft-dom.js', 'soap-draft.js'] as $script) {
            $scripts[] = $scriptRoot . $script . '?v=' . self::SCRIPT_VERSION;
        }
        call_user_func([$event, 'setScripts'], $scripts);
        return $event;
    }

    public function registerAISettings(GlobalsInitializedEvent $event): void
    {
        $section = xlt('SOAP Refinement');
        $service = $event->getGlobalsService();
        if (!isset($service->getGlobalsMetadata()[$section])) {
            $service->createSection($section);
        }

        foreach (AIGlobalConfig::definitions() as $key => $config) {
            $value = \OpenEMR\Core\OEGlobalsBag::getInstance()->get($key) ?? $config['default'];
            $service->appendToSection(
                $section,
                $key,
                new \OpenEMR\Services\Globals\GlobalSetting(
                    xlt($config['title']),
                    $config['type'],
                    $value,
                    xlt($config['description']),
                    false
                )
            );
        }
    }
}
