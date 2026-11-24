<?php

use App\Audit\AuditLogger;
use App\Filament\Admin\Pages\LegalDocuments as LegalDocumentsPage;
use App\Filament\Admin\Resources\AuditLogs\AuditLogResource;
use App\Filament\Admin\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Filament\Admin\Resources\WhatsAppConnections\Pages\ListWhatsAppConnections;
use App\Legal\LegalDocuments;
use App\Models\AuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WhatsAppConnection;
use App\Tenancy\CurrentTenant;
use App\Tenancy\Rls;
use App\Tenancy\TenantScope;
use Filament\Facades\Filament;

use function Pest\Livewire\livewire;

function actAsSuperadmin(): User
{
    app(CurrentTenant::class)->clear();
    Filament::setCurrentPanel('admin');
    test()->actingAs($admin = User::factory()->create(['is_superadmin' => true, 'email' => 'destek@example.com']), 'admin');
    Rls::setBypass(true); // what the admin panel's BypassRls middleware does (livewire tests skip middleware)

    return $admin;
}

it('lists whatsapp connections with template states', function () {
    $ok = Tenant::factory()->create(['name' => 'Ayşe Kuaför']);
    $broken = Tenant::factory()->create(['name' => 'Kadir Berber']);
    app(CurrentTenant::class)->run($ok, fn () => WhatsAppConnection::factory()->create(['templates' => ['bukla_confirmation' => 'APPROVED', 'bukla_reminder' => 'PENDING']]));
    app(CurrentTenant::class)->run($broken, fn () => WhatsAppConnection::factory()->create([
        'status' => 'disconnected', 'last_error' => 'token_expired', 'disconnected_at' => now(), 'templates' => ['bukla_confirmation' => 'REJECTED'],
    ]));
    actAsSuperadmin();
    $all = WhatsAppConnection::withoutGlobalScope(TenantScope::class)->get();

    livewire(ListWhatsAppConnections::class)->assertCanSeeTableRecords($all)
        ->assertSee('Ayşe Kuaför')->assertSee('bukla_reminder')->assertSee('PENDING')->assertSee('REJECTED')->assertSee('token_expired')
        ->assertDontSee('tenant-token')
        ->filterTable('broken')->assertCanSeeTableRecords($all->where('status', 'disconnected'))
        ->assertCanNotSeeTableRecords($all->where('status', 'connected'));
});

it('lists the audit trail', function () {
    $tenant = Tenant::factory()->create(['name' => 'Ayşe Kuaför']);
    $admin = actAsSuperadmin();
    $suspended = app(AuditLogger::class)->log('tenant.suspended', $tenant, ['note' => 'şikâyet']);
    $started = app(AuditLogger::class)->log('impersonation.started', $tenant);

    livewire(ListAuditLogs::class)->assertCanSeeTableRecords([$suspended, $started])
        ->assertSee('destek@example.com')->assertSee('tenant.suspended')->assertSee('şikâyet')
        ->filterTable('action', 'impersonation')->assertCanSeeTableRecords([$started])->assertCanNotSeeTableRecords([$suspended]);

    expect(AuditLogResource::canCreate())->toBeFalse()
        ->and(AuditLogResource::canEdit($suspended))->toBeFalse()
        ->and(AuditLogResource::canDelete($suspended))->toBeFalse()
        ->and(AuditLog::query()->where('actor_id', $admin->id)->count())->toBe(2);
});

it('previews legal documents', function () {
    actAsSuperadmin();

    $page = livewire(LegalDocumentsPage::class)->assertOk();
    foreach (LegalDocuments::keys() as $key) {
        $page->assertSee(LegalDocuments::title($key))->assertSee(LegalDocuments::version($key));
    }
    $page->assertSee(__('admin.legal.sample_business'));
});
