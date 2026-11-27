<?php

declare(strict_types=1);

it('introduces the platform in both languages and uses the configured demo contact', function (string $locale, string $heading, string $direction) {
    config(['support.email' => 'sales@example.test', 'support.url' => null]);

    $this->withSession(['locale' => $locale])->get('http://'.config('tenancy.platform_host').'/')
        ->assertOk()
        ->assertSee($heading)
        ->assertSee('dir="'.$direction.'"', false)
        ->assertSee('mailto:sales@example.test', false)
        ->assertSee('id="workspaces"', false)
        ->assertSee('images/logo/colord-sm.png', false);
})->with([
    ['en', 'Less busywork.', 'ltr'],
    ['ar', 'تفاصيل أقل تشتّتاً.', 'rtl'],
]);

it('shows honest contact instructions when a sales destination has not been configured', function () {
    config(['support.email' => null, 'support.url' => null]);

    $this->get('http://'.config('tenancy.platform_host').'/')
        ->assertOk()
        ->assertSee('contact the RQT representative')
        ->assertDontSee('mailto:', false);
});
