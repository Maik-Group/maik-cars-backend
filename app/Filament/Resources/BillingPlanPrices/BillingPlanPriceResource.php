<?php

namespace App\Filament\Resources\BillingPlanPrices;

use App\Filament\Resources\BillingPlanPrices\Pages\CreateBillingPlanPrice;
use App\Filament\Resources\BillingPlanPrices\Pages\ListBillingPlanPrices;
use App\Filament\Support\CurrencyOfferPricing;
use App\Models\BillingPlanPrice;
use App\Services\Subscriptions\StripeOfferCatalogService;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class BillingPlanPriceResource extends Resource
{
    protected static ?string $model = BillingPlanPrice::class;

    protected static ?string $slug = 'credit-packages';

    protected static ?string $navigationLabel = 'Credit Packages';

    protected static ?string $modelLabel = 'Credit Package';

    protected static ?string $pluralModelLabel = 'Credit Packages';

    protected static string|\UnitEnum|null $navigationGroup = 'Subscription';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-circle-stack';

    public static function getEloquentQuery(): Builder
    {
        // One row per package, not one row per currency or historical revision.
        return parent::getEloquentQuery()->where('kind', 'topup')
            ->where('environment', config('stripe_billing.environment'))
            ->whereNull('billing_plan_prices.retired_at')
            ->whereRaw('billing_plan_prices.id = (
                SELECT b2.id FROM billing_plan_prices AS b2
                WHERE b2.environment = billing_plan_prices.environment
                AND b2.offer_key = billing_plan_prices.offer_key
                AND b2.kind = billing_plan_prices.kind
                AND b2.retired_at IS NULL
                ORDER BY b2.revision DESC, b2.id DESC LIMIT 1
            )');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('manage_subscription_products') === true;
    }

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components(static::packageFields());
    }

    private static function packageFields(?BillingPlanPrice $record = null): array
    {
        $prices = $record ? CurrencyOfferPricing::fieldValues($record->offer_key) : [];

        return [
            Section::make('Credit package')
                ->columns(2)->schema([
                    TextInput::make('name')->label('Package name')->required()->maxLength(255),
                    ...($record === null ? [
                        TextInput::make('offer_key')->label('Package code')->required()->alphaDash()->maxLength(100),
                    ] : []),
                    TextInput::make('credits')->label('Number of credits')->numeric()->integer()->minValue(1)->required(),
                ]),
            CurrencyOfferPricing::section(
                isset($prices['price_eur']),
                isset($prices['price_usd']),
            ),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Package')->searchable(),
            TextColumn::make('credits')->label('Credits')->numeric()->sortable(),
            TextColumn::make('price_eur')->label('EUR price')
                ->state(fn (BillingPlanPrice $record): string => CurrencyOfferPricing::display($record->offer_key, 'EUR')),
            TextColumn::make('price_usd')->label('USD price')
                ->state(fn (BillingPlanPrice $record): string => CurrencyOfferPricing::display($record->offer_key, 'USD')),
        ])->defaultSort('created_at', 'desc')->recordActions([
            Action::make('editPackage')
                ->label('Edit')
                ->icon('heroicon-o-pencil-square')
                ->authorize(fn (): bool => static::canViewAny() && auth()->user()->is_active)
                ->modalHeading('Edit credit package')
                ->modalSubmitActionLabel('Save changes')
                ->schema(fn (?BillingPlanPrice $record): array => static::packageFields($record))
                ->fillForm(fn (BillingPlanPrice $record): array => [
                    ...$record->only(['name', 'credits']),
                    ...CurrencyOfferPricing::fieldValues($record->offer_key),
                ])
                ->action(function (BillingPlanPrice $record, array $data, Action $action): void {
                    $prices = CurrencyOfferPricing::fieldValues($record->offer_key);
                    Validator::make($data, [
                        'name' => ['required', 'string', 'max:255'],
                        'credits' => ['required', 'integer', 'min:1'],
                        'price_eur' => [Rule::requiredIf(isset($prices['price_eur'])), 'required_without:price_usd', 'nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999'],
                        'price_usd' => [Rule::requiredIf(isset($prices['price_usd'])), 'required_without:price_eur', 'nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999'],
                    ])->validate();

                    CurrencyOfferPricing::save(
                        auth()->user(), $record->offer_key, 'topup', $data['name'],
                        (int) $data['credits'], null, null, $data, $record->terms_version
                    );

                    $action->success();
                })
                ->successNotificationTitle('Credit package updated'),
            Action::make('deletePackage')
                ->label('Delete')
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading('Delete credit package?')
                ->modalDescription('This removes the package and all its prices from the catalog. Existing purchases and credits are preserved.')
                ->action(fn (BillingPlanPrice $record) => app(StripeOfferCatalogService::class)->deleteCreditPackage(
                    auth()->user(), $record->offer_key, 'Deleted credit package from admin'
                ))
                ->successNotificationTitle('Credit package deleted'),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListBillingPlanPrices::route('/'), 'create' => CreateBillingPlanPrice::route('/create')];
    }
}
