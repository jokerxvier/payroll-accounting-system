<?php

declare(strict_types=1);

use App\Models\Pas\Currency;
use App\Models\User;

it('adds and toggles currencies from settings on desktop and fits the mobile screen', function (): void {
    useLmsSqliteMirror();
    $operator = User::factory()->withoutLmsMirror()->create();
    $operator->assignRole('platform-admin');
    $this->actingAs($operator);

    $page = visit('/admin/workspaces/payroll/settings');
    $page->resize(1440, 1000)
        ->assertSeeLink('Currencies')
        ->click('Currencies')
        ->assertPathIs('/admin/currencies')
        ->assertSeeLink('Payroll runs')
        ->click('Add currency')
        ->click('Choose a currency')
        ->fill('[aria-label="Search available currencies"]', 'EUR')
        ->click('[role="option"]:has-text("EUR — Euro")')
        ->screenshotElement('[role="dialog"]', filename: 'currencies-add-dialog')
        ->click('[role="dialog"] button[type="submit"]')
        ->assertSee('Euro')
        ->assertNoJavaScriptErrors();

    expect(Currency::query()->where('code', 'EUR')->firstOrFail()->is_enabled)->toBeTrue();
    $page->click('[aria-label="Disable EUR"]')->assertSee('Disabled');
    expect(Currency::query()->where('code', 'EUR')->firstOrFail()->is_enabled)->toBeFalse();
    $page->click('[aria-label="Enable EUR"]')->assertPresent('[aria-label="Disable EUR"]');
    expect(Currency::query()->where('code', 'EUR')->firstOrFail()->is_enabled)->toBeTrue();
    $page->screenshot(filename: 'currencies-desktop');

    $page->resize(360, 800)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->screenshot(filename: 'currencies-mobile')
        ->click('Add currency')
        ->click('Choose a currency')
        ->fill('[aria-label="Search available currencies"]', 'GBP')
        ->assertSee('GBP — Pound Sterling')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->screenshot(filename: 'currencies-mobile-picker')
        ->assertNoJavaScriptErrors();
});
