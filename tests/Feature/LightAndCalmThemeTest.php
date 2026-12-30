<?php

use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function dashboardHtml(): string
{
    $admin = User::factory()->create(['role' => 'admin']);

    return test()->actingAs($admin)->get(route('dashboard'))->assertOk()->getContent();
}

it('loads the theme after the base styles', function () {
    $html = dashboardHtml();

    expect(strpos($html, 'css/theme.css'))->toBeGreaterThan(strpos($html, 'css/style.css'));
});

it('uses light menu text on a dark custom sidebar color', function () {
    AppSetting::set('sidebar_bg_light', '#12303f');

    expect(dashboardHtml())->toContain('--bg-sidebar: #12303f; --text-sidebar: #dfe5ea;');
});

it('uses dark menu text on a light custom sidebar color in dark mode', function () {
    AppSetting::set('sidebar_bg_dark', '#f0c040');

    expect(dashboardHtml())->toContain('--bg-sidebar: #f0c040; --text-sidebar: #37424d;');
});

it('keeps the standard text colors on the standard sidebar colors', function () {
    AppSetting::set('sidebar_bg_light', '#ffffff');
    AppSetting::set('sidebar_bg_dark', '#0f131c');

    expect(dashboardHtml())->toContain('--bg-sidebar: #ffffff;')->not->toContain('--text-sidebar:');
});
