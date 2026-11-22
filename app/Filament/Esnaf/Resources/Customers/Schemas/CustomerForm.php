<?php

namespace App\Filament\Esnaf\Resources\Customers\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/** The phone is the customer's identity and is not edited here. */
class CustomerForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(3)->schema([
                TextInput::make('name')->label(__('customers.fields.name'))->required()->maxLength(80),
                TextInput::make('phone')->label(__('customers.fields.phone'))->disabled()->dehydrated(false),
                TextInput::make('email')->label(__('customers.fields.email'))->email()->maxLength(120),
            ]),
        ]);
    }
}
