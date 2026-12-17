<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Mist\Site;
use App\Models\Netbox\DCIM\DeviceTypes;
use Illuminate\Support\Facades\Log;

class syncMist extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'netman:syncMist
        {--site= : Only sync the Mist site with this name}
        {--allow-empty : Allow an empty custom version list from Netbox (would clear custom versions on every site)}
        {--dry-run : Show what would be updated without changing Mist}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sync Mist site auto update custom versions from Netbox device types';

    public $sites;
    public $customVersions;
    public $needsUpdate;

    public $updateCount = 0;
    /** Number of errors during the run; non-zero makes handle() return 1. */
    public $failures = 0;

    /** Settings keys that Mist maintains itself and may change on any write. */
    const IGNORED_SETTING_KEYS = ['modified_time', 'created_time', 'whitelist_url'];

    /** Fixed auto_upgrade values enforced on every site (custom_versions comes from Netbox). */
    const AUTO_UPGRADE_SETTINGS = [
        'enabled'     => true,
        'version'     => 'custom',
        'time_of_day' => '02:00',
        'day_of_week' => 'thu',
    ];

    public function handle()
    {
        if($this->isDryRun())
        {
            print "DRY RUN: no changes will be made to Mist." . PHP_EOL;
        }
        $start = microtime(true);

        try {
            $this->getCustomVersions();
            $this->getMistSites();
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
            return 1;
        }

        $this->getSitesNeedingUpdate();
        $this->updateSites();

        $duration = microtime(true) - $start;
        $verb = $this->isDryRun() ? "Would update" : "Updated";
        print "{$verb} {$this->updateCount} site(s), failures {$this->failures}." . PHP_EOL;
        print "Completed in {$duration} seconds." . PHP_EOL;
        if($this->failures)
        {
            $this->error("Completed with {$this->failures} failure(s).");
            return 1;
        }
        return 0;
    }

    public function isDryRun()
    {
        return (bool) $this->option('dry-run');
    }

    /**
     * All Mist sites, or in single site mode just the one named by --site.
     */
    public function getMistSites()
    {
        if(!$this->sites)
        {
            print "Fetching Mist Sites..." . PHP_EOL;
            $sites = Site::all();
            if($this->option('site'))
            {
                $sites = $sites->where('name', $this->option('site'))->values();
                if($sites->isEmpty())
                {
                    throw new \RuntimeException("Mist site '{$this->option('site')}' not found.");
                }
            }
            print "Mist Sites: " . count($sites) . PHP_EOL;
            $this->sites = $sites;
        }
        return $this->sites;
    }

    /**
     * Desired custom versions (device model => version) from Netbox device types.
     */
    public function getCustomVersions()
    {
        if($this->customVersions === null)
        {
            print "Generating Mist custom versions from Netbox Device Types..." . PHP_EOL;
            $versions = DeviceTypes::generateMistCustomVersions();
            if(!is_array($versions))
            {
                throw new \RuntimeException("Unable to generate Mist custom versions from Netbox.");
            }
            if(!$versions && !$this->option('allow-empty'))
            {
                // Guard against a Netbox problem silently wiping custom versions from every site.
                throw new \RuntimeException("Netbox returned no custom versions; refusing to continue. Use --allow-empty to override.");
            }
            ksort($versions);
            print "Custom versions: " . count($versions) . PHP_EOL;
            $this->customVersions = $versions;
        }
        return $this->customVersions;
    }

    /** Decode a settings value (stdClass/array/null) into a plain array. */
    public function toArray($value)
    {
        if($value === null)
        {
            return [];
        }
        return json_decode(json_encode($value), true) ?: [];
    }

    /**
     * Sites whose auto_upgrade doesn't match AUTO_UPGRADE_SETTINGS (enabled, version,
     * time_of_day, day_of_week) or whose auto_upgrade.custom_versions differ from the
     * generated versions.
     * Returns a list of [site, settings (stdClass), current (array)].
     */
    public function getSitesNeedingUpdate()
    {
        if($this->needsUpdate === null)
        {
            print "Comparing auto update versions for each Mist site..." . PHP_EOL;
            $this->needsUpdate = [];
            $desired = $this->getCustomVersions();
            foreach($this->getMistSites() as $site)
            {
                try {
                    $settings = $site->getSettings();
                } catch (\Throwable $e) {
                    print "FAILED to get settings for site {$site->name}: {$e->getMessage()}" . PHP_EOL;
                    $this->failures++;
                    continue;
                }
                $auto = $this->toArray($settings->auto_upgrade ?? null);
                $current = $this->toArray($auto['custom_versions'] ?? null);
                ksort($current);
                $changes = [];
                foreach(self::AUTO_UPGRADE_SETTINGS as $key => $value)
                {
                    if(!array_key_exists($key, $auto) || $auto[$key] !== $value)
                    {
                        $changes[] = "{$key}: " . (array_key_exists($key, $auto) ? json_encode($auto[$key]) : 'unset') . " -> " . json_encode($value);
                    }
                }
                if($current !== $desired)
                {
                    $changes[] = $this->describeDiff($current, $desired);
                }
                if($changes)
                {
                    print "{$site->name} needs update: " . implode('; ', $changes) . PHP_EOL;
                    $this->needsUpdate[] = ['site' => $site, 'settings' => $settings, 'current' => $current];
                }
            }
            print "Sites needing update: " . count($this->needsUpdate) . PHP_EOL;
        }
        return $this->needsUpdate;
    }

    /** Short summary of what differs between current and desired custom versions. */
    public function describeDiff(array $current, array $desired)
    {
        $parts = [];
        foreach($desired as $model => $version)
        {
            if(!array_key_exists($model, $current))
            {
                $parts[] = "+{$model}={$version}";
            } elseif($current[$model] !== $version) {
                $parts[] = "~{$model}: {$current[$model]} -> {$version}";
            }
        }
        foreach($current as $model => $version)
        {
            if(!array_key_exists($model, $desired))
            {
                $parts[] = "-{$model}={$version}";
            }
        }
        return implode(', ', $parts);
    }

    /**
     * Update each site. Only auto_upgrade is sent (Mist merges top level setting keys),
     * and it is the site's existing auto_upgrade with only the
     * AUTO_UPGRADE_SETTINGS keys and custom_versions replaced, so any other auto_upgrade keys are preserved. After the write, the rest of
     * the site's settings are re-read and compared to the pre-update copy.
     */
    public function updateSites()
    {
        print "UPDATING sites..." . PHP_EOL;
        $desired = $this->getCustomVersions();
        foreach($this->getSitesNeedingUpdate() as $item)
        {
            $site = $item['site'];
            print "Processing UPDATE for site {$site->name}" . PHP_EOL;
            if($this->isDryRun())
            {
                print "DRY RUN: would set auto_upgrade (enabled, version, time_of_day, day_of_week, custom_versions) on {$site->name}." . PHP_EOL;
                $this->updateCount++;
                continue;
            }

            $auto = $this->toArray($item['settings']->auto_upgrade ?? null);
            $auto = self::AUTO_UPGRADE_SETTINGS + $auto; // fixed values win; other keys kept
            $auto['custom_versions'] = $desired ?: new \stdClass(); // empty must encode as {}
            $before = $this->settingsWithout($item['settings'], 'auto_upgrade');

            try {
                $site->updateSettings(['auto_upgrade' => $auto]);
                $after = $this->settingsWithout($site->getSettings(), 'auto_upgrade');
            } catch (\Throwable $e) {
                print "FAILED to update site {$site->name}: {$e->getMessage()}" . PHP_EOL;
                Log::error("syncMist failed to update site {$site->name}: {$e->getMessage()}");
                $this->failures++;
                continue;
            }

            if($before !== $after)
            {
                // Key names only; settings contain secrets and must not be printed.
                $changed = array_keys(array_diff_key($before, $after) + array_diff_key($after, $before) + array_filter($before, function ($v, $k) use ($after) {
                    return array_key_exists($k, $after) && $after[$k] !== $v;
                }, ARRAY_FILTER_USE_BOTH));
                $msg = "site {$site->name}: other settings changed after update: " . implode(', ', $changed);
                print "WARNING: {$msg}" . PHP_EOL;
                Log::warning("syncMist {$msg}");
                $this->failures++;
            }
            $this->updateCount++;
        }
    }

    /** Settings as an array minus one key and Mist-maintained timestamps, for before/after comparison. */
    public function settingsWithout($settings, $key)
    {
        $array = $this->toArray($settings);
        foreach(array_merge([$key], self::IGNORED_SETTING_KEYS) as $ignored)
        {
            unset($array[$ignored]);
        }
        ksort($array);
        return $array;
    }
}
