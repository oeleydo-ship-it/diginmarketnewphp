<?php

namespace Tests\Feature;

use App\Enums\ProductStatus;
use App\Enums\SellerStatus;
use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\SellerProfile;
use App\Models\User;
use App\Support\RichText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LongDescriptionTest extends TestCase
{
    use RefreshDatabase;

    private function seller(): User
    {
        $role = Role::firstOrCreate(['slug' => 'seller'], ['name' => 'Seller']);
        $seller = User::factory()->create();
        $seller->roles()->attach($role);
        SellerProfile::create([
            'user_id' => $seller->id,
            'display_name' => 'Long Studio',
            'username' => 'long-studio-'.$seller->id,
            'country' => 'AE',
            'biography' => 'Approved seller',
            'status' => SellerStatus::Approved,
        ]);

        return $seller;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        $category = Category::firstOrCreate(['slug' => 'long-apps'], ['name' => 'Long Apps']);

        return array_merge([
            'category_id' => $category->id,
            'title' => 'Long Listing Kit',
            'short_description' => 'A kit with a long listing.',
            'description' => str_repeat('Complete listing copy for the product. ', 3),
            'regular_price' => '25.00',
            'version_number' => '1.0.0',
            'release_title' => 'Initial release',
            'archive' => UploadedFile::fake()->create('kit.zip', 10, 'application/zip'),
        ], $overrides);
    }

    /**
     * Rich HTML of roughly the given size in bytes, ending with a unique marker paragraph.
     */
    private function longHtml(int $bytes): string
    {
        $paragraph = '<p>Feature <strong>overview</strong> with <a href="https://example.com/docs">documentation</a> and <em>details</em>.</p>';

        return str_repeat($paragraph, intdiv($bytes, strlen($paragraph))).'<p>END-OF-LISTING-MARKER</p>';
    }

    public function test_long_description_is_saved_in_full(): void
    {
        Storage::fake('local');
        $description = $this->longHtml(140_000);

        $this->actingAs($this->seller())
            ->post('/seller/products', $this->payload(['description' => $description]))
            ->assertSessionHasNoErrors()
            ->assertRedirect('/seller/products');

        $saved = Product::firstOrFail()->description;
        $this->assertStringEndsWith('<p>END-OF-LISTING-MARKER</p>', $saved);
        $this->assertSame(RichText::plainLength($description), RichText::plainLength($saved));
    }

    public function test_description_over_the_limit_is_rejected_instead_of_truncated(): void
    {
        Storage::fake('local');

        $this->actingAs($this->seller())
            ->post('/seller/products', $this->payload(['description' => $this->longHtml(RichText::MAX_HTML_LENGTH + 1_000)]))
            ->assertSessionHasErrors('description');

        $this->assertDatabaseCount('products', 0);
    }

    public function test_pasted_inline_base64_images_are_dropped_without_failing(): void
    {
        Storage::fake('local');
        $description = str_repeat('<p>Listing copy that was pasted from a document.</p>', 5)
            .'<p><img src="data:image/png;base64,'.str_repeat('A', 50_000).'"></p>';

        $this->actingAs($this->seller())
            ->post('/seller/products', $this->payload(['description' => $description]))
            ->assertSessionHasNoErrors()
            ->assertRedirect('/seller/products');

        $saved = Product::firstOrFail()->description;
        $this->assertStringContainsString('Listing copy that was pasted from a document.', $saved);
        $this->assertStringNotContainsString('data:image', $saved);
    }

    public function test_raw_input_over_the_sanitizer_limit_is_rejected_instead_of_truncated(): void
    {
        Storage::fake('local');
        $description = str_repeat('<p>Listing copy that was pasted from a document.</p>', 5)
            .'<p><img src="data:image/png;base64,'.str_repeat('A', RichText::MAX_INPUT_BYTES).'"></p>';

        $this->actingAs($this->seller())
            ->post('/seller/products', $this->payload(['description' => $description]))
            ->assertSessionHasErrors('description');

        $this->assertDatabaseCount('products', 0);
    }

    public function test_update_rejects_description_over_the_limit(): void
    {
        $seller = $this->seller();
        $category = Category::firstOrCreate(['slug' => 'long-apps'], ['name' => 'Long Apps']);
        $product = Product::create([
            'seller_id' => $seller->id,
            'category_id' => $category->id,
            'title' => 'Existing Kit',
            'slug' => 'existing-kit',
            'short_description' => 'Existing blurb.',
            'description' => str_repeat('Existing listing copy. ', 5),
            'regular_price' => '39.00',
            'status' => ProductStatus::Draft,
        ]);

        $this->actingAs($seller)
            ->put('/seller/products/'.$product->getRouteKey(), [
                'category_id' => $category->id,
                'title' => 'Existing Kit',
                'short_description' => 'Existing blurb.',
                'description' => $this->longHtml(RichText::MAX_HTML_LENGTH + 1_000),
                'regular_price' => '39.00',
            ])
            ->assertSessionHasErrors('description');

        $this->assertSame(str_repeat('Existing listing copy. ', 5), $product->fresh()->description);
    }

    public function test_update_saves_long_description_in_full(): void
    {
        $seller = $this->seller();
        $category = Category::firstOrCreate(['slug' => 'long-apps'], ['name' => 'Long Apps']);
        $product = Product::create([
            'seller_id' => $seller->id,
            'category_id' => $category->id,
            'title' => 'Existing Kit',
            'slug' => 'existing-kit',
            'short_description' => 'Existing blurb.',
            'description' => str_repeat('Existing listing copy. ', 5),
            'regular_price' => '39.00',
            'status' => ProductStatus::Draft,
        ]);

        $this->actingAs($seller)
            ->put('/seller/products/'.$product->getRouteKey(), [
                'category_id' => $category->id,
                'title' => 'Existing Kit',
                'short_description' => 'Existing blurb.',
                'description' => $this->longHtml(140_000),
                'regular_price' => '39.00',
            ])
            ->assertSessionHasNoErrors();

        $this->assertStringEndsWith('<p>END-OF-LISTING-MARKER</p>', $product->fresh()->description);
    }
}
