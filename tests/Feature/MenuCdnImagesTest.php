<?php

use App\Models\Branch;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function cdnImagesMigration(): object
{
    return require database_path('migrations/2026_12_08_000002_point_menu_images_to_cdn.php');
}

function menuNamed(string $name, ?string $image = null): Menu
{
    $user = User::factory()->create(['role' => 'admin']);
    $branch = Branch::create(['name' => 'Branch '.$name, 'address' => 'Cebu', 'manager_id' => $user->id, 'is_active' => true]);
    $category = MenuCategory::create(['name' => 'Dishes', 'branch_id' => $branch->id]);

    return Menu::create([
        'branch_id' => $branch->id,
        'menu_category_id' => $category->id,
        'name' => $name,
        'category' => 'Dishes',
        'selling_price' => 100,
        'image' => $image,
        'created_by' => $user->id,
    ]);
}

it('points dishes at their CDN photo and restores the old images on rollback', function () {
    $migration = cdnImagesMigration();
    $migration->down(); // undo the run from RefreshDatabase so it applies to the dishes below

    $kani = menuNamed('Kani Salad', 'menus/old-kani.jpg');
    $crab = menuNamed('Deep Fried Crab with Salt, Pepper & Garlic');
    $rice = menuNamed('Steamed plain white rice.');
    $lechon = menuNamed('Letchon Macau');
    $shake = menuNamed('Mango Shake', 'menus/mango.jpg');

    $migration->up();

    $base = 'https://cdn.diannesseafoodhouse.com/storage/menu/';
    expect($kani->fresh()->image)->toBe($base.'Kani_Salad.jpg')
        ->and($crab->fresh()->image)->toBe($base.'Deep_Fried_Crab_with_Salt%2C_Pepper_%26_Garlic.jpg')
        ->and($rice->fresh()->image)->toBe($base.'Steamed_Plain_White_Rice.jpg')
        ->and($lechon->fresh()->image)->toBe($base.'Lechon_Macau.jpg')
        ->and($shake->fresh()->image)->toBe('menus/mango.jpg');

    $migration->down();

    expect($kani->fresh()->image)->toBe('menus/old-kani.jpg')
        ->and($crab->fresh()->image)->toBeNull()
        ->and(Schema::hasTable('menu_image_backups'))->toBeFalse();

    $migration->up(); // leave the schema as RefreshDatabase expects
});

it('builds image urls for both CDN links and uploaded files', function () {
    expect(menuNamed('A', 'https://cdn.diannesseafoodhouse.com/storage/menu/Udon.jpg')->image_url)
        ->toBe('https://cdn.diannesseafoodhouse.com/storage/menu/Udon.jpg')
        ->and(menuNamed('B', 'menus/udon.jpg')->image_url)->toBe(asset('storage/menus/udon.jpg'))
        ->and(menuNamed('C')->image_url)->toBeNull();
});

it('uploads dish photos to the cdn menu folder and stores the cdn url', function () {
    Storage::fake('cdn', ['url' => 'https://cdn.test/storage']);
    config(['filesystems.disks.cdn.url' => 'https://cdn.test/storage']);

    $carcar = menuNamed('Kani Salad');
    $admin = User::factory()->create(['role' => 'admin', 'branch_id' => null]);

    $this->actingAs($admin)->post(route('menus.store'), [
        'branch_id' => $carcar->branch_id,
        'name' => 'Baked Scallop',
        'selling_price' => 305,
        'menu_category_id' => $carcar->menu_category_id,
        'no_ingredients' => 1,
        'image' => UploadedFile::fake()->image('scallop.jpg'),
    ])->assertRedirect(route('menus.index'));

    $menu = Menu::where('name', 'Baked Scallop')->firstOrFail();
    $firstPath = Str::after($menu->image, 'https://cdn.test/storage/');

    expect($menu->image)->toStartWith('https://cdn.test/storage/menu/')
        ->and($menu->image_url)->toBe($menu->image);
    Storage::disk('cdn')->assertExists($firstPath);

    // Replacing the photo removes the old file...
    $this->actingAs($admin)->put(route('menus.update', $menu), [
        'name' => 'Baked Scallop',
        'selling_price' => 305,
        'menu_category_id' => $carcar->menu_category_id,
        'no_ingredients' => 1,
        'image' => UploadedFile::fake()->image('scallop-2.jpg'),
    ])->assertRedirect();

    $secondPath = Str::after($menu->fresh()->image, 'https://cdn.test/storage/');
    Storage::disk('cdn')->assertMissing($firstPath);
    Storage::disk('cdn')->assertExists($secondPath);

    // ...but not while another dish (e.g. the other branch) still uses it.
    $carcar->update(['image' => $menu->fresh()->image]);

    $this->actingAs($admin)->put(route('menus.update', $menu), [
        'name' => 'Baked Scallop',
        'selling_price' => 305,
        'menu_category_id' => $carcar->menu_category_id,
        'no_ingredients' => 1,
        'image' => UploadedFile::fake()->image('scallop-3.jpg'),
    ])->assertRedirect();

    Storage::disk('cdn')->assertExists($secondPath);
});
