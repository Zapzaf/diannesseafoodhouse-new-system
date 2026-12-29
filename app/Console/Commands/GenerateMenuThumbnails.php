<?php

namespace App\Console\Commands;

use App\Models\Menu;
use App\Services\MenuPhotoService;
use Illuminate\Console\Command;

class GenerateMenuThumbnails extends Command
{
    protected $signature = 'menu:thumbnails {--force : Recreate small photos that already exist}';

    protected $description = 'Create the small dish photos used by the order screens';

    public function handle(MenuPhotoService $photos): int
    {
        $created = 0;
        $skipped = 0;
        $failed = 0;

        foreach (Menu::whereNotNull('image')->where('image', '!=', '')->distinct()->pluck('image') as $image) {
            try {
                if (! $this->option('force') && $photos->hasThumbnail($image)) {
                    $skipped++;

                    continue;
                }

                $photos->createThumbnail($image);
                $created++;
            } catch (\Throwable $e) {
                $failed++;
                $this->warn("{$image}: {$e->getMessage()}");
            }
        }

        $this->info("Small photos: {$created} created, {$skipped} already there, {$failed} failed.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
