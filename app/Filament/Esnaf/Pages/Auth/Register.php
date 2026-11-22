<?php

namespace App\Filament\Esnaf\Pages\Auth;

use App\Models\User;
use Closure;
use Filament\Auth\Pages\Register as BaseRegister;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Illuminate\Support\Str;

/**
 * The default unique rule compares case-sensitively, so "Ayse@x.com" passed validation and
 * then hit the lower(email) unique index. Compare the way the address is stored instead.
 */
class Register extends BaseRegister
{
    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('email')
            ->label(__('filament-panels::auth/pages/register.form.email.label'))
            ->email()
            ->required()
            ->maxLength(255)
            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                if (User::query()->where('email', Str::lower(trim((string) $value)))->exists()) {
                    $fail(__('validation.unique', ['attribute' => __('filament-panels::auth/pages/register.form.email.label')]));
                }
            });
    }
}
