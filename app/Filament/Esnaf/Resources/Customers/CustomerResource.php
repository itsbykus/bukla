<?php

namespace App\Filament\Esnaf\Resources\Customers;

use App\Filament\Esnaf\Resources\Customers\Pages\EditCustomer;
use App\Filament\Esnaf\Resources\Customers\Pages\ListCustomers;
use App\Filament\Esnaf\Resources\Customers\RelationManagers\AppointmentsRelationManager;
use App\Filament\Esnaf\Resources\Customers\RelationManagers\MessagesRelationManager;
use App\Filament\Esnaf\Resources\Customers\RelationManagers\NotesRelationManager;
use App\Filament\Esnaf\Resources\Customers\RelationManagers\PackagesRelationManager;
use App\Filament\Esnaf\Resources\Customers\Schemas\CustomerForm;
use App\Filament\Esnaf\Resources\Customers\Tables\CustomersTable;
use App\Models\Customer;
use App\Panel\Visibility;
use App\Support\Terminology;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Customers come from bookings (identified by phone). "Müşteri / Danışan" by profession. */
class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?int $navigationSort = 40;

    public static function getModelLabel(): string
    {
        return self::term('customer');
    }

    public static function getPluralModelLabel(): string
    {
        return self::term('customers');
    }

    public static function form(Schema $schema): Schema
    {
        return CustomerForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CustomersTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [AppointmentsRelationManager::class, NotesRelationManager::class, PackagesRelationManager::class, MessagesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustomers::route('/'),
            'edit' => EditCustomer::route('/{record}/edit'),
        ];
    }

    private static function term(string $term): string
    {
        $tenant = Filament::getTenant();

        return $tenant ? Terminology::for($tenant->profession)->get($term) : __("customers.{$term}");
    }

    /** Staff see only their own (spec §5); the owner sees everything. */
    public static function getEloquentQuery(): Builder
    {
        return Visibility::customers(parent::getEloquentQuery());
    }
}
