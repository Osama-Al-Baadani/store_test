<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Services\MeilisearchService;
use Illuminate\Console\Command;

/**
 * Pushes every product into the Meilisearch index — needed once after the
 * index is first created (nothing indexes a product that existed before the
 * search-sync model hooks did), and safe to re-run any time the index needs
 * rebuilding from scratch (e.g. after wiping Meilisearch's data directory).
 * Ongoing changes after this don't need it — Product::booted() keeps the
 * index in sync on every save/delete going forward.
 */
class ReindexProductSearch extends Command
{
    protected $signature = 'products:reindex-search {--batch=500}';
    protected $description = 'Backfill every product into the Meilisearch search index';

    public function handle(): int
    {
        $meili = new MeilisearchService();

        if (! $meili->isAvailable()) {
            $this->error('Meilisearch is not reachable — check it is running and MEILISEARCH_HOST/MEILISEARCH_KEY are set.');
            return self::FAILURE;
        }

        $this->info('Configuring index settings...');
        $meili->configureIndex();

        $batchSize = (int) $this->option('batch');
        $total = Product::count();
        $this->info("Indexing {$total} products in batches of {$batchSize}...");
        $bar = $this->output->createProgressBar($total);

        Product::query()->orderBy('id')->chunk($batchSize, function ($products) use ($meili, $bar) {
            $meili->indexProducts($products);
            $bar->advance($products->count());
        });

        $bar->finish();
        $this->newLine();
        $this->info('Done.');
        return self::SUCCESS;
    }
}
