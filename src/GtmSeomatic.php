<?php

namespace digitalpulsebe\gtmseomatic;

use Craft;
use craft\base\Plugin;
use craft\events\RegisterComponentTypesEvent;
use craft\events\RegisterTemplateRootsEvent;
use craft\services\Utilities;
use craft\web\View;
use digitalpulsebe\gtmseomatic\services\GtmService;
use digitalpulsebe\gtmseomatic\utilities\GtmUtility;
use yii\base\Event;

/**
 * SEOmatic GTM Sync plugin
 *
 * Provides a CP Utility that lets admins configure a Google Tag Manager
 * container ID across all sites in a multi-site Craft install at once, and
 * sync any SEOmatic global settings from the primary site to all other sites.
 *
 * @method static GtmSeomatic getInstance()
 * @property GtmService $gtm
 * @author Digital Pulse <support@digitalpulse.be>
 * @copyright Digital Pulse nv
 * @license MIT
 */
class GtmSeomatic extends Plugin
{
    public string $schemaVersion = '1.0.0';

    public static function config(): array
    {
        return [
            'components' => [
                'gtm' => GtmService::class,
            ],
        ];
    }

    public function init(): void
    {
        parent::init();

        Craft::$app->onInit(function() {
            $this->registerTemplateRoot();
            $this->registerUtility();
        });
    }

    public function getGtmService(): GtmService
    {
        /** @var GtmService $service */
        $service = $this->get('gtm');
        return $service;
    }

    // =========================================================================
    // Private
    // =========================================================================

    private function registerTemplateRoot(): void
    {
        Event::on(
            View::class,
            View::EVENT_REGISTER_CP_TEMPLATE_ROOTS,
            function(RegisterTemplateRootsEvent $e) {
                $e->roots['gtm-seomatic'] = __DIR__ . '/templates';
            }
        );
    }

    private function registerUtility(): void
    {
        Event::on(
            Utilities::class,
            Utilities::EVENT_REGISTER_UTILITIES,
            function(RegisterComponentTypesEvent $event): void {
                $event->types[] = GtmUtility::class;
            }
        );
    }
}
