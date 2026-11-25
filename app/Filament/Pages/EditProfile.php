<?php

namespace App\Filament\Pages;

use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms\Components\Select;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rule;

/** Filament's profile page with the panel language (both panels). */
class EditProfile extends BaseEditProfile
{
    public function form(Schema $schema): Schema
    {
        return parent::form($schema)->components([
            $this->getNameFormComponent(),
            $this->getEmailFormComponent(),
            Select::make('locale')->label(__('panel.profile.locale'))->required()->selectablePlaceholder(false)
                ->options(self::localeOptions())->rule(Rule::in(config('bukla.locales'))),
            $this->getPasswordFormComponent(),
            $this->getPasswordConfirmationFormComponent(),
            $this->getCurrentPasswordFormComponent(),
        ]);
    }

    /** @return array<string, string> each language named in itself, in config order */
    public static function localeOptions(): array
    {
        return collect(config('bukla.locales'))->mapWithKeys(fn (string $l) => [$l => __("common.locales.{$l}")])->all();
    }
}
