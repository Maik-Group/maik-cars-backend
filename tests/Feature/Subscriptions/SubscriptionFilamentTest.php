<?php

use App\Filament\Pages\SubscriptionDiagnostics;
use App\Filament\Resources\BillingAgreements\BillingAgreementResource;
use App\Filament\Resources\BillingPlanPrices\BillingPlanPriceResource;
use App\Filament\Resources\BillingPlanPrices\Pages\CreateBillingPlanPrice;
use App\Filament\Resources\BillingPlanPrices\Pages\ListBillingPlanPrices;
use App\Filament\Resources\SubscriptionAuditLogs\SubscriptionAuditLogResource;
use App\Filament\Resources\SubscriptionEntitlements\SubscriptionEntitlementResource;
use App\Filament\Resources\SubscriptionPlans\Schemas\SubscriptionPlanForm;
use App\Filament\Resources\SubscriptionPlans\SubscriptionPlanResource;
use App\Models\BillingAgreement;
use App\Models\BillingPlanPrice;
use App\Models\SubscriptionAuditLog;
use App\Models\PlanStoreProduct;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Subscriptions\StripeBillingGateway;
use App\Services\Subscriptions\StripeCheckoutService;
use App\Services\Subscriptions\StripeOfferCatalogService;
use App\Services\Subscriptions\SubscriptionCatalogService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

test('legacy subscription management screens are unavailable to every role', function (string $role): void {
    $user = User::factory()->create();
    $user->assignRole($role);
    $this->actingAs($user);
    foreach ([SubscriptionEntitlementResource::getUrl('index'), BillingAgreementResource::getUrl('index'), SubscriptionAuditLogResource::getUrl('index'), SubscriptionDiagnostics::getUrl()] as $url) {
        $this->get($url)->assertForbidden();
    }
})->with(['super_admin', 'admin', 'content_manager', 'app_user']);

test('the remaining plan page is available only to permitted administrators', function (string $role, bool $allowed): void {
    $user = User::factory()->create();
    $user->assignRole($role);
    $this->actingAs($user);

    $response = $this->get(SubscriptionPlanResource::getUrl('index'));
    $allowed ? $response->assertOk() : $response->assertForbidden();
})->with([['super_admin', true], ['admin', true], ['content_manager', false], ['app_user', false]]);

test('credit package page presents the simplified catalog', function (): void {
    $actor = User::factory()->create();
    $actor->assignRole('super_admin');
    $this->actingAs($actor);

    $this->get(BillingPlanPriceResource::getUrl('index'))->assertOk()->assertSee('Credit Packages');
    $this->get(BillingPlanPriceResource::getUrl('create'))->assertOk()->assertSee('Number of credits')->assertSee('Price (EUR')->assertSee('Price (USD')->assertDontSee('Stripe Product ID')->assertDontSee('Stripe Price ID');
});

test('credit package creation stores the display price as minor units and uses a one-time offer', function (): void {
    $actor = User::factory()->create();
    $actor->assignRole('super_admin');
    $this->actingAs($actor);

    config()->set('stripe_billing.environment', 'sandbox');
    $gateway = Mockery::mock(\App\Services\Subscriptions\StripeBillingGateway::class);
    $gateway->shouldReceive('provisionAdminOfferPrice')->twice()->andReturnUsing(function ($offer): array {
        $currency = strtolower($offer->currency);
        return ['id' => 'price_'.$currency, 'product' => 'prod_'.$currency, 'active' => true,
            'currency' => $currency, 'unit_amount' => $offer->amount_minor, 'livemode' => false,
            'type' => 'one_time', 'recurring' => null];
    });
    app()->instance(\App\Services\Subscriptions\StripeBillingGateway::class, $gateway);
    Livewire::test(CreateBillingPlanPrice::class)
        ->fillForm([
            'name' => '50 Credits', 'offer_key' => 'credits-50', 'credits' => 50,
            'price_eur' => '12.50', 'price_usd' => '13.99',
        ])->call('create')->assertHasNoFormErrors();

    $this->assertDatabaseHas('billing_plan_prices', [
        'offer_key' => 'credits-50', 'kind' => 'topup', 'credits' => 50,
        'amount_minor' => 1250, 'currency' => 'EUR', 'terms_version' => 'v1', 'stripe_price_id' => 'price_eur',
    ]);
    $this->assertDatabaseHas('billing_plan_prices', [
        'offer_key' => 'credits-50', 'kind' => 'topup', 'credits' => 50,
        'amount_minor' => 1399, 'currency' => 'USD', 'terms_version' => 'v1', 'stripe_price_id' => 'price_usd',
    ]);
});


test('credit package edit preloads both prices and publishes new revisions without changing history', function (): void {
    config(['stripe_billing.environment' => 'sandbox', 'stripe_billing.secret_key' => 'sk_test_fake']);
    $actor = User::factory()->create(['is_active' => true]);
    $actor->assignRole('super_admin');
    $this->actingAs($actor);
    $gateway = Mockery::mock(StripeBillingGateway::class);
    $gateway->shouldReceive('provisionAdminOfferPrice')->times(4)->andReturnUsing(function (BillingPlanPrice $offer): array {
        return [
            'id' => 'price_edit_'.$offer->revision, 'product' => 'prod_edit_'.$offer->revision,
            'active' => true, 'currency' => strtolower($offer->currency),
            'unit_amount' => $offer->amount_minor, 'livemode' => false, 'type' => 'one_time', 'recurring' => null,
        ];
    });
    app()->instance(StripeBillingGateway::class, $gateway);
    Livewire::test(CreateBillingPlanPrice::class)
        ->fillForm(['name' => '10 Credits', 'offer_key' => 'credits-edit', 'credits' => 10,
            'price_eur' => '4.50', 'price_usd' => '4.99'])
        ->call('create')->assertHasNoFormErrors();

    $originals = BillingPlanPrice::query()->where('offer_key', 'credits-edit')->orderBy('revision')->get();
    $record = $originals->last();
    Livewire::test(ListBillingPlanPrices::class)
        ->assertTableActionExists('editPackage')
        ->mountTableAction('editPackage', $record)
        ->assertFormFieldDoesNotExist('offer_key')
        ->assertDontSee('Package code')
        ->assertTableActionDataSet(['name' => '10 Credits', 'credits' => 10,
            'price_eur' => '4.50', 'price_usd' => '4.99'])
        ->setTableActionData(['name' => '20 Credits', 'credits' => 20,
            'price_eur' => '', 'price_usd' => '6.99'])
        ->callMountedTableAction()->assertHasTableActionErrors(['price_eur' => 'required']);
    expect(BillingPlanPrice::query()->where('offer_key', 'credits-edit')->count())->toBe(2);

    Livewire::test(ListBillingPlanPrices::class)
        ->callTableAction('editPackage', $record, data: [
            'name' => '20 Credits', 'credits' => 20, 'price_eur' => '6.50', 'price_usd' => '6.99',
        ])->assertHasNoTableActionErrors();

    foreach ($originals as $original) {
        expect($original->fresh()->offer_snapshot)->toBe($original->offer_snapshot)
            ->and($original->fresh()->amount_minor)->toBe($original->amount_minor);
    }
    $offers = collect(app(StripeCheckoutService::class)->catalog()['topUps'])->keyBy('currency');
    expect($offers['EUR'])->toMatchArray(['name' => '20 Credits', 'credits' => 20, 'amountMinor' => 650])
        ->and($offers['USD'])->toMatchArray(['name' => '20 Credits', 'credits' => 20, 'amountMinor' => 699]);
    expect(BillingPlanPrice::query()->where('offer_key', 'credits-edit')->count())->toBe(4);
    $latest = BillingPlanPriceResource::getEloquentQuery()->sole();
    Livewire::test(ListBillingPlanPrices::class)
        ->assertCanSeeTableRecords([$latest])
        ->assertCanNotSeeTableRecords([$record]);
});

test('credit package list retains create, edit and delete and preserves history on deletion', function (): void {
    config(['stripe_billing.environment' => 'sandbox', 'stripe_billing.secret_key' => 'sk_test_fake']);
    $actor = User::factory()->create(['is_active' => true]);
    $actor->assignRole('super_admin');
    $this->actingAs($actor);
    $catalog = app(StripeOfferCatalogService::class);
    $gateway = Mockery::mock(StripeBillingGateway::class);
    $attributes = [
        'offer_key' => 'credits-remove', 'environment' => 'sandbox',
        'kind' => 'topup', 'name' => '100 Extra Credits', 'duration_months' => null,
        'credits' => 100, 'terms_version' => 'v1',
    ];
    $offers = collect();
    foreach ([1 => ['USD', 2499], 2 => ['EUR', 3000], 3 => ['USD', 2599]] as $revision => [$currency, $amount]) {
        $offer = $catalog->createDraft($actor, [
            ...$attributes, 'revision' => $revision, 'currency' => $currency, 'amount_minor' => $amount,
            'stripe_product_id' => 'prod_delete_'.$revision, 'stripe_price_id' => 'price_delete_'.$revision,
        ], 'Existing package');
        if ($revision < 3) {
            $gateway->shouldReceive('price')->once()->with('price_delete_'.$revision)->andReturn([
                'id' => 'price_delete_'.$revision, 'product' => 'prod_delete_'.$revision, 'active' => true,
                'currency' => strtolower($currency), 'unit_amount' => $amount, 'type' => 'one_time', 'recurring' => null,
            ]);
            $offer = $catalog->verifyAndPublish($actor, $offer, 'Existing price', $gateway);
        }
        $offers->push($offer);
    }
    $otherEnvironment = $catalog->createDraft($actor, [
        ...$attributes, 'revision' => 1, 'environment' => 'production', 'currency' => 'USD', 'amount_minor' => 2499,
    ], 'Other environment');
    $otherPackage = $catalog->createDraft($actor, [
        ...$attributes, 'offer_key' => 'credits-keep', 'revision' => 1, 'currency' => 'USD', 'amount_minor' => 999,
    ], 'Other package');

    $record = $offers->last();
    $snapshots = $offers->mapWithKeys(fn (BillingPlanPrice $offer) => [$offer->id => $offer->offer_snapshot]);
    expect(app(StripeCheckoutService::class)->catalog()['topUps'])->toHaveCount(2);
    Livewire::test(ListBillingPlanPrices::class)
        ->assertTableColumnDoesNotExist('package_status')
        ->assertTableActionDoesNotExist('editPrices')
        ->assertTableActionDoesNotExist('retireEur')
        ->assertTableActionDoesNotExist('retireUsd')
        ->assertCanSeeTableRecords([$record, $otherPackage])
        ->callTableAction('deletePackage', $record)
        ->assertCanNotSeeTableRecords([$record])
        ->assertCanSeeTableRecords([$otherPackage]);

    foreach ($offers as $offer) {
        expect($offer->fresh()->retired_at)->not->toBeNull()
            ->and($offer->fresh()->offer_snapshot)->toBe($snapshots[$offer->id])
            ->and($offer->fresh()->checkoutEligible())->toBeFalse();
    }
    expect($otherEnvironment->fresh()->retired_at)->toBeNull()
        ->and($otherPackage->fresh()->retired_at)->toBeNull()
        ->and(app(StripeCheckoutService::class)->catalog()['topUps'])->toBe([])
        ->and(SubscriptionAuditLog::query()->where('action', 'delete_credit_package')->count())->toBe(3);
    $other = User::factory()->create(['is_active' => true]);
    expect(fn () => $catalog->deleteCreditPackage($other, 'credits-keep', 'Unauthorized'))->toThrow(AuthorizationException::class);

    $gateway->shouldReceive('provisionAdminOfferPrice')->once()->andReturnUsing(fn (BillingPlanPrice $offer) => [
        'id' => 'price_recreated', 'product' => 'prod_recreated', 'active' => true, 'livemode' => false,
        'currency' => 'usd', 'unit_amount' => $offer->amount_minor, 'type' => 'one_time', 'recurring' => null,
    ]);
    app()->instance(StripeBillingGateway::class, $gateway);
    Livewire::test(CreateBillingPlanPrice::class)
        ->fillForm(['name' => '100 Extra Credits', 'offer_key' => 'credits-remove', 'credits' => 100, 'price_usd' => '29.99'])
        ->call('create')->assertHasNoFormErrors();
    $new = BillingPlanPrice::query()->where('environment', 'sandbox')->where('offer_key', 'credits-remove')->whereNull('retired_at')->sole();
    expect($new->revision)->toBe(4)->and($new->checkoutEligible())->toBeTrue()
        ->and($new->amount_minor)->toBe(2999);
});

test('hidden subscription fields keep valid defaults and preserve existing legacy values', function (): void {
    $form = SubscriptionPlanForm::attributesForSave([
        'key' => 'credit-plan', 'name' => 'Plan', 'duration_months' => 1, 'is_active' => true, 'sort_order' => 0,
    ], null);
    expect($form['tier_key'])->toBe('credit-plan')
        ->and($form['service_level'])->toBe(1)
        ->and($form['daily_allowance'])->toBeNull()
        ->and($form['features']['valuation'])->toBeTrue()
        ->and($form['is_visible'])->toBeTrue();

    $plan = SubscriptionPlan::factory()->make([
        'tier_key' => 'legacy', 'service_level' => 5, 'daily_allowance' => 9,
        'features' => ['valuation' => false], 'is_visible' => false,
    ]);
    $preserved = SubscriptionPlanForm::attributesForSave(['key' => 'credit-plan', 'is_active' => true], $plan);
    expect($preserved['tier_key'])->toBe('legacy')
        ->and($preserved['service_level'])->toBe(5)
        ->and($preserved['daily_allowance'])->toBe(9)
        ->and($preserved['features']['valuation'])->toBeFalse()
        ->and($preserved['is_visible'])->toBeFalse();
});

test('catalog changes validate durations, audit reasons and reject direct unauthorized service calls', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $catalog = app(SubscriptionCatalogService::class);
    $attributes = ['key' => 'standard-monthly', 'name' => 'Standard', 'tier_key' => 'standard', 'duration_months' => 1, 'service_level' => 1, 'daily_allowance' => 5, 'features' => ['valuation' => true], 'is_active' => false, 'is_visible' => false, 'sort_order' => 0];
    expect(fn () => $catalog->savePlan($admin, null, $attributes, 'Not permitted'))->toThrow(AuthorizationException::class);
    $superAdmin = User::factory()->create();
    $superAdmin->assignRole('super_admin');
    expect(fn () => $catalog->savePlan($superAdmin, null, [...$attributes, 'duration_months' => 2], 'Unsupported duration'))->toThrow(ValidationException::class);
    $plan = $catalog->savePlan($superAdmin, null, $attributes, 'Approved business configuration');
    expect($plan->revision)->toBe(1);
    $catalog->savePlan($superAdmin, $plan, [...$attributes, 'daily_allowance' => 8], 'Prospective revision');
    expect($plan->fresh()->revision)->toBe(2);
    $this->assertDatabaseCount('subscription_audit_logs', 2);
    $this->actingAs($superAdmin)->get(SubscriptionPlanResource::getUrl('edit', ['record' => $plan]))->assertOk()->assertSee('The plan credits are granted')->assertDontSee('Daily allowance')->assertSee('Credits included');
    $this->actingAs($admin)->get(SubscriptionPlanResource::getUrl('edit', ['record' => $plan]))->assertForbidden();
});

test('legacy billing agreement detail remains inaccessible without deleting billing records', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $recipient = User::factory()->create();
    $plan = SubscriptionPlan::factory()->create();
    $product = PlanStoreProduct::query()->create(['subscription_plan_id' => $plan->id, 'platform' => 'ios', 'environment' => 'production', 'product_id' => 'qa-monthly', 'plan_revision' => 1]);
    $agreement = BillingAgreement::query()->create(['user_id' => $recipient->id, 'plan_store_product_id' => $product->id, 'provider' => 'apple', 'environment' => 'production', 'identity_fingerprint' => hash('sha256', 'qa-original'), 'reference_fingerprint' => hash('sha256', 'qa-reference'), 'purchase_reference' => 'secret-store-reference', 'provider_state' => 'active', 'features' => ['valuation' => true], 'daily_allowance' => 5]);
    $this->actingAs($admin)->get(BillingAgreementResource::getUrl('view', ['record' => $agreement]))->assertForbidden();
    $this->assertDatabaseHas('billing_agreements', ['id' => $agreement->id]);
});
