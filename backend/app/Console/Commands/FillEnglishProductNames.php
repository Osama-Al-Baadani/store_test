<?php

namespace App\Console\Commands;

use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Fills products.name_en from the translation batches in
 * database/data/english_names/*.json ({"<product id>": "<English name>"}).
 *
 * Only ever fills an EMPTY name_en — a name an admin has typed in the panel
 * is never overwritten — so it's safe to re-run on every deploy (the
 * migrations that ship each batch just call this).
 */
class FillEnglishProductNames extends Command
{
    protected $signature = 'catalog:fill-english-names {--dry-run : Report what would change without saving}';

    protected $description = 'Fill missing English product names from database/data/english_names';

    public function handle(): int
    {
        $names = [];
        foreach (File::glob(database_path('data/english_names/*.json')) as $file) {
            foreach (json_decode(File::get($file), true) ?? [] as $id => $name) {
                $name = trim((string) $name);
                if ($name !== '') $names[(int) $id] = $name;
            }
        }

        $filled = 0;
        foreach (array_chunk(array_keys($names), 500) as $ids) {
            $products = Product::whereIn('id', $ids)
                ->where(fn ($q) => $q->whereNull('name_en')->orWhere('name_en', ''))
                ->get(['id', 'name_en']);
            foreach ($products as $product) {
                if (! $this->option('dry-run')) {
                    // saveQuietly: a bulk data fill, not 16k individual
                    // "product edited" entries in the activity log.
                    $product->name_en = $names[$product->id];
                    $product->saveQuietly();
                }
                $filled++;
            }
        }

        $this->info(($this->option('dry-run') ? 'Would fill' : 'Filled') . " $filled English product names (" . count($names) . ' available).');
        return self::SUCCESS;
    }
}
