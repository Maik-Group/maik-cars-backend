<?php

use App\Enums\AppPlatform;
use App\Models\AppVersion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/dashboard/language/{locale}', function (Request $request, string $locale) {
    abort_unless(in_array($locale, ['en', 'ar', 'de', 'bg'], true), 404);

    $request->session()->put('dashboard_locale', $locale);

    return redirect()->back();
})->name('dashboard.language');

Route::get('/dashboard/currency/{currency}', function (Request $request, string $currency) {
    abort_unless(in_array($currency, ['EUR', 'USD'], true), 404);

    $request->session()->put('dashboard_currency', $currency);

    return redirect()->back();
})->middleware('auth')->name('dashboard.currency');

Route::get('/', function () {
    $defaultStoreIds = [
        AppPlatform::ANDROID => 'maik.cat.android',
        AppPlatform::IOS => '6800437659',
    ];
    $defaultStoreLinks = [
        AppPlatform::ANDROID => 'https://play.google.com/store/apps/details?id=maik.cat.android',
        AppPlatform::IOS => 'https://apps.apple.com/us/app/maik-cat/id6800437659',
    ];
    $placeholderStoreIds = ['com.example.app', '123456789'];
    $storeLinks = [];

    foreach (AppPlatform::values() as $platform) {
        try {
            $storeId = trim((string) AppVersion::query()
                ->where('platform', $platform)
                ->value('store_id'));
        } catch (Throwable) {
            $storeId = '';
        }

        if ($storeId === '' || in_array($storeId, $placeholderStoreIds, true)) {
            $storeId = $defaultStoreIds[$platform] ?? '';
        }

        $storeLinks[$platform] = $storeId === ($defaultStoreIds[$platform] ?? null)
            ? ($defaultStoreLinks[$platform] ?? null)
            : ($storeId !== '' ? AppPlatform::storeUrl($platform, $storeId) : null);
    }

    return view('welcome', compact('storeLinks'));
});

Route::redirect('/privacy-policy', '/privacy-policy/en');
Route::view('/privacy-policy/en', 'legal.privacy-policy-en')->name('legal.privacy.en');
Route::view('/privacy-policy/ar', 'legal.privacy-policy-ar')->name('legal.privacy.ar');

Route::redirect('/terms-of-use', '/terms-of-use/en');
Route::view('/terms-of-use/en', 'legal.terms-of-use-en')->name('legal.terms.en');
Route::view('/terms-of-use/ar', 'legal.terms-of-use-ar')->name('legal.terms.ar');

// Public bilingual payment, cancellation and support policies.
Route::redirect('/terms-of-service', '/terms-of-use/en');
Route::redirect('/terms-of-service/en', '/terms-of-use/en');
Route::redirect('/terms-of-service/ar', '/terms-of-use/ar');

Route::redirect('/refund-policy', '/refund-policy/en');
Route::view('/refund-policy/en', 'legal.public-policy', ['type' => 'refund', 'locale' => 'en'])->name('legal.refund.en');
Route::view('/refund-policy/ar', 'legal.public-policy', ['type' => 'refund', 'locale' => 'ar'])->name('legal.refund.ar');

Route::redirect('/cancellation-policy', '/cancellation-policy/en');
Route::view('/cancellation-policy/en', 'legal.public-policy', ['type' => 'cancellation', 'locale' => 'en'])->name('legal.cancellation.en');
Route::view('/cancellation-policy/ar', 'legal.public-policy', ['type' => 'cancellation', 'locale' => 'ar'])->name('legal.cancellation.ar');

Route::redirect('/contact', '/contact/en');
Route::view('/contact/en', 'legal.public-policy', ['type' => 'contact', 'locale' => 'en'])->name('legal.contact.en');
Route::view('/contact/ar', 'legal.public-policy', ['type' => 'contact', 'locale' => 'ar'])->name('legal.contact.ar');

