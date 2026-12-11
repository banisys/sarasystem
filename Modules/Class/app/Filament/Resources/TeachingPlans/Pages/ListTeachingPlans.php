<?php

namespace Modules\Class\Filament\Resources\TeachingPlans\Pages;

use App\Filament\Concerns\HasPageHelp;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Modules\Class\Filament\Resources\TeachingPlans\TeachingPlanResource;
use Modules\Class\Support\TeachingPlanCurriculum;

class ListTeachingPlans extends ListRecords
{
    use HasPageHelp;

    protected static string $resource = TeachingPlanResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->databaseTransaction()
                ->modalWidth('4xl'),
        ];
    }

    protected function pageHelpKey(): string
    {
        return 'class.teaching-plans';
    }

    protected function defaultPageHelp(): string
    {
        $tenant = config('madreseyeto.tenant_label');
        $curriculumHelp = app()->bound(TeachingPlanCurriculum::class)
            ? "\nاگر طرح درس مطابق برنامهٔ درسی رسمی است، گزینهٔ «درس رسمی مدارس» را روشن کنید. دورهٔ تحصیلی و پایه را انتخاب کنید. اگر پایه رشته دارد، رشته را هم انتخاب کنید تا فقط درس‌های ثبت‌شده برای همان پایه و رشته نمایش داده شوند.\n"
            : '';

        return <<<TEXT
        طرح درس چیست؟
        طرح درس فهرست مرتب سرفصل‌های یک دوره یا درس است و برای هر سرفصل مشخص می‌کند چند جلسه وقت می‌گیرد؛ مثلاً «فصل ۱: اعداد صحیح، ۲ جلسه» و پس از آن «فصل ۲: کسرها، ۳ جلسه». طرح درس یک بار برای همه‌ی سازمان تعریف می‌شود و هر تعداد کلاس در هر {$tenant} می‌تواند از آن پیروی کند.

        کاربرد طرح درس در این سامانه
        • در «تقویم کلاسی» هر کلاس، هنگام افزودن یا ویرایش برنامهٔ درسی، در فیلد «طرح درس» طرحی را انتخاب کنید که جلسه‌های آن برنامه از آن پیروی کنند.
        • سامانه سرفصل‌های تمام‌نشده را به ترتیب روی جلسه‌های آینده‌ی همان برنامه پیش‌بینی می‌کند و در فهرست جلسه‌ها با «برنامه: …» نشان می‌دهد.
        • مدرس هنگام ثبت «مطالب جلسه» سرفصل‌هایی را که تمام شد علامت می‌زند. سرفصلی که تمام نشده باشد خودبه‌خود به جلسه‌ی بعد می‌رود؛ اگر جلسه‌ای لغو شود هم پیش‌بینی جابه‌جا می‌شود.
        • در بخش «برنامه‌های درسی» تقویم کلاس، پیشرفت هر برنامه در ستون «طرح درس» دیده می‌شود.

        هدف از ساختن طرح درس
        • همه‌ی کلاس‌های یک درس از یک نقشه پیروی کنند.
        • مدرس پیش از هر جلسه بداند باید چه چیزی درس بدهد.
        • مدیر آموزش ببیند هر کلاس از برنامه جلوتر است یا عقب‌تر.

        این صفحه چه کاری می‌کند؟
        با «ایجاد» طرح تازه بسازید: عنوان، درس، توضیحات، و سرفصل‌ها به ترتیب، هر کدام با تعداد جلسه. اگر درس را خالی بگذارید، طرح برای همهٔ درس‌ها پیشنهاد می‌شود. ترتیب سرفصل‌ها را با کشیدن عوض کنید. ستون «جلسه‌ها» جمع جلسه‌های سرفصل‌هاست و «برنامه‌ها» تعداد برنامه‌هایی است که از این طرح پیروی می‌کنند. طرحی که دیگر به کار نمی‌آید را غیرفعال کنید تا در برنامه‌های تازه پیشنهاد نشود.
        {$curriculumHelp}

        تغییر سرفصل‌ها پیش‌بینی همه‌ی کلاس‌هایی را که از این طرح پیروی می‌کنند فوراً عوض می‌کند، ولی آنچه در جلسه‌های گذشته ثبت شده سر جایش می‌ماند.
        TEXT;
    }
}
