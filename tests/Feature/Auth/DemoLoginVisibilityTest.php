<?php

declare(strict_types=1);

use Inertia\Testing\AssertableInertia as Assert;

it('shows the demo login panel outside production when the setting is unset', function (): void {
    config()->set('payroll.show_demo_login', null);

    $this->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page->component('auth/login')->where('showDemoLogin', true));
});

it('follows the setting outside production', function (mixed $setting, bool $expected): void {
    config()->set('payroll.show_demo_login', $setting);

    $this->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page->where('showDemoLogin', $expected));
})->with([
    'env string false' => ['false', false],
    'env string true' => ['true', true],
    'boolean false' => [false, false],
    'boolean true' => [true, true],
]);

it('never shows the demo login panel in production, whatever the setting', function (): void {
    config()->set('payroll.show_demo_login', true);
    app()['env'] = 'production';

    $this->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page->where('showDemoLogin', false));
});
