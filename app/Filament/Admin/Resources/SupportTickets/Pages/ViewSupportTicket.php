<?php

namespace App\Filament\Admin\Resources\SupportTickets\Pages;

use App\Filament\Admin\Resources\SupportTickets\SupportTicketResource;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Tenancy\TenantScope;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Schema;

/** @property SupportTicket $record */
class ViewSupportTicket extends ViewRecord
{
    protected static string $resource = SupportTicketResource::class;

    public function getTitle(): string
    {
        return $this->record->subject;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('reply')->label(__('support.reply'))->icon('heroicon-o-chat-bubble-left')
                ->schema([Textarea::make('body')->label(__('support.body'))->required()->maxLength(5000)->rows(5)])
                ->action(fn (array $data) => $this->record->reply(auth('admin')->user(), $data['body'], fromPlatform: true)),
            Action::make('close')->label(__('support.close'))->color('gray')->requiresConfirmation()
                ->visible(fn () => $this->record->status !== 'closed')
                ->action(fn () => $this->record->update(['status' => 'closed'])),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([Html::make(fn () => view('filament.shared.support-conversation', [
            'messages' => SupportMessage::query()->withoutGlobalScope(TenantScope::class)->where('support_ticket_id', $this->record->id)
                ->with('user:id,name')->orderBy('id')->get(),
            'timezone' => 'Europe/Istanbul',
        ])->render())]);
    }
}
