<?php

use App\Models\AppSetting;
use App\Models\Branch;
use App\Models\CateringCategory;
use App\Models\CateringInquiry;
use App\Models\CateringPackage;
use App\Models\ContactMessage;
use App\Models\MenuCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function websiteAdmin(): User
{
    return User::factory()->create(['role' => 'admin', 'branch_id' => null]);
}

it('seeds the buffet packages and an empty food trays category', function () {
    expect(CateringCategory::pluck('name')->all())->toBe(['Buffet Packages', 'Food Trays'])
        ->and(CateringPackage::count())->toBe(3)
        ->and(CateringPackage::where('name', 'Heritage Cebu Feast')->first())
        ->pax_min->toBe(60)
        ->pax_max->toBe(120)
        ->is_featured->toBeTrue();
});

it('keeps website pages away from regular users and guests', function () {
    $regular = User::factory()->create(['role' => 'regular_user']);

    $this->get(route('website.catering-packages.index'))->assertRedirect(route('login'));
    $this->actingAs($regular)->get(route('website.catering-packages.index'))->assertForbidden();
    $this->actingAs($regular)->get(route('website.contact-messages.index'))->assertForbidden();
});

it('renders every website admin page', function () {
    $admin = websiteAdmin();
    $package = CateringPackage::first();
    $inquiry = CateringInquiry::create([
        'reference_code' => 'CAT-ABC123', 'client_name' => 'Ana Cruz', 'email' => 'ana@example.com', 'phone' => '0917',
        'event_type' => 'Birthday Celebration', 'event_date' => now()->addMonth(), 'estimated_guests' => 50,
        'venue_location' => 'Carcar', 'preferred_package' => $package->name, 'catering_package_id' => $package->id,
    ]);
    $message = ContactMessage::create(['name' => 'Ben', 'email' => 'ben@example.com', 'subject' => 'Hello', 'message' => "Line 1\nLine 2"]);

    $this->actingAs($admin);
    foreach ([
        route('website.catering-categories.index'), route('website.catering-categories.create'),
        route('website.catering-categories.edit', CateringCategory::first()),
        route('website.catering-packages.index'), route('website.catering-packages.create'),
        route('website.catering-packages.edit', $package),
        route('website.catering-inquiries.index'), route('website.catering-inquiries.show', $inquiry),
        route('website.contact-messages.index'), route('website.contact-messages.show', $message),
        route('website.contact-details.edit'),
    ] as $url) {
        $this->get($url)->assertOk();
    }

    $this->getJson(route('website.catering-packages.data', ['category_id' => $package->catering_category_id]))
        ->assertOk()->assertJsonPath('total', 3)->assertJsonPath('data.0.pax_label', '30 – 60 pax');
    $this->getJson(route('website.catering-inquiries.data', ['status' => 'new']))->assertOk()->assertJsonPath('total', 1);
    $this->getJson(route('website.contact-messages.data', ['read' => '1']))->assertOk()->assertJsonPath('total', 1); // opened above
});

it('lets a branch manager add a food tray package with pax and inclusions', function () {
    $manager = User::factory()->create(['role' => 'branch_manager']);
    $trays = CateringCategory::where('name', 'Food Trays')->first();

    $this->actingAs($manager)->post(route('website.catering-packages.store'), [
        'catering_category_id' => $trays->id,
        'name' => 'Pancit Canton Tray',
        'subtitle' => 'Party size',
        'pax_min' => 10,
        'pax_max' => 15,
        'price' => 1450,
        'price_unit' => 'per tray',
        'inclusions' => "Seafood pancit canton\n\n  Calamansi on the side  ",
        'is_active' => '1',
        'is_featured' => '0',
    ])->assertRedirect(route('website.catering-packages.index'));

    $tray = CateringPackage::where('name', 'Pancit Canton Tray')->firstOrFail();
    expect($tray->category->name)->toBe('Food Trays')
        ->and($tray->paxLabel())->toBe('10 – 15 pax')
        ->and($tray->inclusionList())->toBe(['Seafood pancit canton', 'Calamansi on the side'])
        ->and($tray->is_active)->toBeTrue()
        ->and($tray->is_featured)->toBeFalse();
});

it('validates the pax range and price unit', function () {
    $this->actingAs(websiteAdmin())->post(route('website.catering-packages.store'), [
        'catering_category_id' => CateringCategory::first()->id,
        'name' => 'Bad', 'pax_min' => 50, 'pax_max' => 10, 'price_unit' => 'per bucket',
    ])->assertSessionHasErrors(['pax_max', 'price_unit']);
});

it('does not delete a catering category that still has packages', function () {
    $buffet = CateringCategory::where('name', 'Buffet Packages')->first();
    $trays = CateringCategory::where('name', 'Food Trays')->first();

    $this->actingAs(websiteAdmin());
    $this->delete(route('website.catering-categories.destroy', $buffet))->assertSessionHasErrors('category');
    $this->delete(route('website.catering-categories.destroy', $trays))->assertRedirect();

    expect(CateringCategory::pluck('name')->all())->toBe(['Buffet Packages']);
});

it('updates the pax, date, status and notes of an inquiry', function () {
    $inquiry = CateringInquiry::create([
        'reference_code' => 'CAT-XYZ789', 'client_name' => 'Ana', 'email' => 'ana@example.com', 'phone' => '0917',
        'event_type' => 'Wedding Reception', 'event_date' => '2027-02-14', 'estimated_guests' => 120, 'venue_location' => 'Cebu City',
    ]);

    $this->actingAs(websiteAdmin())->put(route('website.catering-inquiries.update', $inquiry), [
        'status' => 'quoted', 'estimated_guests' => 150, 'event_date' => '2027-02-15', 'admin_notes' => 'Sent quotation',
    ])->assertRedirect(route('website.catering-inquiries.show', $inquiry));

    expect($inquiry->fresh())
        ->status->toBe('quoted')
        ->estimated_guests->toBe(150)
        ->admin_notes->toBe('Sent quotation')
        ->and($inquiry->fresh()->event_date->toDateString())->toBe('2027-02-15');
});

it('marks a message read when opened and unread on request', function () {
    $message = ContactMessage::create(['name' => 'Ben', 'email' => 'ben@example.com', 'subject' => 'Hi', 'message' => 'Hello']);
    $this->actingAs(websiteAdmin());

    $this->get(route('website.contact-messages.show', $message))->assertOk()->assertSee('Hello');
    expect($message->fresh()->is_read)->toBeTrue();

    $this->patch(route('website.contact-messages.unread', $message))->assertRedirect();
    expect($message->fresh()->is_read)->toBeFalse();
});

it('saves the website contact details as settings', function () {
    $this->actingAs(websiteAdmin())->put(route('website.contact-details.update'), [
        'phone' => '+63 900 000 0000', 'support_email' => 'hello@example.com', 'sales_email' => 'sales@example.com',
        'carcar_address' => 'Carcar', 'carcar_hours' => '9 AM – 9 PM', 'mandaue_address' => 'Mandaue', 'mandaue_hours' => '10 AM – 10 PM',
    ])->assertRedirect(route('website.contact-details.edit'));

    expect(AppSetting::get('website.phone'))->toBe('+63 900 000 0000')
        ->and(AppSetting::get('website.carcar_hours'))->toBe('9 AM – 9 PM');
});

it('lets menu categories be hidden from the website', function () {
    $admin = websiteAdmin();
    $branch = Branch::create(['name' => 'Carcar', 'address' => 'Carcar', 'manager_id' => $admin->id, 'is_active' => true]);

    $this->actingAs($admin)->post(route('menu-categories.store'), [
        'name' => 'Storage', 'branch_id' => $branch->id, 'show_on_website' => '0',
    ])->assertRedirect();
    $this->post(route('menu-categories.store'), ['name' => 'Appetizers', 'branch_id' => $branch->id])->assertRedirect();

    expect(MenuCategory::where('name', 'Storage')->first()->show_on_website)->toBeFalse()
        ->and(MenuCategory::where('name', 'Appetizers')->first()->show_on_website)->toBeTrue();
});
