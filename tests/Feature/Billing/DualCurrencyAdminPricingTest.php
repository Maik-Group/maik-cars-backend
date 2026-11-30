<?php

use App\Filament\Resources\BillingPlanPrices\BillingPlanPriceResource;
use App\Filament\Support\CurrencyOfferPricing;
use App\Models\BillingPlanPrice;
use App\Models\User;
use App\Services\Subscriptions\StripeBillingGateway;
use App\Services\Subscriptions\StripeCheckoutService;
use App\Services\Subscriptions\StripeOfferCatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

test('saving USD and EUR pricing immediately publishes verified revisions and retains historical snapshots', function (): void {
    config()->set('stripe_billing.environment', 'sandbox');
    config()->set('stripe_billing.secret_key', 'sk_test_dual_currency_test');
    Permission::findOrCreate('manage_subscription_products', 'web');
    $actor = User::factory()->create(['is_active' => true]);
    $actor->givePermissionTo('manage_subscription_products');

    $service = app(StripeOfferCatalogService::class);
    $usd = $service->createDraft($actor, [
        'offer_key' => 'credits-10', 'revision' => 1, 'environment' => 'sandbox',
        'kind' => 'topup', 'name' => '10 Credits', 'duration_months' => null,
        'credits' => 10, 'currency' => 'USD', 'amount_minor' => 399,
        'terms_version' => 'v1', 'stripe_product_id' => 'prod_usd', 'stripe_price_id' => 'price_usd',
    ], 'Initial USD price');
    $gateway = Mockery::mock(StripeBillingGateway::class);
    $gateway->shouldReceive('price')->with('price_usd')->once()->andReturn([
        'id' => 'price_usd', 'active' => true, 'currency' => 'usd', 'unit_amount' => 399,
        'product' => 'prod_usd', 'type' => 'one_time', 'recurring' => null,
    ]);
    $service->verifyAndPublish($actor, $usd, 'Published', $gateway);

    $gateway->shouldReceive('provisionAdminOfferPrice')->twice()->andReturnUsing(function (BillingPlanPrice $offer): array {
        expect($offer->stripe_price_id)->toBeNull();
        $currency = strtolower($offer->currency);
        return [
            'id' => 'price_new_'.$currency, 'active' => true, 'currency' => $currency,
            'unit_amount' => $offer->amount_minor, 'livemode' => false,
            'product' => 'prod_new_'.$currency, 'type' => 'one_time', 'recurring' => null,
        ];
    });
    app()->instance(StripeBillingGateway::class, $gateway);
    $data = ['price_usd' => '4.99', 'price_eur' => '3.49'];
    CurrencyOfferPricing::save($actor, 'credits-10', 'topup', '10 Credits', 10, null, null, $data);
    // Saving an unchanged price is idempotent.
    CurrencyOfferPricing::save($actor, 'credits-10', 'topup', '10 Credits', 10, null, null, $data);

    expect($usd->fresh()->amount_minor)->toBe(399)
        ->and($usd->fresh()->checkoutEligible())->toBeTrue()
        ->and(CurrencyOfferPricing::latest('credits-10', 'USD')->checkoutEligible())->toBeTrue()
        ->and(CurrencyOfferPricing::latest('credits-10', 'EUR')->checkoutEligible())->toBeTrue()
        ->and(CurrencyOfferPricing::display('credits-10', 'USD'))->toBe('4.99 USD')
        ->and(CurrencyOfferPricing::display('credits-10', 'EUR'))->toBe('3.49 EUR')
        ->and(BillingPlanPrice::query()->where('offer_key', 'credits-10')->count())->toBe(3)
        ->and(BillingPlanPriceResource::getEloquentQuery()->count())->toBe(1);
    expect(CurrencyOfferPricing::fieldValues('credits-10'))->toBe(['price_eur' => '3.49', 'price_usd' => '4.99']);
    expect(CurrencyOfferPricing::latest('credits-10', 'EUR')->stripe_price_id)->toBe('price_new_eur');
    $offers = app(StripeCheckoutService::class)->catalog()['topUps'];
    expect(collect($offers)->pluck('currency')->sort()->values()->all())->toBe(['EUR', 'USD']);
    expect(collect($offers)->firstWhere('currency', 'USD')['amountMinor'])->toBe(499);
    expect(collect($offers)->firstWhere('currency', 'EUR')['amountMinor'])->toBe(349);
});

test('manual Stripe identifiers are rejected by the amount-only admin form', function (): void {
    config()->set('stripe_billing.environment', 'sandbox');
    Permission::findOrCreate('manage_subscription_products', 'web');
    $actor = User::factory()->create(['is_active' => true]);
    $actor->givePermissionTo('manage_subscription_products');

    expect(fn () => CurrencyOfferPricing::save(
        $actor, 'credits-20', 'topup', '20 Credits', 20, null, null,
        ['price_eur' => '8.50', 'stripe_product_id_eur' => 'prod_only']
    ))->toThrow(ValidationException::class);
    expect(BillingPlanPrice::query()->count())->toBe(0);
});

test('retiring a package currency retires all published revisions so no older price resurfaces', function (): void {
    config()->set('stripe_billing.environment', 'sandbox');
    config()->set('stripe_billing.secret_key', 'sk_test_retire_currency');
    Permission::findOrCreate('manage_subscription_products', 'web');
    $actor = User::factory()->create(['is_active' => true]);
    $actor->givePermissionTo('manage_subscription_products');
    $service = app(StripeOfferCatalogService::class);
    $gateway = Mockery::mock(StripeBillingGateway::class);

    foreach ([1 => 399, 2 => 499] as $revision => $amount) {
        $draft = $service->createDraft($actor, [
            'offer_key' => 'credits-retire', 'revision' => $revision, 'environment' => 'sandbox',
            'kind' => 'topup', 'name' => 'Retire credits', 'duration_months' => null,
            'credits' => 10, 'currency' => 'USD', 'amount_minor' => $amount,
            'terms_version' => 'v1', 'stripe_product_id' => 'prod_'.$revision,
            'stripe_price_id' => 'price_'.$revision,
        ], 'New revision');
        $gateway->shouldReceive('price')->with('price_'.$revision)->once()->andReturn([
            'id' => 'price_'.$revision, 'active' => true, 'currency' => 'usd',
            'unit_amount' => $amount, 'product' => 'prod_'.$revision,
            'type' => 'one_time', 'recurring' => null,
        ]);
        $service->verifyAndPublish($actor, $draft, 'Published', $gateway);
    }

    CurrencyOfferPricing::retireCurrency($actor, 'credits-retire', 'USD');
    expect(BillingPlanPrice::query()->where('offer_key', 'credits-retire')->whereNull('retired_at')->count())->toBe(0);
    expect(app(StripeCheckoutService::class)->catalog()['topUps'])->toBe([]);
});


test('saving an existing unpublished offer without changing its amount synchronizes it', function (): void {
    config(['stripe_billing.environment' => 'sandbox', 'stripe_billing.secret_key' => 'sk_test_fake']);
    Permission::findOrCreate('manage_subscription_products', 'web');
    $actor = User::factory()->create(['is_active' => true]);
    $actor->givePermissionTo('manage_subscription_products');
    $legacy = app(StripeOfferCatalogService::class)->createDraft($actor, [
        'offer_key' => 'legacy-credits', 'revision' => 1, 'environment' => 'sandbox',
        'kind' => 'topup', 'name' => 'Legacy Credits', 'duration_months' => null,
        'credits' => 100, 'currency' => 'EUR', 'amount_minor' => 3000, 'terms_version' => 'v1',
    ], 'Legacy offer');
    $gateway = Mockery::mock(StripeBillingGateway::class);
    $gateway->shouldReceive('provisionAdminOfferPrice')->once()->andReturn([
        'id' => 'price_legacy', 'product' => 'prod_legacy', 'active' => true, 'livemode' => false,
        'currency' => 'eur', 'unit_amount' => 3000, 'type' => 'one_time', 'recurring' => null,
    ]);
    app()->instance(StripeBillingGateway::class, $gateway);

    expect(CurrencyOfferPricing::fieldValues('legacy-credits')['price_eur'])->toBe('30.00');
    CurrencyOfferPricing::save($actor, 'legacy-credits', 'topup', 'Legacy Credits', 100, null, null, ['price_eur' => '30.00']);
    expect($legacy->fresh()->checkoutEligible())->toBeTrue()
        ->and(CurrencyOfferPricing::display('legacy-credits', 'EUR'))->toBe('30.00 EUR')
        ->and(BillingPlanPrice::query()->count())->toBe(1);
});

test('a Stripe failure rolls back the entire price save and preserves old prices', function (): void {
    config(['stripe_billing.environment' => 'sandbox', 'stripe_billing.secret_key' => 'sk_test_fake']);
    Permission::findOrCreate('manage_subscription_products', 'web');
    $actor = User::factory()->create(['is_active' => true]);
    $actor->givePermissionTo('manage_subscription_products');
    $catalog = app(StripeOfferCatalogService::class);
    $gateway = Mockery::mock(StripeBillingGateway::class);
    $existing = $catalog->createDraft($actor, [
        'offer_key' => 'credits-failure', 'revision' => 1, 'environment' => 'sandbox',
        'kind' => 'topup', 'name' => 'Credits', 'duration_months' => null,
        'credits' => 100, 'currency' => 'USD', 'amount_minor' => 2499,
        'terms_version' => 'v1', 'stripe_product_id' => 'prod_old', 'stripe_price_id' => 'price_old',
    ], 'Old price');
    $gateway->shouldReceive('price')->with('price_old')->once()->andReturn([
        'id' => 'price_old', 'product' => 'prod_old', 'active' => true, 'currency' => 'usd',
        'unit_amount' => 2499, 'type' => 'one_time', 'recurring' => null,
    ]);
    $catalog->verifyAndPublish($actor, $existing, 'Old price', $gateway);
    $gateway->shouldReceive('provisionAdminOfferPrice')->once()->with(Mockery::on(fn ($offer) => $offer->currency === 'EUR'))->andReturn([
        'id' => 'price_eur', 'product' => 'prod_eur', 'active' => true, 'livemode' => false,
        'currency' => 'eur', 'unit_amount' => 3000, 'type' => 'one_time', 'recurring' => null,
    ]);
    $gateway->shouldReceive('provisionAdminOfferPrice')->once()->with(Mockery::on(fn ($offer) => $offer->currency === 'USD'))
        ->andThrow(new RuntimeException('Simulated Stripe failure'));
    app()->instance(StripeBillingGateway::class, $gateway);
    expect(fn () => CurrencyOfferPricing::save($actor, 'credits-failure', 'topup', 'Credits', 100, null, null, [
        'price_eur' => '30.00', 'price_usd' => '29.99',
    ]))->toThrow(ValidationException::class);
    expect(BillingPlanPrice::query()->count())->toBe(1)
        ->and($existing->fresh()->checkoutEligible())->toBeTrue()
        ->and(CurrencyOfferPricing::display('credits-failure', 'USD'))->toBe('24.99 USD');
});
