<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Product;
use App\Services\ImageThumb;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Pre-generates every product/category thumbnail instead of leaving the
 * first real viewer of each image to pay the generation cost (confirmed:
 * noticeably slower first app-open right after this feature shipped, with
 * every image having to be resized on the spot the first time anyone asked
 * for it — fast again afterward since it's then cached, but a bad first
 * impression). Safe to re-run — skips anything already cached.
 */
class WarmImageThumbnails extends Command
{
    protected $signature = 'images:warm-thumbnails {--widths=150,300}';
    protected $description = 'Pre-generate product/category thumbnails so no real request ever pays the first-generation cost';

    public function handle(): int
    {
        $widths = array_map('intval', explode(',', $this->option('widths')));
        $disk = Storage::disk('public');
        $controller = app(\App\Http\Controllers\ImageThumbController::class);

        $paths = Product::query()->pluck('images')
            ->flatMap(fn ($images) => $images ?? [])
            ->merge(Category::query()->whereNotNull('image_path')->pluck('image_path'))
            ->filter()
            ->unique()
            ->values();

        $this->info("Warming {$paths->count()} unique images x " . count($widths) . ' width(s)...');
        $bar = $this->output->createProgressBar($paths->count() * count($widths));

        $generated = 0;
        $skipped = 0;
        foreach ($paths as $path) {
            foreach ($widths as $width) {
                $thumbPath = "thumbs/{$width}/{$path}";
                if (!$disk->exists($thumbPath)) {
                    if ($disk->exists($path)) {
                        // Reuses the controller's own resize logic via reflection
                        // so there's exactly one place that implements it.
                        $method = new \ReflectionMethod($controller, 'generate');
                        $method->setAccessible(true);
                        try {
                            $method->invoke($controller, $disk->path($path), $disk->path($thumbPath), $width);
                            $generated++;
                        } catch (\Throwable $e) {
                            $this->newLine();
                            $this->warn("Failed on {$path}: {$e->getMessage()}");
                        }
                    }
                } else {
                    $skipped++;
                }
                $bar->advance();
            }
        }

        $bar->finish();
        $this->newLine();
        $this->info("Done — generated {$generated}, already cached {$skipped}.");
        return self::SUCCESS;
    }
}
