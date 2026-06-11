<?php

namespace digitalpulsebe\gtmseomatic\controllers;

use Craft;
use craft\web\Controller;
use digitalpulsebe\gtmseomatic\GtmSeomatic;
use yii\web\Response;

class SettingsController extends Controller
{
    public function actionSave(): Response
    {
        $this->requireAdmin(false);
        $this->requirePostRequest();

        $request = Craft::$app->getRequest();
        $gtmId = trim((string)$request->getBodyParam('googleTagManagerId', ''));
        $enabled = (bool)$request->getBodyParam('gtmEnabled', false);

        if ($gtmId !== '' && !preg_match('/^GTM-[A-Z0-9]+$/', $gtmId)) {
            Craft::$app->getSession()->setError('Please enter a valid GTM ID (e.g. GTM-XXXXXXX).');
            return $this->redirect('utilities/gtm');
        }

        GtmSeomatic::getInstance()->getGtmService()->saveToAllSites($gtmId, $enabled);

        Craft::$app->getSession()->setNotice('GTM settings saved.');

        return $this->redirect('utilities/gtm');
    }

    public function actionSync(): Response
    {
        $this->requireAdmin(false);
        $this->requirePostRequest();

        $sections = Craft::$app->getRequest()->getBodyParam('sections', []);

        if (empty($sections)) {
            Craft::$app->getSession()->setError('Please select at least one section to sync.');
            return $this->redirect('utilities/gtm');
        }

        // Strip any keys not in the known list as a safety guard.
        $validKeys = array_keys(GtmSeomatic::getInstance()->getGtmService()->getSyncableSections());
        $sections = array_values(array_intersect($sections, $validKeys));

        GtmSeomatic::getInstance()->getGtmService()->syncSectionsToAllSites($sections);

        Craft::$app->getSession()->setNotice('SEOmatic settings synced from primary site to all other sites.');

        return $this->redirect('utilities/gtm');
    }
}
