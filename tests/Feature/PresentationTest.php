<?php

declare(strict_types=1);

it('serves separate platform central and tenant landing pages without listing private tenant data', function () {
    $tenant = create_tenant_with_domain('acme.localhost');
    $this->get('http://'.config('tenancy.platform_host').'/')->assertOk()->assertSee('Your operations. One organized workspace.')
        ->assertDontSee($tenant->name)->assertSee('Find your workspace');
    $this->get('http://'.central_host().'/')->assertOk()->assertSee('A clear view across your organizations.');
    $this->get('http://acme.localhost/')->assertOk()->assertSee($tenant->name)->assertSee('Welcome to your team’s workspace.');
    $this->get('http://unknown.localhost/')->assertNotFound();
});

it('persists a supported locale and renders Arabic right to left without leaking locale state', function () {
    $this->post('http://'.central_host().'/locale', ['locale' => 'ar', 'return_to' => '/login'])->assertRedirect('/login');
    $this->get('http://'.central_host().'/login')->assertOk()
        ->assertSee('lang="ar" dir="rtl"', false)->assertSee('تسجيل دخول الإدارة المركزية')
        ->assertDontSee('cdn.tailwindcss.com')->assertDontSee('alpinejs@3');
    expect(app()->getLocale())->toBe('en');
    $this->flushSession();
    $this->get('http://'.central_host().'/login')->assertOk()->assertSee('lang="en" dir="ltr"', false);
});

it('rejects unsupported locales and external return addresses', function () {
    $url = 'http://'.central_host().'/locale';
    $this->post($url, ['locale' => 'xx'])->assertSessionHasErrors('locale');
    foreach (['https://example.com', '//example.com', '/\\example.com'] as $destination) {
        $this->post($url, ['locale' => 'ar', 'return_to' => $destination])->assertSessionHasErrors('return_to');
    }
});

it('keeps English and Arabic catalogues complete with matching replacement parameters', function () {
    $english = json_decode(file_get_contents(lang_path('en.json')), true, flags: JSON_THROW_ON_ERROR);
    $arabic = json_decode(file_get_contents(lang_path('ar.json')), true, flags: JSON_THROW_ON_ERROR);
    $englishKeys = array_keys($english);
    $arabicKeys = array_keys($arabic);
    sort($englishKeys);
    sort($arabicKeys);
    expect($arabicKeys)->toBe($englishKeys);

    foreach ($english as $key => $value) {
        expect(mb_trim($arabic[$key]))->not->toBe('');
        preg_match_all('/:[a-zA-Z_]+/', $value, $englishParameters);
        preg_match_all('/:[a-zA-Z_]+/', $arabic[$key], $arabicParameters);
        sort($englishParameters[0]);
        sort($arabicParameters[0]);
        expect($arabicParameters[0])->toBe($englishParameters[0]);
    }
});

it('translates login validation and authentication failures into Arabic', function () {
    $url = 'http://'.central_host().'/login';
    $this->withSession(['locale' => 'ar'])->post($url, [])->assertSessionHasErrors([
        'email' => 'حقل البريد الإلكتروني مطلوب.',
        'password' => 'حقل كلمة المرور مطلوب.',
    ]);
    $this->withSession(['locale' => 'ar'])->post($url, [
        'email' => 'missing@example.test', 'password' => 'wrong-password',
    ])->assertSessionHasErrors(['email' => 'بيانات تسجيل الدخول غير صحيحة.']);
    expect(app()->getLocale())->toBe('en');
});

it('renders standalone navigation items', function () {
    $uri = '/_standalone-navigation';
    Illuminate\Support\Facades\Route::middleware('web')->get($uri, fn () => view('partials.sidenav', [
        'brand' => ['name' => 'Test', 'url' => '/', 'icon' => 'bi-house'],
        'navGroups' => [['label' => 'Standalone', 'url' => '/standalone', 'routes' => []]],
    ]));
    $this->get('http://'.central_host().$uri)->assertOk()->assertSee('href="/standalone"', false);
});

it('uses a contrasting foreground for light and dark brand colors', function () {
    expect(primary_foreground('255 255 255'))->toBe('#000000')
        ->and(primary_foreground('0 0 0'))->toBe('#ffffff')->and(primary_foreground('67 56 202'))->toBe('#ffffff');
    expect(primary_text_color('255 255 255'))->not->toBe('rgb(255 255 255)')
        ->and(primary_text_color('0 0 0', true))->not->toBe('rgb(0 0 0)');
});
