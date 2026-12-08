<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Public, unauthenticated Google Shopping / Merchant Center product feed
 * (RSS 2.0 + the Google "g:" namespace — the standard feed format Merchant
 * Center expects you to register a URL for). Streams the response and
 * chunks the query instead of loading the whole ~16,800-row catalog into
 * memory at once.
 *
 * Out-of-stock products are kept in the feed (with g:availability set
 * correctly) rather than removed — Google's own guidance is that pulling
 * an item out of the feed loses its accumulated performance history, where
 * marking it out of stock doesn't.
 */
class GoogleMerchantFeedController extends Controller
{
    public function __invoke(): StreamedResponse
    {
        $siteUrl = rtrim(config('services.storefront.url'), '/');
        $storeName = 'المخازن الاقتصادية';

        $response = new StreamedResponse(function () use ($siteUrl, $storeName) {
            echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
            echo '<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0">' . "\n";
            echo '<channel>' . "\n";
            echo '<title>' . $this->esc($storeName) . '</title>' . "\n";
            echo '<link>' . $this->esc($siteUrl) . '</link>' . "\n";
            echo '<description>' . $this->esc("{$storeName} — Google Merchant product feed") . '</description>' . "\n";
            flush();

            Product::query()
                ->where('is_active', true)
                ->with('brand')
                ->orderBy('id')
                ->chunkById(500, function ($products) use ($siteUrl, $storeName) {
                    foreach ($products as $product) {
                        echo $this->renderItem($product, $siteUrl, $storeName);
                    }
                    flush();
                });

            echo '</channel>' . "\n";
            echo '</rss>' . "\n";
        });

        $response->headers->set('Content-Type', 'application/xml; charset=UTF-8');

        return $response;
    }

    private function renderItem(Product $product, string $siteUrl, string $storeName): string
    {
        $price = (float) $product->regular_price;
        $salePrice = $product->sale_price !== null && (float) $product->sale_price < $price
            ? (float) $product->sale_price
            : null;

        $availability = match ($product->stock_status) {
            'instock' => 'in stock',
            'onbackorder' => 'backorder',
            default => 'out of stock',
        };

        $brand = $product->brand->name ?? $storeName;
        $gtin = $this->validGtin($product->barcode);

        $title = $this->stripHtml($product->name);
        $description = $this->stripHtml(
            $product->short_description ?: ($product->description ?: $product->name)
        );

        $xml = "<item>\n";
        $xml .= "<g:id>{$product->id}</g:id>\n";
        $xml .= '<title>' . $this->esc($title) . "</title>\n";
        $xml .= '<description>' . $this->esc($description) . "</description>\n";
        $xml .= '<link>' . $this->esc("{$siteUrl}/product/{$product->id}") . "</link>\n";

        if ($product->main_image_url) {
            $xml .= '<g:image_link>' . $this->esc($product->main_image_url) . "</g:image_link>\n";
        }

        $xml .= "<g:availability>{$availability}</g:availability>\n";
        $xml .= '<g:price>' . number_format($price, 2, '.', '') . " SAR</g:price>\n";

        if ($salePrice !== null) {
            $xml .= '<g:sale_price>' . number_format($salePrice, 2, '.', '') . " SAR</g:sale_price>\n";
        }

        $xml .= '<g:brand>' . $this->esc($brand) . "</g:brand>\n";
        $xml .= "<g:condition>new</g:condition>\n";

        if ($gtin) {
            $xml .= "<g:gtin>{$gtin}</g:gtin>\n";
        } else {
            // No valid GTIN on file for this product — tell Google that's
            // expected rather than leaving it to flag the item as missing
            // a required identifier. g:mpn (the SKU) still gets sent
            // alongside this, which is fine — Google just won't treat it
            // as an authoritative manufacturer part number.
            $xml .= "<g:identifier_exists>no</g:identifier_exists>\n";
        }

        if ($product->sku) {
            $xml .= '<g:mpn>' . $this->esc($product->sku) . "</g:mpn>\n";
        }

        $xml .= "</item>\n";

        return $xml;
    }

    /** Only lengths real GTIN/EAN/UPC formats actually use — our barcode
     * field is free text an admin typed in, not guaranteed to be a real
     * barcode, and sending Google a bogus g:gtin gets items disapproved
     * outright rather than just flagged. */
    private function validGtin(?string $barcode): ?string
    {
        if (!$barcode) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $barcode);
        return in_array(strlen($digits), [8, 12, 13, 14], true) ? $digits : null;
    }

    /** Mirrors the app's Product._strip / the website's stripHtml — same
     * reason: a lot of this catalog's descriptions were pasted in from
     * elsewhere carrying that source's own HTML along with them. */
    private function stripHtml(?string $html): string
    {
        if (!$html) {
            return '';
        }
        $text = preg_replace('/<[^>]*>/', ' ', $html);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/', ' ', $text);
        return trim($text);
    }

    private function esc(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
