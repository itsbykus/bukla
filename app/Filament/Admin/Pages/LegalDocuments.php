<?php

namespace App\Filament\Admin\Pages;

use App\Legal\LegalDocuments as Registry;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * "Yasal metin şablonları" (spec §12): every text with its version and scope, filled with sample
 * data. Read only: a change goes in through code after the lawyer's review and bumps the version.
 */
class LegalDocuments extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static ?int $navigationSort = 41;

    protected static ?string $slug = 'yasal-metinler';

    public static function getNavigationGroup(): ?string
    {
        return __('admin.nav.system');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.legal.title');
    }

    public function getTitle(): string
    {
        return __('admin.legal.title');
    }

    public function content(Schema $schema): Schema
    {
        $sample = [
            'seller' => ['name' => __('admin.legal.sample_business'), 'address' => 'Moda Cad. 1, Kadıköy, İstanbul', 'phone' => '+90 532 000 00 00', 'email' => 'ornek@example.com'],
            'slug' => 'ornek-isletme', 'service' => 'Saç kesimi', 'when' => '4 Ocak 2027 Pazartesi, 10.00', 'kind' => 'service',
            'sessions' => null, 'validityDays' => null, 'renewalNoticeDays' => config('memberships.renewal_notice_days'),
            'total' => '₺450', 'amountNow' => '₺450', 'remainder' => null,
        ];
        $documents = collect(Registry::keys())->map(fn (string $key) => [
            'title' => Registry::title($key),
            'version' => Registry::version($key),
            'scope' => __('admin.legal.scopes.'.Registry::scope($key)),
            'text' => Registry::render($key, $sample),
        ]);

        return $schema->components([Html::make(fn () => view('filament.admin.legal-documents', ['documents' => $documents])->render())]);
    }
}
