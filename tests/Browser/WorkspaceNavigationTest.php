<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\AccountingCatalogSeeder;

beforeEach(function (): void {
    $this->seed(AccountingCatalogSeeder::class);
    $actor = User::factory()->create();
    $actor->syncRoles(['payroll-officer']);
    $this->actingAs($actor);
});

it('switches workspaces and reopens the last choice without mixing their sidebars', function (): void {
    $page = visit('/admin/workspaces/payroll/reports');
    $page->assertSee('Payroll reports')
        ->assertSeeLink('Payroll runs')
        ->assertDontSeeLink('Invoices')
        ->click('[aria-label="Workspace: Payroll. Switch workspace"]')
        ->click('[role="menuitem"]:has-text("Accounting")')
        ->assertPathIs('/admin/reports/accounting-dashboard')
        ->assertSeeLink('Invoices')
        ->assertDontSeeLink('Payroll runs')
        ->navigate('/workspaces')
        ->assertPathIs('/admin/reports/accounting-dashboard')
        ->navigate('/admin/payroll-runs')
        ->assertSeeLink('Preview payroll')
        ->assertSeeLink('Payroll runs')
        ->assertDontSeeLink('Invoices')
        ->assertNoJavaScriptErrors();
});

it('finds reports and settings on mobile while keeping accounting navigation short', function (): void {
    $page = visit('/admin/workspaces/accounting/reports')->on()->mobile();
    $page->resize(360, 800)
        ->assertSee('Accounting reports')
        ->assertSeeLink('Contact statements')
        ->fill('Search reports', 'balance sheet')
        ->assertSeeLink('Balance sheet')
        ->assertDontSeeLink('Contact statements')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->navigate('/admin/workspaces/accounting/settings')
        ->assertSee('Accounting settings')
        ->assertSeeLink('Tax rates')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('button[data-sidebar="trigger"]')
        ->assertSeeLink('Contacts')
        ->assertDontSeeLink('Payroll runs')
        ->click('[aria-label="Workspace: Accounting. Switch workspace"]')
        ->click('[role="menuitem"]:has-text("Payroll")')
        ->assertPathIs('/dashboard')
        ->assertNoJavaScriptErrors();
});

it('keeps invoice schedules and credits reachable after shortening the sidebar', function (): void {
    $page = visit('/admin/invoices');
    $page->click('nav[aria-label="Invoice sections"] a:has-text("Recurring invoices")')
        ->assertPathIs('/admin/recurring-invoices')
        ->click('nav[aria-label="Invoice sections"] a:has-text("Credit notes")')
        ->assertPathIs('/admin/credit-notes')
        ->assertNoJavaScriptErrors();
});

it('opens the organization settings from both its old address and the settings hub', function (): void {
    $admin = User::factory()->withoutLmsMirror()->create();
    $admin->syncRoles(['super-admin']);
    $this->actingAs($admin);

    $page = visit('/admin/organisation');
    $page->assertPathIs('/admin/organization')
        ->assertScript('document.querySelector("h1").textContent', 'Organization')
        ->assertSee('Organization currency')->assertDontSee('Organisation')
        ->navigate('/admin/workspaces/administration/settings')
        ->assertSeeLink('Organization')
        ->click('a[href="/admin/organization"]')
        ->assertPathIs('/admin/organization')
        ->resize(390, 844)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors()
        ->screenshot(filename: 'organization-settings-mobile');
});

it('keeps payroll and accounting page widths and gutters aligned', function (int $width): void {
    $admin = User::factory()->withoutLmsMirror()->create();
    $admin->syncRoles(['super-admin']);
    $this->actingAs($admin);

    $page = visit('/admin/workspaces/payroll/reports');
    $page->resize($width, 1000)->assertSee('Payroll reports');
    $geometry = <<<'JS'
        () => {
            const element = document.querySelector('[data-slot="page-container"]');
            const bounds = element.getBoundingClientRect();
            const style = getComputedStyle(element);
            return [bounds.x, bounds.width, style.paddingLeft, style.paddingRight];
        }
        JS;
    $expected = $page->script($geometry);

    if ($width >= 1280) {
        $page->click('[aria-label="Workspace: Payroll. Switch workspace"]')
            ->assertScript($geometry, $expected)
            ->keys('[role="menu"]', 'Escape');
    }

    foreach ([
        '/dashboard' => 'Dashboard',
        '/admin/payroll-runs' => 'Payroll runs',
        '/admin/pay-periods/create' => 'New pay period',
        '/admin/workspaces/payroll/settings' => 'Payroll settings',
        '/admin/reports/accounting-dashboard' => 'Accounting dashboard',
        '/admin/invoices' => 'Invoices',
        '/admin/invoices/create' => 'New invoice',
        '/admin/contacts' => 'Contacts',
        '/admin/workspaces/accounting/reports' => 'Accounting reports',
        '/admin/workspaces/accounting/settings' => 'Accounting settings',
    ] as $url => $title) {
        // Pest gives each attempt one second, then retries. On a slow CI runner
        // the abandoned load's reply arrives late and is read as the answer to a
        // later check, so let the page finish loading the first time.
        $page->navigate($url, ['timeout' => 15_000])
            ->assertScript('document.querySelector("h1").textContent', $title)
            ->assertScript($geometry, $expected)
            ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
            ->assertNoJavaScriptErrors();
    }

    $page->screenshot(filename: 'workspace-wrapper-'.$width);
})->with(['wide desktop' => 1920, 'desktop' => 1280, 'mobile' => 360]);
