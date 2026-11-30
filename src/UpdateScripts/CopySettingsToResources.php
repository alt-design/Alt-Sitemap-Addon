<?php

namespace AltDesign\AltSitemap\UpdateScripts;

use AltDesign\AltSitemap\Helpers\Data;
use Statamic\Filesystem\Manager;
use Statamic\UpdateScripts\UpdateScript;

/**
 * Class CopySettingsToResources
 *
 * Statamic 6 keeps addon settings in resources/addons (or the database). This copies the
 * settings a site already has in content/alt-sitemap/settings.yaml to resources/addons/alt-sitemap.yaml,
 * where Statamic and its eloquent driver's import command expect them. The old file is left alone.
 *
 * @package  AltDesign\AltSitemap
 * @license  Copyright (C) Alt Design Limited - All Rights Reserved - licensed under the MIT license
 * @link     https://alt-design.net
 */
class CopySettingsToResources extends UpdateScript
{
    public function shouldUpdate($newVersion, $oldVersion)
    {
        return Data::addonSettingsSupported() && $this->isUpdatingTo('1.7.0');
    }

    public function update()
    {
        $disk = (new Manager())->disk();

        if ($disk->exists(Data::LEGACY_PATH)) {
            $legacy = $disk->get(Data::LEGACY_PATH);
            $target = resource_path('addons/alt-sitemap.yaml');

            if ($this->files->exists($target)) {
                if ($this->files->get($target) !== $legacy) {
                    $this->console()->warn('Alt Sitemap: resources/addons/alt-sitemap.yaml already exists and differs from '.Data::LEGACY_PATH.'. It has been left as it is.');
                }
            } else {
                $this->files->ensureDirectoryExists(dirname($target));
                $this->files->put($target, $legacy);

                $this->console()->info('Alt Sitemap: settings copied from '.Data::LEGACY_PATH.' to resources/addons/alt-sitemap.yaml. Commit the new file.');
            }
        }
    }
}
