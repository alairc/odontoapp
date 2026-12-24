<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->removePublicDisk();
    }

    /**
     * S-04: Laravel merges its default disks into config/filesystems.php, so the
     * framework's "public" disk comes back even when the file does not declare it.
     * There is no public file area: drop it.
     */
    private function removePublicDisk(): void
    {
        $config = $this->app->make('config');

        /** @var array<string, array<string, mixed>> $disks */
        $disks = $config->get('filesystems.disks', []);
        unset($disks['public']);

        $config->set('filesystems.disks', $disks);
    }
}
