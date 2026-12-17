<?php

namespace Modules\Class\Filament\Resources\Classrooms\Pages;

use App\Models\Tenant;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\EmptyState;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Modules\Class\Enums\ScoreScale;
use Modules\Class\Filament\Resources\Classrooms\ClassroomResource;
use Modules\Class\Models\ClassMember;
use Modules\Class\Models\Classroom;
use Modules\Class\Models\ScorePeriod;
use Modules\Class\Services\ReportCards;
use Modules\Class\Support\Grading\ReportCardContext;

class ClassMemberReportCards extends Page
{
    use InteractsWithRecord;

    protected static string $resource = ClassroomResource::class;

    protected static ?string $title = 'مشاهدهٔ کارنامه‌ها';

    #[Locked]
    public int $memberId;

    public ?string $selectedCard = null;

    protected ?ClassMember $classMember = null;

    public static function canAccess(array $parameters = []): bool
    {
        $classroom = $parameters['record'] ?? null;

        return $classroom instanceof Classroom
            && ClassroomResource::canView($classroom)
            && ClassroomResource::canEdit($classroom);
    }

    public function mount(int|string $record, int|string $member): void
    {
        $this->record = $this->resolveRecord($record);
        abort_unless(static::canAccess(['record' => $this->record]), 403);

        $memberId = filter_var($member, FILTER_VALIDATE_INT);
        abort_if($memberId === false, 404);
        $this->memberId = $memberId;
        $this->member();
    }

    public function getHeading(): string
    {
        return $this->getTitle().' — '.$this->member()->user->name;
    }

    public function content(Schema $schema): Schema
    {
        $reports = app(ReportCards::class);
        $cards = $this->cards($reports);

        if ($cards->isEmpty()) {
            return $schema->components([EmptyState::make('کارنامه‌ای منتشر نشده است.')]);
        }

        $key = $cards->has($this->selectedCard) ? $this->selectedCard : $cards->keys()->first();
        $this->selectedCard = $key;
        ['context' => $context, 'period' => $period] = $cards->get($key);
        $card = $reports->build($context, $period);
        $numeric = $card['scale'] === ScoreScale::Numeric;

        return $schema->components([
            Select::make('selectedCard')
                ->label('انتخاب کارنامه')
                ->options($cards->map(fn (array $item): string => implode(' · ', array_filter([
                    $item['period']->title, $item['period']->term->title, $item['context']->classroom,
                ])))->all())
                ->visible($cards->count() > 1)
                ->searchable()
                ->live(),
            Section::make('مشخصات کارنامه')
                ->extraAttributes(['class' => 'classroom-details-section'])
                ->columns(['sm' => 2, 'lg' => 3, 'xl' => 5])
                ->schema([
                    TextEntry::make('period')->label('دورهٔ نمره‌دهی')->state($card['period']),
                    TextEntry::make('year')->label($card['grade'] === null ? 'ترم آموزشی' : 'سال تحصیلی')->state($card['year']),
                    TextEntry::make('classroom')->label('کلاس')->state($card['classroom'])->visible(filled($card['classroom'])),
                    TextEntry::make('grade')->label('پایه')->state($card['grade'])->visible(filled($card['grade'])),
                    TextEntry::make('major')->label('رشته')->state($card['major'])->visible(filled($card['major'])),
                ]),
            Section::make()
                ->columns(4)
                ->schema([
                    TextEntry::make('average')->label('معدل')->state($card['average'])->placeholder('—')->visible($numeric),
                    TextEntry::make('absences')->label('غیبت')->state($card['absences'])
                        ->helperText($card['excused'] > 0 ? $card['excused'].' موجه' : null),
                    TextEntry::make('lates')->label('تأخیر')->state($card['lates']),
                    TextEntry::make('homework_average')->label('میانگین تکالیف')->state($card['homework_average'])
                        ->visible($card['homework_average'] !== null),
                    RepeatableEntry::make('rows')
                        ->hiddenLabel()
                        ->state($card['rows'])
                        ->placeholder('درسی برای این کارنامه ثبت نشده است.')
                        ->columnSpanFull()
                        ->table([
                            TableColumn::make('درس'),
                            ...($numeric ? [TableColumn::make('ضریب')] : []),
                            ...($card['has_continuous_score'] ? [TableColumn::make('مستمر'), TableColumn::make('پایانی')] : []),
                            TableColumn::make($numeric ? 'نمره' : 'ارزشیابی'),
                            TableColumn::make('توضیح'),
                        ])
                        ->schema([
                            TextEntry::make('subject'),
                            ...($numeric ? [TextEntry::make('coefficient')] : []),
                            ...($card['has_continuous_score'] ? [
                                TextEntry::make('continuous')->placeholder('—'),
                                TextEntry::make('final')->placeholder('—'),
                            ] : []),
                            TextEntry::make('result')->placeholder('—'),
                            TextEntry::make('note')->placeholder('—'),
                        ]),
                ]),
        ]);
    }

    /** @return Collection<string, array{context: ReportCardContext, period: ScorePeriod}> */
    private function cards(ReportCards $reports): Collection
    {
        return $reports->publishedFor($this->member()->user, Tenant::current())
            ->keyBy(fn (array $item): string => $item['period']->getKey().':'.$item['context']->classroomId);
    }

    private function member(): ClassMember
    {
        /** @var Classroom $classroom */
        $classroom = $this->getRecord();

        return $this->classMember ??= $classroom->members()->attendees()->with('user')->findOrFail($this->memberId);
    }
}
