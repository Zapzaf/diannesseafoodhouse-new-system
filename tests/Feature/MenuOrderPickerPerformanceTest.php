<?php

use App\Models\Branch;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('cdn', ['url' => 'https://cdn.test/storage']);
    config(['filesystems.disks.cdn.url' => 'https://cdn.test/storage']);

    $this->admin = User::factory()->create(['role' => 'admin', 'branch_id' => null]);
    $this->branch = Branch::create(['name' => 'Carcar', 'address' => 'Cebu', 'manager_id' => $this->admin->id, 'is_active' => true]);
    $this->category = MenuCategory::create(['name' => 'Dishes', 'branch_id' => $this->branch->id]);
});

function pickerDish(string $name, ?string $image): Menu
{
    return Menu::create([
        'branch_id' => test()->branch->id,
        'menu_category_id' => test()->category->id,
        'name' => $name,
        'category' => 'Dishes',
        'selling_price' => 100,
        'image' => $image,
        'created_by' => test()->admin->id,
    ]);
}

function putCdnPhoto(string $path, int $width = 750, int $height = 750): void
{
    Storage::disk('cdn')->put($path, UploadedFile::fake()->image('photo.jpg', $width, $height)->getContent());
}

it('generates small photos for existing dishes and serves them in the order picker', function () {
    putCdnPhoto('menu/Crab_&_Garlic.jpg');
    $crab = pickerDish('Crab', 'https://cdn.test/storage/menu/Crab_%26_Garlic.jpg');

    // Before the small copy exists, the full photo is used.
    $url = route('menu-orders.menus-data', ['branch_id' => $this->branch->id]);
    $this->actingAs($this->admin)->getJson($url)->assertOk()
        ->assertJsonPath('0.image_url', $crab->image)
        ->assertJsonPath('0.has_recipe', false);

    $this->artisan('menu:thumbnails')->assertSuccessful();

    Storage::disk('cdn')->assertExists('menu/thumbs/Crab_&_Garlic.jpg.jpg');
    [$width] = getimagesizefromstring(Storage::disk('cdn')->get('menu/thumbs/Crab_&_Garlic.jpg.jpg'));
    expect($width)->toBe(360);

    $this->getJson($url)->assertJsonPath('0.image_url', 'https://cdn.test/storage/menu/thumbs/Crab_%26_Garlic.jpg.jpg');
    expect($crab->fresh()->image_url)->toBe($crab->image);
});

it('reports photos it cannot shrink and carries on with the others', function () {
    Storage::disk('cdn')->put('menu/broken.jpg', 'not an image');
    putCdnPhoto('menu/good.jpg');
    pickerDish('Broken', 'https://cdn.test/storage/menu/broken.jpg');
    pickerDish('Good', 'https://cdn.test/storage/menu/good.jpg');

    $this->artisan('menu:thumbnails')->assertFailed();

    Storage::disk('cdn')->assertMissing('menu/thumbs/broken.jpg.jpg');
    Storage::disk('cdn')->assertExists('menu/thumbs/good.jpg.jpg');
});

it('makes the small photo on upload and removes it when the photo is replaced', function () {
    $payload = [
        'branch_id' => $this->branch->id,
        'name' => 'Udon',
        'selling_price' => 305,
        'menu_category_id' => $this->category->id,
        'no_ingredients' => 1,
    ];

    $this->actingAs($this->admin)->post(route('menus.store'), $payload + [
        'image' => UploadedFile::fake()->image('udon.jpg', 800, 600),
    ])->assertRedirect(route('menus.index'));

    $menu = Menu::where('name', 'Udon')->firstOrFail();
    $first = 'menu/thumbs/'.basename($menu->image).'.jpg';
    Storage::disk('cdn')->assertExists($first);

    $this->put(route('menus.update', $menu), $payload + [
        'image' => UploadedFile::fake()->image('udon-2.jpg', 800, 600),
    ])->assertRedirect();

    Storage::disk('cdn')->assertMissing($first);
    Storage::disk('cdn')->assertExists('menu/thumbs/'.basename($menu->fresh()->image).'.jpg');
});

it('shows skeleton cards in the add menu window', function () {
    $this->actingAs($this->admin)->get(route('menu-orders.create'))->assertOk()
        ->assertSee('skeleton-card', false)
        ->assertDontSee('data-search-pseudo-elements', false);
});
