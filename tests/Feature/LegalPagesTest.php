<?php

it('serves every localized legal page', function (string $uri, string $expectedText) {
    $this->get($uri)
        ->assertOk()
        ->assertSee($expectedText);
})->with([
    'English privacy policy' => ['/privacy-policy/en', 'Privacy Policy'],
    'Arabic privacy policy' => ['/privacy-policy/ar', 'سياسة الخصوصية'],
    'English terms of use' => ['/terms-of-use/en', 'Terms of Use'],
    'Arabic terms of use' => ['/terms-of-use/ar', 'شروط الاستخدام'],
]);

it('redirects the default legal links to English', function () {
    $this->get('/privacy-policy')->assertRedirect('/privacy-policy/en');
    $this->get('/terms-of-use')->assertRedirect('/terms-of-use/en');
});

it('serves payment and support policies publicly in English and Arabic', function (): void {
    foreach ([
        '/refund-policy/en', '/refund-policy/ar',
        '/cancellation-policy/en', '/cancellation-policy/ar',
        '/contact/en', '/contact/ar',
    ] as $path) {
        $this->get($path)->assertOk();
    }
});

it('redirects compatibility and new policy urls', function (): void {
    foreach ([
        '/refund-policy' => '/refund-policy/en',
        '/cancellation-policy' => '/cancellation-policy/en',
        '/contact' => '/contact/en',
        '/terms-of-service' => '/terms-of-use/en',
        '/terms-of-service/ar' => '/terms-of-use/ar',
    ] as $uri => $target) {
        $this->get($uri)->assertRedirect($target);
    }
});

it('links refund policy to contact and cancellation', function (): void {
    $this->get('/refund-policy/en')
        ->assertOk()
        ->assertSee(route('legal.contact.en'))
        ->assertSee(route('legal.cancellation.en'));
});
