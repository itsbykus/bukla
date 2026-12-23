<?php

use App\Filament\Esnaf\Pages\EditPage;
use App\Models\TenantProfile;
use App\Support\BrandTokens;
use App\Tenancy\CurrentTenant;
use App\Tenancy\Rls;
use Illuminate\Support\Facades\DB;

use function Pest\Livewire\livewire;

// docs/brand/MARKA-KITABI.md "Esnaf tema rengi": a fixed list, overriding only bukla / bukla-soft / on-bukla.

function contrastRatio(string $a, string $b): float
{
    $lum = function (string $hex): float {
        $c = array_map(fn ($i) => hexdec(substr(ltrim($hex, '#'), $i, 2)) / 255, [0, 2, 4]);
        $c = array_map(fn ($x) => $x <= 0.04045 ? $x / 12.92 : (($x + 0.055) / 1.055) ** 2.4, $c);

        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    };
    [$hi, $lo] = [max($lum($a), $lum($b)), min($lum($a), $lum($b))];

    return ($hi + 0.05) / ($lo + 0.05);
}

it('offers a fixed list of tenant theme colours starting with the Bukla colour', function () {
    $themes = BrandTokens::tenantThemes();

    expect(count($themes))->toBeGreaterThanOrEqual(6)
        ->and(array_key_first($themes))->toBe('cini')
        ->and($themes['cini']['light']['bukla'])->toBe(BrandTokens::color('bukla'))
        ->and($themes['cini']['dark']['bukla'])->toBe(BrandTokens::color('bukla', 'dark'));
});

it('keeps every tenant theme readable in both themes', function () {
    foreach (array_keys(BrandTokens::tenantThemes()) as $id) {
        foreach (['light', 'dark'] as $mode) {
            $t = BrandTokens::tenantThemes()[$id][$mode];
            expect($t)->toHaveKeys(['bukla', 'bukla-soft', 'on-bukla']);
            foreach ($t as $hex) {
                expect($hex)->toMatch('/^#[0-9a-f]{6}$/');
            }

            // bukla is also link text, so text contrast (4.5:1) — stricter than the 3:1 floor.
            expect(contrastRatio($t['bukla'], BrandTokens::color('surface', $mode)))->toBeGreaterThanOrEqual(4.5, "{$id}/{$mode} bukla on surface")
                ->and(contrastRatio($t['bukla'], BrandTokens::color('surface-raised', $mode)))->toBeGreaterThanOrEqual(4.5, "{$id}/{$mode} bukla on surface-raised")
                ->and(contrastRatio($t['on-bukla'], $t['bukla']))->toBeGreaterThanOrEqual(4.5, "{$id}/{$mode} on-bukla on bukla")
                ->and(contrastRatio(BrandTokens::color('ink', $mode), $t['bukla-soft']))->toBeGreaterThanOrEqual(4.5, "{$id}/{$mode} ink on bukla-soft")
                ->and(contrastRatio($t['bukla'], $t['bukla-soft']))->toBeGreaterThanOrEqual(3.0, "{$id}/{$mode} bukla on bukla-soft");
        }
    }
});

it('lets the esnaf pick a theme colour from the list only', function () {
    [$tenant] = bookingFixture();
    actAsEsnafFor($tenant);

    livewire(EditPage::class)->fillForm(['theme_color' => 'nar'])->call('save')->assertHasNoFormErrors();
    expect(TenantProfile::query()->sole()->theme_color)->toBe('nar');

    livewire(EditPage::class)->fillForm(['theme_color' => '#ff00ff'])->call('save')->assertHasFormErrors(['theme_color']);
});

it('applies the chosen theme colour on the public page only through the bukla tokens', function () {
    [$tenant] = bookingFixture(['slug' => 'narsalon']);
    app(CurrentTenant::class)->run($tenant, fn () => TenantProfile::create(['headline' => 'Salon', 'theme_color' => 'nar']));
    $nar = BrandTokens::tenantThemes()['nar'];

    $this->get(tenantUrl('narsalon'))->assertOk()
        ->assertSee('data-tenant-theme="nar"', false)
        // tokens.css derives --focus-ring from --bukla at :root; re-derive it inside the themed page.
        ->assertSee('--focus-ring: var(--bukla);', false)
        ->assertSee("--bukla: {$nar['light']['bukla']}; --bukla-soft: {$nar['light']['bukla-soft']}; --on-bukla: {$nar['light']['on-bukla']};", false)
        ->assertSee("--bukla: {$nar['dark']['bukla']}; --bukla-soft: {$nar['dark']['bukla-soft']}; --on-bukla: {$nar['dark']['on-bukla']};", false);
});

it('keeps the Bukla colour when no theme is chosen', function () {
    [$tenant] = bookingFixture(['slug' => 'varsayilan']);
    app(CurrentTenant::class)->run($tenant, fn () => TenantProfile::create(['headline' => 'Salon']));

    $this->get(tenantUrl('varsayilan'))->assertOk()->assertDontSee('data-tenant-theme', false);
});

it('migrates existing profiles off the old free hex colour', function () {
    $migration = require database_path('migrations/2026_11_22_141000_theme_color_from_brand_list.php');
    [$tenant] = bookingFixture();
    $migration->down();
    Rls::setBypass(true); // a deploy migrates with existing rows of every tenant
    DB::table('tenant_profiles')->insert(['tenant_id' => $tenant->id, 'headline' => 'Eski', 'theme_color' => '#3b4cca', 'created_at' => now(), 'updated_at' => now()]);

    $migration->up();

    expect(DB::table('tenant_profiles')->where('tenant_id', $tenant->id)->value('theme_color'))->toBeNull();
});
