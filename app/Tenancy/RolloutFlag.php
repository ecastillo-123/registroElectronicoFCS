<?php

namespace App\Tenancy;

class RolloutFlag
{
    public static function enable(): void
    {
        self::set(true);
    }

    public static function disable(): void
    {
        self::set(false);
    }

    private static function set(bool $enabled): void
    {
        config(['tenancy.enabled' => $enabled]);

        if (app()->environment('testing')) {
            return;
        }

        $path = base_path('.env');

        if (! is_file($path)) {
            return;
        }

        $contents = (string) file_get_contents($path);
        $line = 'TENANCY_ENABLED='.($enabled ? 'true' : 'false');

        if (preg_match('/^TENANCY_ENABLED=.*$/m', $contents) === 1) {
            $contents = (string) preg_replace('/^TENANCY_ENABLED=.*$/m', $line, $contents);
        } else {
            $contents = rtrim($contents)."\n".$line."\n";
        }

        file_put_contents($path, $contents);
    }
}
