<?php

use App\Models\SubscriptionAuditLog;
use App\Models\User;
use App\Services\Subscriptions\StripeBillingGateway;
use App\Services\Subscriptions\StripeOfferCatalogService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function offerAttributes(): array
{
    return ['offer_key' => 'standard', 'revision' => 1, 'environment' => 'sandbox',
        'kind' => 'subscription', 'name' => 'Standard', 'duration_months' => 3,
        'credits' => 30, 'currency' => 'USD', 'amount_minor' => 2900,
        'terms_version' => 'v1', 'stripe_product_id' => 'prod_123', 'stripe_price_id' => 'price_123'];
}

function offerActor(): User
{
    Permission::findOrCreate('manage_subscription_products', 'web');
    $actor = User::factory()->create(['is_active' => true]);
    $actor->givePermissionTo('manage_subscription_products');

    return $actor;
}

test('draft creation is local and authorized without a configured Stripe client', function () {
    $actor = offerActor();
    $offer = app(StripeOfferCatalogService::class)->createDraft($actor, offerAttributes(), 'New catalog revision');
    expect($offer->published_at)->toBeNull()
        ->and($offer->offer_snapshot['credits'])->toBe(30)
        ->and($offer->checkoutEligible())->toBeFalse();
    expect(SubscriptionAuditLog::query()->where('subject_id', $offer->id)->where('action', 'create_stripe_offer_draft')->exists())->toBeTrue();
});

test('unprivileged users cannot create, publish, or retire offers', function () {
    $actor = offerActor();
    $offer = app(StripeOfferCatalogService::class)->createDraft($actor, offerAttributes(), 'Draft');
    $other = User::factory()->create(['is_active' => true]);
    $service = app(StripeOfferCatalogService::class);
    expect(fn () => $service->createDraft($other, offerAttributes(), 'Unauthorized'))->toThrow(AuthorizationException::class);
    expect(fn () => $service->verifyAndPublish($other, $offer, 'Unauthorized', Mockery::mock(StripeBillingGateway::class)))->toThrow(AuthorizationException::class);
    expect(fn () => $service->retire($other, $offer, 'Unauthorized'))->toThrow(AuthorizationException::class);
});

test('publishing requires exact Stripe metadata and freezes the snapshot', function () {
    $actor = offerActor();
    $service = app(StripeOfferCatalogService::class);
    $offer = $service->createDraft($actor, offerAttributes(), 'Draft');
    $gateway = Mockery::mock(StripeBillingGateway::class);
    $valid = ['id' => 'price_123', 'active' => true, 'currency' => 'usd', 'unit_amount' => 2900,
        'product' => 'prod_123', 'type' => 'recurring', 'recurring' => ['interval' => 'month', 'interval_count' => 3]];
    $gateway->shouldReceive('price')->once()->andReturn([...$valid, 'unit_amount' => 2901]);
    expect(fn () => $service->verifyAndPublish($actor, $offer, 'Review', $gateway))->toThrow(ValidationException::class);
    expect($offer->fresh()->published_at)->toBeNull();
    $gateway->shouldReceive('price')->once()->andReturn($valid);
    $published = $service->verifyAndPublish($actor, $offer, 'Verified against Stripe', $gateway);
    expect($published->checkoutEligible())->toBeTrue();
    expect(fn () => $published->update(['credits' => 999]))->toThrow(LogicException::class);
    expect(fn () => $published->delete())->toThrow(LogicException::class);
    $service->retire($actor, $published, 'Retired revision');
    expect($published->fresh()->checkoutEligible())->toBeFalse();
    expect(fn () => $published->fresh()->update(['retired_at' => null]))->toThrow(LogicException::class);
    expect(SubscriptionAuditLog::query()->where('subject_id', $offer->id)->count())->toBe(3);
});

test('topups must match Stripe one-time prices and subscriptions require a term', function () {
    $actor = offerActor();
    $service = app(StripeOfferCatalogService::class);
    expect(fn () => $service->createDraft($actor, [...offerAttributes(), 'duration_months' => null], 'Invalid'))->toThrow(ValidationException::class);
    $topup = $service->createDraft($actor, [...offerAttributes(), 'offer_key' => 'refill', 'kind' => 'topup', 'duration_months' => null], 'Top-up');
    $gateway = Mockery::mock(StripeBillingGateway::class);
    $gateway->shouldReceive('price')->once()->andReturn(['id' => 'price_123', 'active' => true, 'currency' => 'usd', 'unit_amount' => 2900,
        'product' => 'prod_123', 'type' => 'one_time', 'recurring' => null]);
    expect($service->verifyAndPublish($actor, $topup, 'Verified', $gateway)->checkoutEligible())->toBeTrue();
});


test('admin publication verifies Stripe mode and amount before linking identifiers', function (): void {
    config(['stripe_billing.environment' => 'sandbox', 'stripe_billing.secret_key' => 'sk_test_fake']);
    $actor = offerActor();
    $service = app(StripeOfferCatalogService::class);
    $offer = $service->createDraft($actor, [...offerAttributes(), 'stripe_price_id' => null, 'stripe_product_id' => null], 'Draft');
    $gateway = Mockery::mock(StripeBillingGateway::class);
    $valid = ['id' => 'price_admin', 'product' => 'prod_admin', 'active' => true, 'livemode' => false,
        'currency' => 'usd', 'unit_amount' => 2900, 'type' => 'recurring',
        'recurring' => ['interval' => 'month', 'interval_count' => 3]];
    $gateway->shouldReceive('provisionAdminOfferPrice')->once()->andReturn([...$valid, 'livemode' => true]);
    expect(fn () => $service->publishAdminDraft($actor, $offer, 'Publish', $gateway))->toThrow(ValidationException::class);
    $gateway->shouldReceive('provisionAdminOfferPrice')->once()->andReturn([...$valid, 'unit_amount' => 2901]);
    expect(fn () => $service->publishAdminDraft($actor, $offer, 'Publish', $gateway))->toThrow(ValidationException::class);
    expect($offer->fresh()->stripe_price_id)->toBeNull()->and($offer->fresh()->published_at)->toBeNull();

    $other = User::factory()->create(['is_active' => true]);
    expect(fn () => $service->publishAdminDraft($other, $offer, 'Unauthorized', $gateway))->toThrow(AuthorizationException::class);
    $gateway->shouldReceive('provisionAdminOfferPrice')->once()->andReturn($valid);
    $published = $service->publishAdminDraft($actor, $offer, 'Publish', $gateway);
    expect($published->stripe_price_id)->toBe('price_admin')
        ->and($published->stripe_product_id)->toBe('prod_admin')
        ->and($published->offer_snapshot['stripe_price_id'])->toBe('price_admin')
        ->and($published->checkoutEligible())->toBeTrue();
    expect(fn () => $service->publishAdminDraft($actor, $published, 'Publish twice', $gateway))->toThrow(ValidationException::class);
});

test('admin gateway creates and recovers Stripe prices using immutable currency amounts and idempotency', function (string $kind, string $currency, int $amount, ?int $months): void {
    config(['stripe_billing.environment' => 'sandbox', 'stripe_billing.secret_key' => 'sk_test_fake']);
    $offer = app(StripeOfferCatalogService::class)->createDraft(offerActor(), [
        ...offerAttributes(), 'kind' => $kind, 'currency' => $currency, 'amount_minor' => $amount,
        'duration_months' => $months, 'stripe_price_id' => null, 'stripe_product_id' => null,
    ], 'Draft');
    $prices = Mockery::mock(\Stripe\Service\PriceService::class);
    $client = new class($prices) extends \Stripe\StripeClient
    {
        public function __construct(private $prices) {}

        public function getService($name)
        {
            return $this->prices;
        }
    };
    $gateway = new class($client) extends StripeBillingGateway
    {
        public function __construct(private \Stripe\StripeClient $stripe) {}

        protected function client(): \Stripe\StripeClient
        {
            return $this->stripe;
        }
    };
    $remote = null;
    $lookup = null;
    $prices->shouldReceive('all')->once()->andReturn(\Stripe\Collection::constructFrom(['object' => 'list', 'data' => []]));
    $prices->shouldReceive('create')->once()->andReturnUsing(function ($params, $opts) use ($offer, &$remote, &$lookup): \Stripe\Price {
        expect($params['currency'])->toBe(strtolower($offer->currency))
            ->and($params['unit_amount'])->toBe($offer->amount_minor)
            ->and($params['product_data']['name'])->toBe($offer->name)
            ->and($opts['idempotency_key'])->toBe($params['lookup_key']);
        expect($params['recurring'] ?? null)->toBe($offer->kind === 'subscription'
            ? ['interval' => 'month', 'interval_count' => $offer->duration_months] : null);
        $lookup = $params['lookup_key'];
        $remote = ['object' => 'price', 'id' => 'price_new', 'product' => 'prod_new', 'metadata' => $params['metadata']];
        return \Stripe\Price::constructFrom($remote);
    });
    expect($gateway->provisionAdminOfferPrice($offer)['id'])->toBe('price_new');
    $prices->shouldReceive('all')->once()->with(['lookup_keys' => [$lookup], 'limit' => 2])
        ->andReturn(\Stripe\Collection::constructFrom(['object' => 'list', 'data' => [$remote]]));
    expect($gateway->provisionAdminOfferPrice($offer)['id'])->toBe('price_new');
    config(['stripe_billing.secret_key' => 'sk_live_fake']);
    expect(fn () => $gateway->provisionAdminOfferPrice($offer))->toThrow(RuntimeException::class);
})->with([['subscription', 'EUR', 2499, 3], ['topup', 'USD', 999, null]]);
