<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImportProductsTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->folder = sys_get_temp_dir().'/import-'.uniqid();
        File::makeDirectory($this->folder);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);

        parent::tearDown();
    }

    private function csv(string ...$rows): string
    {
        $path = "{$this->folder}/products.csv";
        file_put_contents($path, "\u{FEFF}SKU,Name,Category,Size,Price,Stock,Countries\n".implode("\n", $rows)."\n");

        return $path;
    }

    private function image(string $name): void
    {
        file_put_contents("{$this->folder}/{$name}", base64_decode(self::PNG));
    }

    public function test_preview_saves_nothing(): void
    {
        $csv = $this->csv('Rice-5Kg-001,Test Rice (5kg),Rice,5 KG,3500,4,');
        $this->image('Rice-5Kg-001.png');

        $this->artisan('products:import', ['csv' => $csv, '--images' => $this->folder])
            ->expectsOutputToContain('1 products would be added')
            ->assertSuccessful();

        $this->assertDatabaseCount('products', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_commit_adds_the_product_once(): void
    {
        $csv = $this->csv('Rice-5Kg-001,Test Rice (5kg),Rice,5 KG,3500,4,bd|in');
        $this->image('rice-5kg-001.png');
        $this->image('rice-5kg-001-2.png');
        $arguments = ['csv' => $csv, '--images' => $this->folder, '--commit' => true];

        $this->artisan('products:import', $arguments)->assertSuccessful();
        $this->artisan('products:import', $arguments)
            ->expectsOutputToContain('SKU already in the shop')
            ->assertSuccessful();

        $product = Product::with(['variants', 'countries', 'images'])->sole();
        $this->assertSame('Test Rice (5kg)', $product->product_name);
        $this->assertEquals(3500, $product->price);
        $this->assertEquals(4, $product->stock);
        $this->assertSame('Rice-5Kg-001', $product->variants->sole()->sku);
        $this->assertSame('5 KG', $product->variants->sole()->size);
        $this->assertEqualsCanonicalizing(['bd', 'in'], $product->countries->pluck('code')->all());
        $this->assertCount(2, $product->images);
        $this->assertSame(1, $product->images->where('is_primary', true)->count());
        $product->images->each(fn ($image) => Storage::disk('public')->assertExists($image->image));
    }

    public function test_incomplete_rows_are_skipped(): void
    {
        Product::create(['product_name' => 'Old Rice', 'price' => 1, 'category' => 'Rice', 'stock' => 1]);
        $csv = $this->csv(
            'A-1,No price,Rice,,,5,',
            'A-2,No stock,Rice,,100,,',
            'A-3,Free,Rice,,0,5,',
            'A-4,No category,,,100,5,',
            'A-5,Wrong country,Rice,,100,5,jp',
            'A-6,old rice,Rice,,100,5,',
            'A-7,Good,Rice,,100,5,',
            'A-7,Same SKU,Rice,,100,5,',
        );

        $this->artisan('products:import', ['csv' => $csv, '--commit' => true, '--allow-missing-images' => true])
            ->assertSuccessful();

        $this->assertSame(['Old Rice', 'Good'], Product::orderBy('id')->pluck('product_name')->all());
        $this->assertCount(9, Product::where('product_name', 'Good')->sole()->countries);
    }

    public function test_products_without_a_usable_image_are_skipped(): void
    {
        $csv = $this->csv('B-1,No image,Rice,,100,5,', 'B-2,Broken image,Rice,,100,5,');
        file_put_contents("{$this->folder}/B-2.jpg", 'not an image');

        $this->artisan('products:import', ['csv' => $csv, '--images' => $this->folder, '--commit' => true])
            ->assertSuccessful();

        $this->assertDatabaseCount('products', 0);
    }

    public function test_limit_stops_after_that_many_products(): void
    {
        $csv = $this->csv('C-1,One,Rice,,100,5,', 'C-2,Two,Rice,,100,5,', 'C-3,Three,Rice,,100,5,');

        $this->artisan('products:import', ['csv' => $csv, '--limit' => 2, '--commit' => true, '--allow-missing-images' => true])
            ->assertSuccessful();

        $this->assertDatabaseCount('products', 2);
    }
}
