<?php

use App\Filament\Admin\Resources\SupportTickets\Pages\ListSupportTickets as AdminListSupportTickets;
use App\Filament\Admin\Resources\SupportTickets\Pages\ViewSupportTicket as AdminViewSupportTicket;
use App\Filament\Esnaf\Resources\SupportTickets\Pages\ListSupportTickets;
use App\Filament\Esnaf\Resources\SupportTickets\Pages\ViewSupportTicket;
use App\Models\SupportTicket;
use App\Models\User;
use App\Notifications\SupportReplied;
use App\Tenancy\CurrentTenant;
use App\Tenancy\Rls;
use App\Tenancy\TenantScope;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

use function Pest\Livewire\livewire;

function openTicket(string $subject = 'Ödeme gelmedi', string $body = 'Dünkü satışın parası görünmüyor.'): SupportTicket
{
    livewire(ListSupportTickets::class)->callAction('create', data: ['subject' => $subject, 'body' => $body])->assertHasNoActionErrors();

    return SupportTicket::query()->where('subject', $subject)->sole();
}

it('lets a tenant user open a ticket and reply', function () {
    [$other] = bookingFixture();
    actAsEsnafFor($other);
    $theirs = openTicket('Başkasının talebi');

    [$tenant] = bookingFixture();
    $owner = actAsEsnafFor($tenant);
    $ticket = openTicket();

    expect($ticket->status)->toBe('open')->and($ticket->user_id)->toBe($owner->id)->and($ticket->messages()->count())->toBe(1);
    livewire(ListSupportTickets::class)->assertCanSeeTableRecords([$ticket])->assertCanNotSeeTableRecords([$theirs]);

    livewire(ViewSupportTicket::class, ['record' => $ticket->getRouteKey()])
        ->assertSee('Dünkü satışın parası görünmüyor.')
        ->callAction('reply', data: ['body' => 'Ekran görüntüsü ekledim.'])->assertHasNoActionErrors()
        ->assertSee('Ekran görüntüsü ekledim.');
    expect($ticket->messages()->count())->toBe(2);
});

it('lets the superadmin answer and close', function () {
    [$tenant] = bookingFixture();
    $owner = actAsEsnafFor($tenant);
    $ticket = openTicket();
    Notification::fake();
    app(CurrentTenant::class)->clear();
    Filament::setCurrentPanel('admin');
    $this->actingAs($admin = User::factory()->create(['is_superadmin' => true]), 'admin');
    Rls::setBypass(true); // what the admin panel's BypassRls middleware does

    livewire(AdminListSupportTickets::class)->assertCanSeeTableRecords(SupportTicket::withoutGlobalScope(TenantScope::class)->get())
        ->assertSee($tenant->name);
    livewire(AdminViewSupportTicket::class, ['record' => $ticket->getRouteKey()])
        ->assertSee('Dünkü satışın parası görünmüyor.')
        ->callAction('reply', data: ['body' => 'Aktarım yarın hesabında.'])->assertHasNoActionErrors();

    $ticket = SupportTicket::withoutGlobalScope(TenantScope::class)->findOrFail($ticket->id);
    expect($ticket->status)->toBe('answered')
        ->and($ticket->messages()->withoutGlobalScope(TenantScope::class)->latest('id')->first()->from_platform)->toBeTrue();
    Notification::assertSentTo($owner, SupportReplied::class);

    livewire(AdminViewSupportTicket::class, ['record' => $ticket->getRouteKey()])->callAction('close');
    expect($ticket->fresh()->status)->toBe('closed');
});

it('reopens a closed ticket when the tenant writes again', function () {
    [$tenant] = bookingFixture();
    actAsEsnafFor($tenant);
    $ticket = openTicket();
    $ticket->update(['status' => 'closed']);

    livewire(ViewSupportTicket::class, ['record' => $ticket->getRouteKey()])->callAction('reply', data: ['body' => 'Hâlâ olmadı.']);

    expect($ticket->fresh()->status)->toBe('open');
});

it('limits ticket creation', function () {
    [$tenant] = bookingFixture();
    $owner = actAsEsnafFor($tenant);
    RateLimiter::clear("support:{$owner->id}");

    foreach (range(1, 5) as $i) {
        openTicket("Konu {$i}");
    }
    livewire(ListSupportTickets::class)->callAction('create', data: ['subject' => 'Konu 6', 'body' => 'x']);

    expect(SupportTicket::query()->count())->toBe(5);
});

it('escapes message bodies', function () {
    [$tenant] = bookingFixture();
    actAsEsnafFor($tenant);
    $ticket = openTicket('XSS', '<script>alert(1)</script>');

    livewire(ViewSupportTicket::class, ['record' => $ticket->getRouteKey()])
        ->assertDontSeeHtml('<script>alert(1)</script>')->assertSee('<script>alert(1)</script>');
});
