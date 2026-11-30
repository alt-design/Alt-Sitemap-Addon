<?php namespace AltDesign\AltSitemap\Helpers;

use Statamic\Fields\BlueprintRepository;

use Illuminate\Validation\ValidationException;
use Statamic\Facades\Addon;
use Statamic\Facades\YAML;
use Statamic\Filesystem\Manager;

/**
 * Class Data
 *
 * @package  AltDesign\AltSitemap
 * @author   Ben Harvey <ben@alt-design.net>, Natalie Higgins <natalie@alt-design.net>
 * @license  Copyright (C) Alt Design Limited - All Rights Reserved - licensed under the MIT license
 * @link     https://alt-design.net
 */
class Data
{
    /**
     * The addon's package name, which is how Statamic identifies it.
     */
    const ADDON = 'alt-design/alt-sitemap';

    /**
     * Container key holding the settings for the current request, so they are read once.
     */
    const BINDING = 'alt-sitemap.settings';

    /**
     * Where the settings lived before Statamic had addon settings, relative to the site root.
     */
    const LEGACY_PATH = 'content/alt-sitemap/settings.yaml';

    /**
     * @var
     */
    public $type;

    /**
     * @var Manager - The manager class for Statamic
     */
    public $manager;

    /**
     * @var mixed|null
     */
    public $currentFile;

    /**
     * @var array
     */
    public $data;

    /**
     * Data constructor.
     *
     * @param $type
     */
    public function __construct($type)
    {
        $this->type = $type;

        // New up Statamic File Manager
        $this->manager = new Manager();

        // Statamic 6 keeps addon settings itself, in resources/addons or in the database,
        // whichever the site is set up for. Older versions only have our own file.
        if ($this->usesAddonSettings()) {
            $this->data = app()->bound(self::BINDING) ? app(self::BINDING) : self::readAddonSettings();
        } else {
            // Grab the current file we're working with
            $this->currentFile = $this->manager->disk()->get('content/alt-sitemap/' . $this->type . '.yaml');

            $this->data = Yaml::parse($this->currentFile) ?? [];
        }
    }

    /**
     * Whether this version of Statamic stores addon settings for us (6 and up).
     *
     * @return bool
     */
    public function usesAddonSettings()
    {
        return $this->type === 'settings' && self::addonSettingsSupported();
    }

    /**
     * Whether Statamic has addon settings at all.
     *
     * @return bool
     */
    public static function addonSettingsSupported()
    {
        $addon = Addon::get(self::ADDON);

        return $addon !== null && method_exists($addon, 'settings');
    }

    /**
     * The saved settings, exactly as stored. A site that has not saved since updating has no
     * record yet, so it is given the old content/alt-sitemap/settings.yaml. Once a record exists
     * it wins, even when empty, so clearing every field does not bring the old values back.
     *
     * @return array
     */
    public static function readAddonSettings()
    {
        $stored = self::storedAddonSettings();

        if ($stored === null) {
            $stored = Yaml::parse((new Manager())->disk()->get(self::LEGACY_PATH));
        }

        return $stored ?? [];
    }

    /**
     * What Statamic has stored for this addon, or null when it has nothing.
     *
     * Read from where Statamic keeps it rather than through $addon->settings(): that object
     * runs every value through Antlers as it is built, on every page, and one value with a
     * stray "{{" in it would then take the whole site down, this settings page included.
     * Nothing here is a template.
     *
     * @return array|null
     */
    protected static function storedAddonSettings()
    {
        $repository = app(\Statamic\Contracts\Addons\SettingsRepository::class);

        // statamic/eloquent-driver with addon settings in the database
        if ($repository instanceof \Statamic\Eloquent\AddonSettings\AddonSettingsRepository) {
            $model = app('statamic.eloquent.addon_settings.model')::find(self::ADDON);

            return $model ? ($model->settings ?? []) : null;
        }

        // Statamic's default: resources/addons/alt-sitemap.yaml
        if ($repository instanceof \Statamic\Addons\FileSettingsRepository) {
            $path = resource_path('addons/' . Addon::get(self::ADDON)->slug() . '.yaml');

            return file_exists($path) ? (Yaml::parse(file_get_contents($path)) ?? []) : null;
        }

        // Anything else a site has bound: ask it.
        $record = $repository->find(self::ADDON);

        return $record ? $record->raw() : null;
    }

    /**
     * Gets data from the Yaml file by key.
     *
     * @param $key
     * @return mixed|null
     */
    public function get($key)
    {
        return $this->data[$key] ?? null;
    }

    public function getBlueprint($default = false)
    {
        if($default) {
            return with(new BlueprintRepository)->setDirectory(__DIR__ . '/../../resources/blueprints')->find($this->type);
        }

        return false;
    }

    /**
     * Sets data in the Yaml file by key.
     *
     * @param $key
     * @param $value
     * @return void
     */
    public function set($key, $value)
    {
        $this->data[$key] = $value;

        $this->setAll($this->data);
    }

    /**
     * Statamic's settings object holding these values, ready to save. Statamic reads every
     * value as Antlers when it is given them, so text it cannot read ("{{" with no "}}") is
     * turned away here, against the field it is in, rather than failing the whole save.
     *
     * @param array $values
     * @return \Statamic\Contracts\Addons\Settings
     */
    protected function addonSettings($values)
    {
        $repository = app(\Statamic\Contracts\Addons\SettingsRepository::class);
        $addon = Addon::get(self::ADDON);

        try {
            return $repository->make($addon, $values);
        } catch (\Throwable $e) {
            $errors = [];

            foreach ($values as $key => $value) {
                try {
                    $repository->make($addon, [$key => $value]);
                } catch (\Throwable $unreadable) {
                    $errors[$key] = 'Statamic cannot read the {{ }} in this text. Remove the braces or complete the tag.';
                }
            }

            throw $errors ? ValidationException::withMessages($errors) : $e;
        }
    }

    /**
     * Returns all data from the Yaml file.
     *
     * @return array
     */
    public function all()
    {
        return $this->data;
    }

    /**
     * Sets all data in the Yaml file.
     *
     * @param $data
     * @return void
     */
    public function setAll($data)
    {
        $this->data = $data;

        if ($this->usesAddonSettings()) {
            $this->addonSettings($this->data)->save();

            // The next read in this request must see what was just saved.
            app()->forgetInstance(self::BINDING);
        } else {
            $this->manager->disk()->put('content/alt-sitemap/' . $this->type . '.yaml', Yaml::dump($this->data));
        }
    }

}
