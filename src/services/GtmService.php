<?php

namespace digitalpulsebe\gtmseomatic\services;

use Craft;
use nystudio107\seomatic\models\MetaBundle;
use nystudio107\seomatic\models\MetaJsonLdContainer;
use nystudio107\seomatic\models\MetaLinkContainer;
use nystudio107\seomatic\models\MetaScriptContainer;
use nystudio107\seomatic\models\MetaTagContainer;
use nystudio107\seomatic\models\MetaTitleContainer;
use nystudio107\seomatic\Seomatic;
use yii\base\Component;

class GtmService extends Component
{
    /**
     * Sections that can be synced from the primary site to all other sites.
     * Keys are used as form values; values are human-readable labels.
     *
     * Each key maps to either a top-level MetaBundle property (for property-
     * based sections) or a MetaContainer CONTAINER_TYPE (for container-based
     * sections).
     */
    public const SYNCABLE_SECTIONS = [
        'metaGlobalVars'             => 'General (meta global vars)',
        'metaSiteVars'               => 'Site identity (meta site vars)',
        'metaSitemapVars'            => 'Sitemap',
        'metaBundleSettings'         => 'Bundle settings',
        'frontendTemplatesContainer' => 'Frontend templates',
        MetaTagContainer::CONTAINER_TYPE    => 'Meta tags',
        MetaLinkContainer::CONTAINER_TYPE   => 'Meta links',
        MetaTitleContainer::CONTAINER_TYPE  => 'Title',
        MetaScriptContainer::CONTAINER_TYPE => 'Scripts (incl. tracking)',
        MetaJsonLdContainer::CONTAINER_TYPE => 'JSON-LD',
    ];

    // =========================================================================
    // GTM ID + enabled
    // =========================================================================

    /**
     * Returns the GTM container ID from the primary site's SEOmatic global
     * meta bundle. Returns an empty string when no ID has been set yet.
     */
    public function getGtmId(): string
    {
        $metaBundle = $this->getPrimaryGlobalBundle();

        if ($metaBundle === null) {
            return '';
        }

        return $this->extractGtmId($metaBundle);
    }

    /**
     * Returns whether the GTM script is enabled on the primary site.
     */
    public function getGtmEnabled(): bool
    {
        $metaBundle = $this->getPrimaryGlobalBundle();

        if ($metaBundle === null) {
            return false;
        }

        return $this->extractGtmEnabled($metaBundle);
    }

    /**
     * Writes the GTM ID and enabled state into every site's SEOmatic global
     * meta bundle and clears SEOmatic caches.
     */
    public function saveToAllSites(string $gtmId, bool $enabled): void
    {
        $sites = Craft::$app->getSites()->getAllSites();

        foreach ($sites as $site) {
            Seomatic::$previewingMetaContainers = true;
            $metaBundle = Seomatic::$plugin->metaBundles->getGlobalMetaBundle($site->id);
            Seomatic::$previewingMetaContainers = false;

            if ($metaBundle === null) {
                continue;
            }

            $this->applyToBundle($metaBundle, $gtmId, $enabled);

            Seomatic::$plugin->metaBundles->updateMetaBundle($metaBundle, $site->id);
        }

        Seomatic::$plugin->clearAllCaches();
    }

    // =========================================================================
    // Section sync
    // =========================================================================

    /**
     * Returns the list of syncable sections as [key => label] for use in the
     * utility UI.
     *
     * @return array<string, string>
     */
    public function getSyncableSections(): array
    {
        return self::SYNCABLE_SECTIONS;
    }

    /**
     * Copies the selected sections from the primary site's global meta bundle
     * to every other site's global meta bundle.
     *
     * @param string[] $sections Keys from SYNCABLE_SECTIONS to sync.
     */
    public function syncSectionsToAllSites(array $sections): void
    {
        if (empty($sections)) {
            return;
        }

        $primarySite = Craft::$app->getSites()->getPrimarySite();

        Seomatic::$previewingMetaContainers = true;
        $sourceBundle = Seomatic::$plugin->metaBundles->getGlobalMetaBundle($primarySite->id);
        Seomatic::$previewingMetaContainers = false;

        if ($sourceBundle === null) {
            return;
        }

        $otherSites = array_filter(
            Craft::$app->getSites()->getAllSites(),
            fn($site) => $site->id !== $primarySite->id,
        );

        foreach ($otherSites as $site) {
            Seomatic::$previewingMetaContainers = true;
            $targetBundle = Seomatic::$plugin->metaBundles->getGlobalMetaBundle($site->id);
            Seomatic::$previewingMetaContainers = false;

            if ($targetBundle === null) {
                continue;
            }

            $this->applySections($sourceBundle, $targetBundle, $sections);

            Seomatic::$plugin->metaBundles->updateMetaBundle($targetBundle, $site->id);
        }

        Seomatic::$plugin->clearAllCaches();
    }

    // =========================================================================
    // Private
    // =========================================================================

    private function getPrimaryGlobalBundle(): ?MetaBundle
    {
        $primarySite = Craft::$app->getSites()->getPrimarySite();

        Seomatic::$previewingMetaContainers = true;
        $metaBundle = Seomatic::$plugin->metaBundles->getGlobalMetaBundle($primarySite->id);
        Seomatic::$previewingMetaContainers = false;

        return $metaBundle;
    }

    private function getGtmScript(MetaBundle $metaBundle): mixed
    {
        foreach ($metaBundle->metaContainers as $metaContainer) {
            if ($metaContainer::CONTAINER_TYPE === MetaScriptContainer::CONTAINER_TYPE) {
                return $metaContainer->getData('googleTagManager');
            }
        }

        return null;
    }

    private function extractGtmId(MetaBundle $metaBundle): string
    {
        $script = $this->getGtmScript($metaBundle);

        if ($script === null) {
            return '';
        }

        return (string)($script->vars['googleTagManagerId']['value'] ?? '');
    }

    private function extractGtmEnabled(MetaBundle $metaBundle): bool
    {
        $script = $this->getGtmScript($metaBundle);

        if ($script === null) {
            return false;
        }

        return (bool)$script->include;
    }

    private function applyToBundle(MetaBundle $metaBundle, string $gtmId, bool $enabled): void
    {
        $script = $this->getGtmScript($metaBundle);

        if ($script === null) {
            return;
        }

        $script->vars['googleTagManagerId']['value'] = $gtmId;
        $script->include = $enabled;
    }

    /**
     * Copies the requested sections from $source onto $target.
     *
     * Property-based sections (e.g. metaGlobalVars) are overwritten wholesale.
     * Container-based sections are matched by CONTAINER_TYPE and overwritten
     * container-by-container so unrelated containers in the target are
     * preserved.
     *
     * @param string[] $sections
     */
    private function applySections(MetaBundle $source, MetaBundle $target, array $sections): void
    {
        // Property-based sections: top-level MetaBundle properties.
        $propertyKeys = [
            'metaGlobalVars',
            'metaSiteVars',
            'metaSitemapVars',
            'metaBundleSettings',
            'frontendTemplatesContainer',
        ];

        // Container-based sections: entries inside metaContainers keyed by
        // CONTAINER_TYPE.
        $containerTypes = [
            MetaTagContainer::CONTAINER_TYPE,
            MetaLinkContainer::CONTAINER_TYPE,
            MetaTitleContainer::CONTAINER_TYPE,
            MetaScriptContainer::CONTAINER_TYPE,
            MetaJsonLdContainer::CONTAINER_TYPE,
        ];

        foreach ($sections as $section) {
            if (in_array($section, $propertyKeys, true)) {
                $target->$section = $source->$section;
                continue;
            }

            if (in_array($section, $containerTypes, true)) {
                foreach ($source->metaContainers as $key => $sourceContainer) {
                    if ($sourceContainer::CONTAINER_TYPE === $section) {
                        $target->metaContainers[$key] = $sourceContainer;
                    }
                }
            }
        }
    }
}
