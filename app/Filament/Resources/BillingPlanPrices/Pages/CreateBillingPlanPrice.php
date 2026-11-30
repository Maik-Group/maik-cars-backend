<?php

namespace App\Filament\Resources\BillingPlanPrices\Pages;

use App\Filament\Resources\BillingPlanPrices\BillingPlanPriceResource;
use App\Filament\Support\CurrencyOfferPricing;
use App\Models\BillingPlanPrice;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class CreateBillingPlanPrice extends CreateRecord
{
    protected static string $resource = BillingPlanPriceResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        Validator::make($data, [
            'offer_key' => ['required', 'alpha_dash', 'max:100', Rule::unique('billing_plan_prices', 'offer_key')
                ->where('environment', config('stripe_billing.environment'))
                ->where(fn ($query) => $query->whereNull('retired_at')->orWhere('kind', '!=', 'topup'))],
            'price_eur' => ['required_without:price_usd', 'nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999'],
            'price_usd' => ['required_without:price_eur', 'nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999'],
        ])->validate();

        return DB::transaction(function () use ($data): BillingPlanPrice {
            CurrencyOfferPricing::save(
                auth()->user(), $data['offer_key'], 'topup', $data['name'],
                (int) $data['credits'], null, null, $data, 'v1'
            );

            return CurrencyOfferPricing::latest($data['offer_key'], 'USD')
                ?? CurrencyOfferPricing::latest($data['offer_key'], 'EUR')
                ?? throw new \LogicException('No credit package was created.');
        });
    }
}
