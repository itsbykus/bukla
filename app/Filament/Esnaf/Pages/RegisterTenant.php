<?php

namespace App\Filament\Esnaf\Pages;

use App\Audit\AuditLogger;
use App\Enums\MembershipRole;
use App\Enums\Profession;
use App\Models\Tenant;
use App\Tenancy\SlugGenerator;
use App\Tenancy\TenantDefaults;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Tenancy\RegisterTenant as BaseRegisterTenant;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegisterTenant extends BaseRegisterTenant
{
    public static function getLabel(): string
    {
        return __('tenants.register.title');
    }

    public function mount(): void
    {
        $this->abortIfSuspended();

        parent::mount();
    }

    public function register(): void
    {
        $this->abortIfSuspended();

        parent::register();
    }

    /** A suspended owner may not sidestep the suspension by opening a new business. */
    private function abortIfSuspended(): void
    {
        abort_if(auth()->user()?->hasSuspendedTenant(), 403, __('tenants.suspended_notice'));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label(__('tenants.fields.name'))
                ->required()
                ->maxLength(120)
                ->live(onBlur: true)
                ->afterStateUpdated(function (?string $state, Get $get, Set $set) {
                    if (blank($get('slug')) && filled($state)) {
                        $set('slug', app(SlugGenerator::class)->unique($state));
                    }
                }),
            Select::make('profession')
                ->label(__('tenants.fields.profession'))
                ->options(collect(Profession::cases())->mapWithKeys(
                    fn (Profession $p) => [$p->value => __("tenants.professions.{$p->value}")]
                ))
                ->required(),
            TextInput::make('slug')
                ->label(__('tenants.fields.slug'))
                ->helperText(__('tenants.fields.slug_help'))
                ->required()
                ->minLength(3)
                ->maxLength(40)
                ->regex(SlugGenerator::PATTERN)
                ->notIn(SlugGenerator::RESERVED)
                ->unique(Tenant::class, 'slug'),
        ]);
    }

    protected function getRedirectUrl(): ?string
    {
        return SetupWizard::getUrl(tenant: $this->tenant);
    }

    protected function handleRegistration(array $data): Model
    {
        try {
            // Own savepoint: a failed INSERT must not poison the surrounding transaction.
            $tenant = DB::transaction(fn () => Tenant::create([
                'name' => $data['name'],
                'profession' => $data['profession'],
                'slug' => $data['slug'],
                'locale' => auth()->user()->preferredLocale(),
            ]));
        } catch (UniqueConstraintViolationException) {
            // Someone took the slug between validation and insert.
            throw ValidationException::withMessages([
                'data.slug' => __('validation.unique', ['attribute' => __('tenants.fields.slug')]),
            ]);
        }

        $tenant->users()->attach(auth()->user(), ['role' => MembershipRole::Owner->value]);
        app(TenantDefaults::class)->apply($tenant, auth()->user());
        app(AuditLogger::class)->log('tenant.registered', $tenant);

        return $tenant;
    }
}
