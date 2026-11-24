<?php

namespace App\Filament\Esnaf\Resources\SupportTickets\Pages;

use App\Filament\Esnaf\Resources\SupportTickets\SupportTicketResource;
use App\Models\SupportTicket;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

class ListSupportTickets extends ListRecords
{
    protected static string $resource = SupportTicketResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('create')->label(__('support.new'))->icon('heroicon-o-plus')
                ->schema([
                    TextInput::make('subject')->label(__('support.subject'))->required()->maxLength(120),
                    Textarea::make('body')->label(__('support.body'))->required()->maxLength(5000)->rows(6),
                ])
                ->action(function (array $data) {
                    // At most 5 new tickets per user per hour; writing to an existing one is not limited.
                    if (! RateLimiter::attempt('support:'.auth()->id(), 5, fn () => true, 3600)) {
                        Notification::make()->danger()->title(__('support.throttled'))->send();

                        return;
                    }
                    DB::transaction(function () use ($data) {
                        $ticket = SupportTicket::create(['user_id' => auth()->id(), 'subject' => $data['subject']]);
                        $ticket->messages()->create(['user_id' => auth()->id(), 'body' => $data['body']]);
                    });
                    Notification::make()->success()->title(__('support.created'))->send();
                }),
        ];
    }
}
