<?php

namespace App\Filament\Esnaf\Pages\Auth;

use App\Legal\LegalDocuments;
use App\Models\User;
use Closure;
use Filament\Auth\Pages\Register as BaseRegister;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * Sign-up for the esnaf panel: the account holder accepts the terms and the data processing
 * agreement (spec §14), stored with their versions.
 *
 * The default unique rule compares case-sensitively, so "Ayse@x.com" passed validation and
 * then hit the lower(email) unique index. Compare the way the address is stored instead.
 */
class Register extends BaseRegister
{
    public function form(Schema $schema): Schema
    {
        return $schema->components([
            $this->getNameFormComponent(),
            $this->getEmailFormComponent(),
            $this->getPasswordFormComponent(),
            $this->getPasswordConfirmationFormComponent(),
            $this->getTermsFormComponent(),
        ]);
    }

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

    protected function getTermsFormComponent(): Component
    {
        $link = fn (string $key) => '<a href="'.e(route('legal.show', $key)).'" target="_blank" rel="noopener" class="underline">'.e(LegalDocuments::title($key)).'</a>';

        return Checkbox::make('terms')
            ->label(new HtmlString(__('panel.register.terms', [
                'terms' => $link('kullanim-sartlari'), 'dpa' => $link('veri-isleme'), 'notice' => $link('aydinlatma'),
            ])))
            ->accepted()
            ->validationMessages(['accepted' => __('panel.register.terms_required')])
            ->dehydrated(false);
    }

    protected function handleRegistration(#[SensitiveParameter] array $data): Model
    {
        $user = parent::handleRegistration($data);
        $user->forceFill([
            'terms_version' => LegalDocuments::version('kullanim-sartlari').'+'.LegalDocuments::version('veri-isleme'),
            'terms_accepted_at' => now(),
            'terms_ip' => request()->ip(),
        ])->save();

        return $user;
    }
}
