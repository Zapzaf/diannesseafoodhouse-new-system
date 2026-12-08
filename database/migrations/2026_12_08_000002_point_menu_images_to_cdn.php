<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Point menu photos at the CDN (https://cdn.diannesseafoodhouse.com/storage/menu/),
 * where the dish photos are uploaded as "<Dish_Name>.jpg" (spaces → underscores).
 *
 * Dishes are matched by name (case-insensitive, surrounding spaces and a trailing
 * dot ignored), in every branch. Dishes without a CDN photo keep their image.
 * The previous image of every changed dish is kept in menu_image_backups so that
 * rolling back restores it exactly.
 */
return new class extends Migration
{
    /**
     * CDN file name => dish names that use it.
     *
     * @var array<string, list<string>>
     */
    private const PHOTOS = [
        'Baked_Scallop.jpg' => ['Baked Scallop'],
        'Beef_Tenderloin.jpg' => ['Beef Tenderloin'],
        'Beef_with_Oyster_Sauce.jpg' => ['Beef with Oyster Sauce'],
        'Butter_Chicken.jpg' => ['Butter Chicken'],
        'Calamares.jpg' => ['Calamares'],
        'Chopsuey.jpg' => ['Chopsuey'],
        'Chow_Pat_Chin.jpg' => ['Chow Pat Chin'],
        'Crispy_Fried_Boneless_Bangus.jpg' => ['Crispy Fried Boneless Bangus'],
        'Crispy_Fried_Chicken.jpg' => ['Crispy Fried Chicken'],
        'Crispy_Pata.jpg' => ['Crispy Pata'],
        'Deep_Fried_Crab_with_Salt,_Pepper_&_Garlic.jpg' => ['Deep Fried Crab with Salt, Pepper & Garlic'],
        'Deep_Fried_Shrimp_with_Salt_&_Pepper.jpg' => ['Deep Fried Shrimp with Salt & Pepper'],
        'Fish_Fillet_Taosi.jpg' => ['Fish Fillet Taosi'],
        'Garlic_Chicken.jpg' => ['Garlic Chicken'],
        'Grilled_Malasugi.jpg' => ['Grilled Malasugi'],
        'Grilled_Tuna_Belly.jpg' => ['Grilled Tuna Belly'],
        'Hot_Shrimp_Salad.jpg' => ['Hot Shrimp Salad'],
        'Jumping_Salad.jpg' => ['Jumping Salad'],
        'Kani_Salad.jpg' => ['Kani Salad'],
        'Lechon_Macau.jpg' => ['Lechon Macau', 'Letchon Macau'],
        'Lemon_Butter_Garlic_Squid.jpg' => ['Lemon Butter Garlic Squid'],
        'Lemon_Chicken.jpg' => ['Lemon Chicken'],
        'Lumpia_Shanghai.jpg' => ['Lumpia Shanghai'],
        'Pancit_Canton.jpg' => ['Pancit Canton'],
        'Pancit_Sotanghon.jpg' => ['Pancit Sotanghon'],
        'Patatim.jpg' => ['Patatim'],
        'Pork_Spare_Ribs_with_Salt_and_Pepper.jpg' => ['Pork Spare Ribs with Salt and Pepper'],
        'Seafood_Basket.jpg' => ['Seafood Basket'],
        'Shrimp_Curry_with_Curry_Powder_and_Coconut_Milk.jpg' => ['Shrimp Curry with Curry Powder and Coconut Milk'],
        'Shrimp_Fried_Rice.jpg' => ['Shrimp Fried Rice'],
        'Shrimp_Tempura.jpg' => ['Shrimp Tempura'],
        'Singaporean_Crab_with_Chili_Paste_&_Oyster_Sauce.jpg' => ['Singaporean Crab with Chili Paste & Oyster Sauce'],
        'Sizzling_Sisig_Bangus.jpg' => ['Sizzling Sisig Bangus'],
        'Sizzling_Sisig_Pork.jpg' => ['Sizzling Sisig Pork'],
        'Steamed_Fish_Fillet_Garlic.jpg' => ['Steamed Fish Fillet Garlic'],
        'Steamed_Plain_White_Rice.jpg' => ['Steamed Plain White Rice'],
        'Steamed_Pompano.jpg' => ['Steamed Pompano'],
        'Steamed_Pompano_with_Chili_Taosi.jpg' => ['Steamed Pompano with Chili Taosi', 'Steamed Pompano with Chili Taosi / Taosi'],
        'Steamed_Shrimp_with_Garnishing_Sauce.jpg' => ['Steamed Shrimp with Garnishing Sauce'],
        'Stir-Fried_Shrimp_with_Oyster_Sauce.jpg' => ['Stir-Fried Shrimp with Oyster Sauce'],
        'Sweet_and_Sour_Fish_Fillet.jpg' => ['Sweet and Sour Fish Fillet'],
        'Sweet_and_Sour_Pork.jpg' => ['Sweet and Sour Pork'],
        'Taiwan_Petchay.jpg' => ['Taiwan Petchay'],
        'Tuna_Sashimi.jpg' => ['Tuna Sashimi'],
        'Udon.jpg' => ['Udon'],
        'Yang_Chao_Fried_Rice.jpg' => ['Yang Chao Fried Rice'],
    ];

    public function up(): void
    {
        Schema::create('menu_image_backups', function (Blueprint $table) {
            $table->foreignId('menu_id')->primary();
            $table->string('image')->nullable();
        });

        $fileByDishName = [];
        foreach (self::PHOTOS as $file => $dishNames) {
            foreach ($dishNames as $dishName) {
                $fileByDishName[$this->normalize($dishName)] = $file;
            }
        }

        DB::transaction(function () use ($fileByDishName): void {
            DB::table('menus')->select(['id', 'name', 'image'])->orderBy('id')->each(function (object $menu) use ($fileByDishName): void {
                $file = $fileByDishName[$this->normalize((string) $menu->name)] ?? null;

                if ($file === null) {
                    return;
                }

                DB::table('menu_image_backups')->insert(['menu_id' => $menu->id, 'image' => $menu->image]);
                DB::table('menus')->where('id', $menu->id)->update(['image' => $this->cdnBaseUrl().rawurlencode($file)]);
            });
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            DB::table('menu_image_backups')->orderBy('menu_id')->each(function (object $backup): void {
                DB::table('menus')->where('id', $backup->menu_id)->update(['image' => $backup->image]);
            });
        });

        Schema::dropIfExists('menu_image_backups');
    }

    /** https://cdn.diannesseafoodhouse.com/storage/menu/ (the cdn disk, as uploads use). */
    private function cdnBaseUrl(): string
    {
        return rtrim((string) config('filesystems.disks.cdn.url'), '/').'/menu/';
    }

    private function normalize(string $dishName): string
    {
        return mb_strtolower(rtrim(trim($dishName), '.'));
    }
};
