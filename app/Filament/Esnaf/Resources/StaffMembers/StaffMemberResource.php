<?php

namespace App\Filament\Esnaf\Resources\StaffMembers;

use App\Filament\Esnaf\Resources\StaffMembers\Pages\CreateStaffMember;
use App\Filament\Esnaf\Resources\StaffMembers\Pages\EditStaffMember;
use App\Filament\Esnaf\Resources\StaffMembers\Pages\ListStaffMembers;
use App\Filament\Esnaf\Resources\StaffMembers\RelationManagers\TimeOffsRelationManager;
use App\Filament\Esnaf\Resources\StaffMembers\Schemas\StaffMemberForm;
use App\Filament\Esnaf\Resources\StaffMembers\Tables\StaffMembersTable;
use App\Models\StaffMember;
use App\Panel\Visibility;
use App\Support\Terminology;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class StaffMemberResource extends Resource
{
    protected static ?string $model = StaffMember::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?int $navigationSort = 30;

    /** Owner only (spec §5, Visibility): staff see their own appointments and customers, not the team list. */
    public static function canAccess(): bool
    {
        return Visibility::isOwner();
    }

    /** "Usta / Uzman / Ekip üyesi" depending on the tenant's profession. */
    public static function getModelLabel(): string
    {
        return self::term('staff');
    }

    public static function getPluralModelLabel(): string
    {
        return self::term('staff_plural');
    }

    public static function form(Schema $schema): Schema
    {
        return StaffMemberForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return StaffMembersTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [TimeOffsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStaffMembers::route('/'),
            'create' => CreateStaffMember::route('/create'),
            'edit' => EditStaffMember::route('/{record}/edit'),
        ];
    }

    private static function term(string $term): string
    {
        $tenant = Filament::getTenant();

        return $tenant ? Terminology::for($tenant->profession)->get($term) : __("staff.{$term}");
    }
}
