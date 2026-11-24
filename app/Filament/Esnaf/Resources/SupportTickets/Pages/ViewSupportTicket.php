<?php

namespace App\Filament\Esnaf\Resources\SupportTickets\Pages;

use App\Filament\Esnaf\Resources\SupportTickets\SupportTicketResource;
use App\Models\SupportTicket;
use Filament\Actions\Action;
use Filament\Facades\Filament;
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
                ->action(fn (array $data) => $this->record->reply(auth()->user(), $data['body'], fromPlatform: false)),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([Html::make(fn () => view('filament.shared.support-conversation', [
            'messages' => $this->record->messages()->with('user:id,name')->orderBy('id')->get(),
            'timezone' => Filament::getTenant()->timezone,
        ])->render())]);
    }
}
