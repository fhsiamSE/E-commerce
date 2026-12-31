<?php

namespace App\Console\Commands;

use App\Models\Country;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Adds many products from a CSV. Without --commit it only reports what it would do.
 *
 * Columns: SKU, Name, Category, Price, Stock are required in every row.
 * Size, Countries (codes separated by "|", empty = all) and Description are optional.
 * Images are files named after the SKU: "SKU.jpg", "SKU-2.jpg", "SKU-3.jpg", ...
 */
class ImportProducts extends Command
{
    protected $signature = 'products:import
        {csv : Path to the CSV file}
        {--images= : Folder with images named after the SKU}
        {--allow-missing-images : Also add products that have no image}
        {--limit=0 : Add at most this many products}
        {--commit : Save the products (without this nothing is saved)}';

    protected $description = 'Add products from a CSV file (preview unless --commit is given)';

    private const CATEGORIES = [
        'Rice', 'Flour', 'Chicken', 'Beef', 'Mutton', 'Fish',
        'Vegetables', 'Spice', 'Oil', 'Beans', 'Snacks', 'Drinks',
    ];

    private const REQUIRED_COLUMNS = ['sku', 'name', 'category', 'price', 'stock'];

    private const IMAGE_TYPES = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_WEBP => 'webp',
    ];

    private const MAX_IMAGE_BYTES = 5 * 1024 * 1024;

    // products.price is decimal(8,2)
    private const MAX_PRICE = 999999.99;

    public function handle(): int
    {
        $rows = $this->readCsv($this->argument('csv'));

        if ($rows === null) {
            return self::FAILURE;
        }

        $imageFolder = $this->option('images');

        if ($imageFolder && ! is_dir($imageFolder)) {
            $this->error("Image folder not found: {$imageFolder}");

            return self::FAILURE;
        }

        $commit = (bool) $this->option('commit');
        $limit = max((int) $this->option('limit'), 0);
        $imageFiles = $imageFolder ? $this->indexImages($imageFolder) : [];
        $countryIds = Country::pluck('id', 'code')->all();
        $skus = $this->lookup(ProductVariant::pluck('sku')->all());
        $names = $this->lookup(Product::pluck('product_name')->all());

        $added = 0;
        $skipped = [];

        foreach ($rows as $line => $row) {
            if ($limit && $added >= $limit) {
                break;
            }

            $images = $this->imagesFor($row['sku'], $imageFiles);
            $reason = $this->reasonToSkip($row, $images, $skus, $names, $countryIds);

            if ($reason) {
                $skipped[$reason][] = $line;

                continue;
            }

            if ($commit) {
                try {
                    $this->save($row, $images, $countryIds);
                } catch (\Throwable $e) {
                    $this->error("Line {$line}: {$e->getMessage()}");
                    $skipped['could not be saved'][] = $line;

                    continue;
                }
            }

            $skus[Str::lower($row['sku'])] = true;
            $names[Str::lower($row['name'])] = true;
            $added++;
        }

        foreach ($skipped as $reason => $lines) {
            $shown = implode(', ', array_slice($lines, 0, 10));
            $more = count($lines) > 10 ? ', ...' : '';
            $this->warn(count($lines)." skipped, {$reason} (line {$shown}{$more})");
        }

        $this->info($commit
            ? "{$added} products added."
            : "Preview only, nothing saved. {$added} products would be added. Run again with --commit to save.");

        return isset($skipped['could not be saved']) ? self::FAILURE : self::SUCCESS;
    }

    /** @return array<int, array<string, string>>|null rows keyed by their line number in a spreadsheet */
    private function readCsv(string $path): ?array
    {
        $handle = is_file($path) ? fopen($path, 'r') : false;

        if (! $handle) {
            $this->error("CSV file not found: {$path}");

            return null;
        }

        $header = array_map(
            fn ($column) => Str::lower(trim((string) $column, " \t\n\r\0\x0B\u{FEFF}")),
            fgetcsv($handle, null, ',', '"', '') ?: []
        );
        $missing = array_diff(self::REQUIRED_COLUMNS, $header);

        if ($missing) {
            $this->error('Missing columns: '.implode(', ', $missing));
            fclose($handle);

            return null;
        }

        $rows = [];

        for ($line = 2; ($values = fgetcsv($handle, null, ',', '"', '')) !== false; $line++) {
            if (trim(implode('', $values)) === '') {
                continue;
            }

            $values = array_slice(array_pad($values, count($header), ''), 0, count($header));
            $rows[$line] = array_map(fn ($value) => trim((string) $value), array_combine($header, $values));
        }

        fclose($handle);

        return $rows;
    }

    private function reasonToSkip(array $row, array $images, array $skus, array $names, array $countryIds): ?string
    {
        return match (true) {
            $row['sku'] === '' || $row['name'] === '' => 'no SKU or name',
            mb_strlen($row['sku']) > 255 || mb_strlen($row['name']) > 255 => 'SKU or name is too long',
            mb_strlen($row['size'] ?? '') > 100 => 'size is too long',
            isset($skus[Str::lower($row['sku'])]) => 'SKU already in the shop',
            isset($names[Str::lower($row['name'])]) => 'name already in the shop',
            ! in_array($row['category'], self::CATEGORIES, true) => 'category empty or not used by the shop',
            $row['price'] === '' => 'no price',
            ! preg_match('/^\d+(\.\d{1,2})?$/', $row['price'])
                || (float) $row['price'] <= 0
                || (float) $row['price'] > self::MAX_PRICE => 'price is not a valid amount',
            $row['stock'] === '' => 'no stock',
            ! preg_match('/^\d{1,9}$/', $row['stock']) => 'stock is not a whole number',
            (bool) array_diff($this->countryCodes($row, $countryIds), array_keys($countryIds)) => 'unknown country code',
            ! $images && ! $this->option('allow-missing-images') => 'no image',
            (bool) array_filter($images, fn ($image) => ! $this->imageExtension($image)) => 'image is not a JPG, PNG or WEBP under 5 MB',
            default => null,
        };
    }

    private function save(array $row, array $images, array $countryIds): void
    {
        $stored = [];

        try {
            DB::transaction(function () use ($row, $images, $countryIds, &$stored) {
                $product = Product::create([
                    'product_name' => $row['name'],
                    'description' => ($row['description'] ?? '') ?: null,
                    'price' => $row['price'],
                    'category' => $row['category'],
                    'stock' => (int) $row['stock'],
                ]);

                $product->variants()->create([
                    'size' => ($row['size'] ?? '') ?: null,
                    'sku' => $row['sku'],
                    'stock' => (int) $row['stock'],
                    'price' => $row['price'],
                ]);

                $product->countries()->sync(array_map(
                    fn ($code) => $countryIds[$code],
                    $this->countryCodes($row, $countryIds)
                ));

                foreach ($images as $index => $image) {
                    $path = 'product_images/'.Str::random(40).'.'.$this->imageExtension($image);

                    if (! Storage::disk('public')->put($path, file_get_contents($image))) {
                        throw new \RuntimeException("Could not store {$image}");
                    }

                    $stored[] = $path;
                    $product->images()->create([
                        'image' => $path,
                        'is_primary' => $index === 0,
                        'sort_order' => $index,
                    ]);
                }
            });
        } catch (\Throwable $e) {
            Storage::disk('public')->delete($stored);

            throw $e;
        }
    }

    /** @return array<int, string> */
    private function countryCodes(array $row, array $countryIds): array
    {
        $codes = array_filter(array_map('trim', explode('|', Str::lower($row['countries'] ?? ''))));

        return $codes ? array_values(array_unique($codes)) : array_keys($countryIds);
    }

    /** @return array<string, string> file paths keyed by lower-case file name without extension */
    private function indexImages(string $folder): array
    {
        $files = [];

        foreach (scandir($folder) as $file) {
            if (preg_match('/^(.+)\.(jpe?g|png|webp)$/i', $file, $match)) {
                $files[Str::lower($match[1])] = rtrim($folder, '/\\').DIRECTORY_SEPARATOR.$file;
            }
        }

        return $files;
    }

    /** @return array<int, string> */
    private function imagesFor(string $sku, array $files): array
    {
        $sku = Str::lower($sku);
        $images = isset($files[$sku]) ? [$files[$sku]] : [];

        for ($number = 2; $images && isset($files["{$sku}-{$number}"]); $number++) {
            $images[] = $files["{$sku}-{$number}"];
        }

        return $images;
    }

    private function imageExtension(string $path): ?string
    {
        if (filesize($path) > self::MAX_IMAGE_BYTES) {
            return null;
        }

        return self::IMAGE_TYPES[@getimagesize($path)[2] ?? 0] ?? null;
    }

    /** @return array<string, true> */
    private function lookup(array $values): array
    {
        return array_fill_keys(array_map(fn ($value) => Str::lower($value), $values), true);
    }
}
