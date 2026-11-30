<?php

namespace App\Filament\Support;

use App\Models\BillingPlanPrice;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Subscriptions\StripeBillingGateway;
use App\Services\Subscriptions\StripeOfferCatalogService;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CurrencyOfferPricing
{
    public static function section(bool $requireEur = false, bool $requireUsd = false): Section
    {
        return Section::make('Prices · EUR and USD')
            ->columns(2)->schema([
                TextInput::make('price_eur')->label('Price (EUR €)')->numeric()->step(0.01)->minValue(0.01)->required($requireEur),
                TextInput::make('price_usd')->label('Price (USD $)')->numeric()->step(0.01)->minValue(0.01)->required($requireUsd),
            ]);
    }

    public static function latest(string $key, string $currency): ?BillingPlanPrice
    {
        return BillingPlanPrice::query()->where('environment', config('stripe_billing.environment'))
            ->where('offer_key', $key)->where('currency', $currency)
            ->whereNull('retired_at')->orderByDesc('revision')->first();
    }

    public static function fieldValues(string $key): array
    {
        $result = [];
        foreach (['EUR' => 'eur', 'USD' => 'usd'] as $currency => $suffix) {
            $offer = self::latest($key, $currency);
            $result['price_'.$suffix] = $offer ? number_format($offer->amount_minor / 100, 2, '.', '') : null;
        }

        return $result;
    }

    public static function display(string $key, string $currency): string
    {
        $published = BillingPlanPrice::query()->where('environment', config('stripe_billing.environment'))
            ->where('offer_key', $key)->where('currency', $currency)
            ->whereNull('retired_at')->whereNotNull('published_at')
            ->orderByDesc('revision')->first();
        return $published ? number_format($published->amount_minor / 100, 2).' '.$currency : '—';
    }

    public static function save(
        User $actor,
        string $key,
        string $kind,
        string $name,
        int $credits,
        ?int $months,
        ?SubscriptionPlan $plan,
        array $data,
        string $defaultTermsVersion = 'admin-v1',
    ): void {
        $rules = [];
        foreach (['eur', 'usd'] as $suffix) {
            $rules['price_'.$suffix] = ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999'];
            $rules['stripe_product_id_'.$suffix] = ['prohibited'];
            $rules['stripe_price_id_'.$suffix] = ['prohibited'];
        }
        Validator::make($data, $rules)->validate();

        $catalog = app(StripeOfferCatalogService::class);
        $gateway = app(StripeBillingGateway::class);

        DB::transaction(function () use ($actor, $key, $kind, $name, $credits, $months, $plan, $data, $defaultTermsVersion, $catalog, $gateway): void {
            foreach (['EUR' => 'eur', 'USD' => 'usd'] as $currency => $suffix) {
                $value = $data['price_'.$suffix] ?? null;
                if ($value === null || $value === '') {
                    continue;
                }
                $minor = (int) round((float) $value * 100);
                $latest = self::latest($key, $currency);
                if ($latest
                    && $latest->amount_minor === $minor
                    && $latest->name === $name
                    && (int) $latest->credits === $credits
                    && $latest->kind === $kind
                    && $latest->duration_months === $months
                    && ($latest->subscription_plan_id === $plan?->getKey())) {
                    if (! $latest->checkoutEligible()) {
                        self::synchronize($catalog, $gateway, $actor, $latest, $suffix);
                    }

                    continue;
                }
                $revision = (int) BillingPlanPrice::query()
                    ->where('environment', config('stripe_billing.environment'))
                    ->where('offer_key', $key)->max('revision') + 1;
                $offer = $catalog->createDraft($actor, [
                    'offer_key' => $key,
                    'revision' => $revision,
                    'environment' => (string) config('stripe_billing.environment'),
                    'kind' => $kind,
                    'subscription_plan_id' => $plan?->getKey(),
                    'name' => $name,
                    'duration_months' => $months,
                    'credits' => $credits,
                    'currency' => $currency,
                    'amount_minor' => $minor,
                    'terms_version' => $latest?->terms_version ?? $defaultTermsVersion,
                ], 'Updated '.$currency.' price from admin');
                self::synchronize($catalog, $gateway, $actor, $offer, $suffix);
            }
        });
    }

    public static function retireCurrency(User $actor, string $key, string $currency): void
    {
        DB::transaction(function () use ($actor, $key, $currency): void {
            $published = BillingPlanPrice::query()
                ->where('environment', config('stripe_billing.environment'))
                ->where('offer_key', $key)->where('kind', 'topup')
                ->where('currency', $currency)->whereNotNull('published_at')
                ->whereNull('retired_at')->orderByDesc('revision')->get();
            foreach ($published as $offer) {
                app(StripeOfferCatalogService::class)->retire(
                    $actor, $offer, 'Retired '.$currency.' credit package from admin'
                );
            }
        });
    }

    private static function synchronize(
        StripeOfferCatalogService $catalog,
        StripeBillingGateway $gateway,
        User $actor,
        BillingPlanPrice $offer,
        string $suffix,
    ): void {
        try {
            $catalog->publishAdminDraft($actor, $offer, 'Saved '.$offer->currency.' price from admin', $gateway);
        } catch (ValidationException | \Stripe\Exception\ApiErrorException | \RuntimeException $exception) {
            report($exception);

            throw ValidationException::withMessages([
                'price_'.$suffix => 'Stripe could not synchronize the '.$offer->currency.' price. Your changes were not saved. Please retry or contact support.',
            ]);
        }
    }
}
