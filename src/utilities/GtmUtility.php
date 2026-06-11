<?php

namespace digitalpulsebe\gtmseomatic\utilities;

use Craft;
use craft\base\Utility;
use digitalpulsebe\gtmseomatic\GtmSeomatic;

class GtmUtility extends Utility
{
    public static function displayName(): string
    {
        return 'GTM for SEOmatic';
    }

    public static function id(): string
    {
        return 'gtm';
    }

    public static function icon(): ?string
    {
        return 'settings';
    }

    /**
     * Show a badge of 1 when no GTM ID has been configured yet, drawing
     * attention to the unconfigured state.
     */
    public static function badgeCount(): int
    {
        $service = GtmSeomatic::getInstance()->getGtmService();

        return empty($service->getGtmId()) ? 1 : 0;
    }

    public static function contentHtml(): string
    {
        $service = GtmSeomatic::getInstance()->getGtmService();
        $primarySite = Craft::$app->getSites()->getPrimarySite();

        return Craft::$app->getView()->renderTemplate('gtm-seomatic/utility', [
            'googleTagManagerId' => $service->getGtmId(),
            'gtmEnabled' => $service->getGtmEnabled(),
            'syncableSections' => $service->getSyncableSections(),
            'primarySiteName' => $primarySite->getName(),
        ], \craft\web\View::TEMPLATE_MODE_CP);
    }
}
