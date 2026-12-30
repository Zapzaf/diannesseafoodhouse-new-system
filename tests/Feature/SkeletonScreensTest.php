<?php

use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

it('uses skeletons instead of loading spinners on every page', function () {
    $admin = User::factory()->create(['role' => 'admin', 'branch_id' => null]);
    Branch::create(['name' => 'Carcar', 'address' => 'Cebu', 'manager_id' => $admin->id, 'is_active' => true]);
    $this->actingAs($admin);

    $pages = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => in_array('GET', $route->methods(), true) && ! str_contains($route->uri(), '{'))
        ->reject(fn ($route) => preg_match('#(^|/)(export|data|api|login|up|sanctum|_boost|storage)(/|$)#', $route->uri()))
        ->map(fn ($route) => $route->uri())
        ->unique();

    $checked = [];

    foreach ($pages as $uri) {
        $response = $this->get('/'.ltrim($uri, '/'));

        // Redirects, JSON endpoints and standalone print pages have no app layout.
        if ($response->status() !== 200 || ! str_contains((string) $response->getContent(), 'id="navProgressBar"')) {
            continue;
        }

        $html = $response->getContent();
        $checked[] = $uri;

        expect(str_contains($html, 'id="pageSkeleton"'))->toBeTrue("{$uri} has no page skeleton")
            ->and(str_contains($html, 'spinner-border text-primary'))->toBeFalse("{$uri} still shows a loading spinner");
    }

    expect(count($checked))->toBeGreaterThan(40);
});

it('gives list tables one skeleton cell per column', function () {
    $html = (string) $this->blade('<table><tbody><x-skeleton.table-rows :columns="4" :rows="3" /></tbody></table>');

    expect(substr_count($html, '<tr class="skeleton-row"'))->toBe(3)
        ->and(substr_count($html, '<td'))->toBe(12);
});

it('decides on the page skeleton after the tables have handled the click', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $html = $this->actingAs($admin)->get(route('suppliers.index'))->assertOk()->getContent();

    // On document these run before the table paging listener, which left the
    // page covered for 10 seconds although the new rows were already there.
    expect($html)
        ->toMatch("/window\\.addEventListener\\('click'(?:(?!addEventListener).)*Skeleton\\.showPage\\(link/s")
        ->toMatch("/window\\.addEventListener\\('submit'(?:(?!addEventListener).)*Skeleton\\.showPage\\(button/s");
});
