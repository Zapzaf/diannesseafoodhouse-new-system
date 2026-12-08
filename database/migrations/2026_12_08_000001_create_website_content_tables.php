<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Content shared with the public website (diannesseafoodhouse-website), which
 * reads these tables through a second database connection:
 * - menu_categories.show_on_website: hide internal categories from the public menu
 * - catering categories / packages: editable catering offers (pax, price, inclusions)
 * - catering inquiries / contact messages: submitted from the website forms
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menu_categories', function (Blueprint $table) {
            $table->boolean('show_on_website')->default(true)->after('description');
        });

        Schema::create('catering_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->text('description')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('catering_packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('catering_category_id')->constrained('catering_categories')->restrictOnDelete();
            $table->string('name');
            $table->string('subtitle')->nullable();
            $table->unsignedInteger('pax_min')->nullable();
            $table->unsignedInteger('pax_max')->nullable();
            $table->decimal('price', 12, 2)->nullable();
            $table->string('price_unit', 40)->default('per head');
            $table->text('inclusions')->nullable(); // one inclusion per line
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['catering_category_id', 'is_active', 'sort_order'], 'catering_packages_listing_index');
        });

        Schema::create('catering_inquiries', function (Blueprint $table) {
            $table->id();
            $table->string('reference_code')->unique();
            $table->foreignId('catering_package_id')->nullable()->constrained('catering_packages')->nullOnDelete();
            $table->string('client_name');
            $table->string('email');
            $table->string('phone');
            $table->string('event_type');
            $table->date('event_date');
            $table->unsignedInteger('estimated_guests');
            $table->string('venue_location');
            $table->string('preferred_package')->nullable();
            $table->text('notes')->nullable();
            $table->string('status')->default('new');
            $table->text('admin_notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'event_date']);
        });

        Schema::create('contact_messages', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('phone')->nullable();
            $table->string('subject');
            $table->text('message');
            $table->boolean('is_read')->default(false);
            $table->timestamps();

            $table->index(['is_read', 'created_at']);
        });

        $this->seedCateringContent();

        // Internal (non-dining) categories should not appear on the public menu.
        DB::table('menu_categories')->where('name', 'like', '%STORAGE%')->update(['show_on_website' => false]);
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_messages');
        Schema::dropIfExists('catering_inquiries');
        Schema::dropIfExists('catering_packages');
        Schema::dropIfExists('catering_categories');

        Schema::table('menu_categories', function (Blueprint $table) {
            $table->dropColumn('show_on_website');
        });
    }

    /**
     * Start with the packages the website already advertised, plus an empty
     * "Food Trays" category ready for tray offers.
     */
    private function seedCateringContent(): void
    {
        $now = now();

        $buffetId = DB::table('catering_categories')->insertGetId([
            'name' => 'Buffet Packages', 'description' => 'Full-service buffet catering for events.',
            'sort_order' => 1, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);

        DB::table('catering_categories')->insert([
            'name' => 'Food Trays', 'description' => 'Party trays for pick-up or delivery.',
            'sort_order' => 2, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);

        $packages = [
            [
                'name' => 'Coastal Classic', 'subtitle' => 'Intimate Family Gatherings & Birthdays',
                'pax_min' => 30, 'pax_max' => 60, 'price' => 480, 'is_featured' => false,
                'inclusions' => [
                    'Choice of 2 Signature Seafood Mains (Baked Scallops, Calamares, or Fish Fillet)',
                    'Choice of 1 Hearty Land Dish (Garlic Butter Chicken or Lumpia Shanghai)',
                    'Chopsuey or Sautéed Taiwan Pechay',
                    'Yang Chao Fried Rice & Steamed Jasmine Rice',
                    'Buffet chafing setup, coastal styling & attentive service staff',
                ],
            ],
            [
                'name' => 'Heritage Cebu Feast', 'subtitle' => 'Milestone Celebrations & Corporate Events',
                'pax_min' => 60, 'pax_max' => 120, 'price' => 680, 'is_featured' => true,
                'inclusions' => [
                    'Baked Scallops & Kani Crab Salad starter bar',
                    'Choice of 3 Seafood Specialties (Hot Shrimp Salad, Shrimp Tempura, Grilled Malasugi, or Steamed Fish)',
                    'Choice of 2 Land Classics (Crispy Pata, Lechon Macau, or Beef Tenderloin)',
                    'Seafood Pancit Canton, Chopsuey & Yang Chao Fried Rice',
                    'Full coastal-garden buffet styling, tableware & dedicated event captain',
                ],
            ],
            [
                'name' => 'Grand Cebuano Banquet', 'subtitle' => 'Dream Wedding Receptions & Gala Feasts',
                'pax_min' => 100, 'pax_max' => 300, 'price' => 920, 'is_featured' => false,
                'inclusions' => [
                    'Live Sashimi & Baked Scallops appetizer grazing station',
                    'Signature Singaporean Chili Crab & Steamed Whole Pompano centerpieces',
                    'Crispy Pata, Beef Tenderloin & Hot Shrimp Salad banquet spread',
                    'Custom coastal-botanical table styling & full plated or buffet hospitality',
                    'Complimentary tasting session for the couple at our Carcar flagship',
                ],
            ],
        ];

        foreach ($packages as $index => $package) {
            DB::table('catering_packages')->insert([
                ...$package,
                'inclusions' => implode("\n", $package['inclusions']),
                'catering_category_id' => $buffetId,
                'price_unit' => 'per head',
                'is_active' => true,
                'sort_order' => $index + 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
};
