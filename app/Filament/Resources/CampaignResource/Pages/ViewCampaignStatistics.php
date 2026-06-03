<?php

namespace App\Filament\Resources\CampaignResource\Pages;

use App\Filament\Resources\CampaignResource;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use Filament\Actions;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Resources\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

class ViewCampaignStatistics extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string $resource = CampaignResource::class;

    protected static string $view = 'filament.resources.campaign-resource.pages.view-campaign-statistics';

    public Campaign $record;

    public function getTitle(): string|Htmlable
    {
        return "Statistik: {$this->record->name}";
    }

    public function getBreadcrumb(): string
    {
        return 'Statistik';
    }

    public function getStats(): array
    {
        // validRecipients() schließt softgelöschte Students aus. Konsistenz
        // mit der Edit-Seite (dort wird ebenfalls validRecipients() gezählt).
        $recipients = $this->record->validRecipients();

        $total = $recipients->count();
        // 'sent' = Status 'sent' ODER mind. eine der beiden Mails versendet
        $sent = (clone $recipients)
            ->where(function ($q) {
                $q->where('email_status', 'sent')
                    ->orWhere('email_1_sent', true)
                    ->orWhere('email_2_sent', true);
            })
            ->count();
        $sendPending = (clone $recipients)
            ->whereIn('email_status', ['pending', 'sending'])
            ->where('email_1_sent', false)
            ->where('email_2_sent', false)
            ->count();
        // 'failed' = Status 'failed' UND keine der beiden Mails versendet
        $failed = (clone $recipients)
            ->where('email_status', 'failed')
            ->where('email_1_sent', false)
            ->where('email_2_sent', false)
            ->count();
        $accepted = (clone $recipients)->where('status', 'accepted')->count();
        $declined = (clone $recipients)->where('status', 'declined')->count();
        $responsePending = (clone $recipients)->where('status', 'pending')->count();
        $opened = (clone $recipients)->whereNotNull('email_opened_at')->count();
        $clicked = (clone $recipients)->whereNotNull('email_clicked_at')->count();

        return [
            ['label' => 'Gesamt', 'value' => $total, 'color' => 'gray', 'icon' => 'heroicon-o-users'],
            ['label' => 'Versendet', 'value' => $sent, 'color' => 'success', 'icon' => 'heroicon-o-paper-airplane'],
            ['label' => 'E-Mail-Versand offen', 'value' => $sendPending, 'color' => 'warning', 'icon' => 'heroicon-o-clock'],
            ['label' => 'Fehlgeschlagen', 'value' => $failed, 'color' => 'danger', 'icon' => 'heroicon-o-exclamation-triangle'],
            ['label' => 'Zugestimmt', 'value' => $accepted, 'color' => 'success', 'icon' => 'heroicon-o-check-circle'],
            ['label' => 'Abgelehnt', 'value' => $declined, 'color' => 'danger', 'icon' => 'heroicon-o-x-circle'],
            ['label' => 'Antwort offen', 'value' => $responsePending, 'color' => 'warning', 'icon' => 'heroicon-o-question-mark-circle'],
            ['label' => 'Geöffnet', 'value' => $opened, 'color' => 'info', 'icon' => 'heroicon-o-envelope-open'],
            ['label' => 'Geklickt', 'value' => $clicked, 'color' => 'info', 'icon' => 'heroicon-o-cursor-arrow-rays'],
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                CampaignRecipient::query()
                    ->where('campaign_id', $this->record->id)
                    ->whereExists(function ($q) {
                        $q->select(\DB::raw(1))
                            ->from('students')
                            ->whereColumn('students.id', 'campaign_recipients.student_id')
                            ->whereNull('students.deleted_at');
                    })
                    ->with('student')
            )
            ->columns([
                Tables\Columns\TextColumn::make('student.name')
                    ->label('Name')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('student.customer_number')
                    ->label('Kassenzeichen')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('source')
                    ->label('Quelle')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'list' => 'Liste',
                        'manual' => 'Manuell',
                        default => 'Unbekannt',
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        'list' => 'success',
                        'manual' => 'warning',
                        default => 'gray',
                    })
                    ->sortable(),
                Tables\Columns\TextColumn::make('email_status')
                    ->label('E-Mail-Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'pending' => 'Ausstehend',
                        'sending' => 'Wird gesendet',
                        'sent' => 'Gesendet',
                        'failed' => 'Fehlgeschlagen',
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'pending' => 'gray',
                        'sending' => 'warning',
                        'sent' => 'success',
                        'failed' => 'danger',
                        default => 'gray',
                    })
                    ->sortable(),
                Tables\Columns\TextColumn::make('initial_sent_at')
                    ->label('Gesendet am')
                    ->formatStateUsing(fn ($state) => $state?->format('d.m.Y H:i'))
                    ->getStateUsing(function (CampaignRecipient $record): ?string {
                        if ($record->initial_sent_at) {
                            return $record->initial_sent_at->format('d.m.Y H:i');
                        }
                        if ($record->email_1_sent || $record->email_2_sent) {
                            return 'versendet (Zeitpunkt nicht erfasst)';
                        }
                        return null;
                    })
                    ->tooltip(fn (CampaignRecipient $record): ?string =>
                        (! $record->initial_sent_at && ($record->email_1_sent || $record->email_2_sent))
                            ? 'Mail wurde versendet, der Zeitpunkt wurde aufgrund eines früheren Versand-Fehlers nicht gespeichert.'
                            : null
                    )
                    ->color(fn (CampaignRecipient $record): ?string =>
                        (! $record->initial_sent_at && ($record->email_1_sent || $record->email_2_sent))
                            ? 'gray'
                            : null
                    )
                    ->sortable()
                    ->placeholder('–'),
                Tables\Columns\TextColumn::make('status')
                    ->label('Antwort')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'pending' => 'Ausstehend',
                        'accepted' => 'Zugestimmt',
                        'declined' => 'Abgelehnt',
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'pending' => 'gray',
                        'accepted' => 'success',
                        'declined' => 'danger',
                        default => 'gray',
                    })
                    ->sortable(),
                Tables\Columns\TextColumn::make('email_error')
                    ->label('Fehler')
                    ->limit(50)
                    ->tooltip(fn (?string $state): ?string => $state)
                    ->placeholder('–')
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\IconColumn::make('email_opened_at')
                    ->label('Geöffnet')
                    ->boolean()
                    ->getStateUsing(fn (CampaignRecipient $record): bool => $record->email_opened_at !== null)
                    ->tooltip(fn (CampaignRecipient $record): ?string => $record->email_opened_at?->format('d.m.Y H:i')),
                Tables\Columns\IconColumn::make('email_clicked_at')
                    ->label('Geklickt')
                    ->boolean()
                    ->getStateUsing(fn (CampaignRecipient $record): bool => $record->email_clicked_at !== null)
                    ->tooltip(fn (CampaignRecipient $record): ?string => $record->email_clicked_at?->format('d.m.Y H:i')),
            ])
            ->defaultSort('student.name')
            ->filters([
                Tables\Filters\SelectFilter::make('email_status')
                    ->label('E-Mail-Status')
                    ->options([
                        'pending' => 'Ausstehend',
                        'sending' => 'Wird gesendet',
                        'sent' => 'Gesendet',
                        'failed' => 'Fehlgeschlagen',
                    ]),
                Tables\Filters\SelectFilter::make('status')
                    ->label('Antwort')
                    ->options([
                        'pending' => 'Ausstehend',
                        'accepted' => 'Zugestimmt',
                        'declined' => 'Abgelehnt',
                    ]),
                Tables\Filters\SelectFilter::make('source')
                    ->label('Quelle')
                    ->options([
                        'list' => 'Liste',
                        'manual' => 'Manuell',
                    ]),
                Tables\Filters\TernaryFilter::make('opened')
                    ->label('Geöffnet')
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('email_opened_at'),
                        false: fn (Builder $query) => $query->whereNull('email_opened_at'),
                    ),
            ])
            ->paginated([25, 50, 100]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('export')
                ->label('Excel-Export')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('primary')
                ->action(function () {
                    $slug = \Illuminate\Support\Str::slug($this->record->name) ?: 'kampagne-' . $this->record->id;
                    $filename = 'statistik-' . $slug . '-' . now()->format('Y-m-d') . '.xlsx';
                    return (new \App\Exports\CampaignRecipientsExport($this->record))->download($filename);
                }),
            Actions\Action::make('back')
                ->label('Zurück zur Kampagne')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->url(fn () => CampaignResource::getUrl('edit', ['record' => $this->record])),
        ];
    }
}
