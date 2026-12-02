<?php

namespace Modules\School\Filament\Resources\Grades\Pages;

use App\Filament\Concerns\HasPageHelp;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\School\Filament\Resources\Grades\GradeResource;
use Modules\School\Filament\Resources\Grades\RelationManagers\CurriculaRelationManager;
use Modules\School\Models\Curriculum;
use Modules\School\Models\Grade;

/**
 * @extends ViewRecord<Grade>
 */
class ViewGrade extends ViewRecord
{
    use HasPageHelp;

    protected static string $resource = GradeResource::class;

    public function getTitle(): string
    {
        return 'برنامه درسی '.$this->getBreadcrumb();
    }

    public function getBreadcrumb(): string
    {
        return 'پایه '.$this->getRecord()->title;
    }

    public function getBreadcrumbs(): array
    {
        return [...$this->getResourceBreadcrumbs(), $this->getBreadcrumb()];
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->icon(Heroicon::OutlinedPlus)
                ->model(Curriculum::class)
                ->modelLabel('درس')
                ->authorize(fn (): bool => GradeResource::canEdit($this->getRecord())
                    && CurriculaRelationManager::canViewForRecord($this->getRecord(), static::class))
                ->relationship(fn (): HasMany => $this->getRecord()->curricula())
                ->schema(fn (Schema $schema): Schema => CurriculaRelationManager::curriculumForm($schema, $this->getRecord()))
                ->after(fn () => $this->dispatch('grade-curriculum-created')->to(CurriculaRelationManager::class)),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([$this->getRelationManagersContentComponent()]);
    }

    protected function pageHelpKey(): string
    {
        return 'school.grade-curriculum';
    }

    protected function defaultPageHelp(): string
    {
        return <<<'TEXT'
        برنامهٔ درسی پایه چیست؟
        این جدول نشان می‌دهد چه درس‌هایی برای این پایه تعریف شده‌اند. برنامهٔ درسی برای خود پایه تعریف می‌شود و در سال‌های تحصیلی مختلف قابل استفاده است.

        چطور درس اضافه کنیم؟
        از بالای صفحه «ایجاد درس» را بزنید و درس را از فهرست انتخاب کنید. اگر پایه رشته دارد، می‌توانید درس را به یک رشته اختصاص دهید. برای درس مشترک، فیلد «رشته» را خالی بگذارید تا برای همهٔ رشته‌ها در نظر گرفته شود.

        • «ضریب» وزن درس در محاسبهٔ معدل عددی کارنامه است. مقدار پیش‌فرض آن ۱ است.
        • «ساعت در هفته» تعداد ساعت‌های آموزشی درس در هفته است و می‌تواند خالی بماند.
        • در «فایل کتاب» می‌توانید یک PDF تا ۱۰ مگابایت برای درس بارگذاری کنید. این فایل اختیاری است.

        برای تغییر یا حذف درس از برنامه، از گزینه‌های همان ردیف استفاده کنید. در پایه‌های دارای رشته، می‌توانید جدول را بر اساس رشته فیلتر کنید.
        TEXT;
    }
}
