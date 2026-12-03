<?php

namespace Modules\School\Filament\Resources\Enrollments\Pages;

use App\Filament\Concerns\HasPageHelp;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Modules\School\Filament\Resources\Enrollments\EnrollmentResource;
use Modules\School\Filament\Resources\Enrollments\Schemas\EnrollmentForm;

class ListEnrollments extends ListRecords
{
    use HasPageHelp;

    protected static string $resource = EnrollmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->using(fn (array $data) => EnrollmentForm::save(null, $data)),
        ];
    }

    protected function pageHelpKey(): string
    {
        return 'school.enrollments';
    }

    protected function defaultPageHelp(): string
    {
        return <<<'TEXT'
        پروندهٔ تحصیلی چیست؟
        پروندهٔ تحصیلی پایه، رشته (در صورت نیاز) و کلاس دانش‌آموز را در یک سال تحصیلی ثبت می‌کند. در هر شعبه، هر دانش‌آموز برای هر سال تحصیلی یک پرونده دارد. با افزودن دانش‌آموز به اعضای یک کلاس اصلی که سال تحصیلی و پایه دارد، پروندهٔ همان سال به‌صورت خودکار ایجاد یا به‌روز می‌شود.

        پیدا کردن و ویرایش پرونده
        در بخش فیلترهای جدول، «نام یا کد ملی» را وارد کنید یا فهرست را بر اساس سال تحصیلی، پایه، رشته یا کلاس محدود کنید. برای اصلاح اطلاعات پرونده، «ویرایش» را در همان ردیف بزنید.

        ایجاد پرونده به‌صورت دستی
        «ایجاد پرونده‌ی تحصیلی» را بزنید. دانش‌آموز را در فهرست دانش‌آموزان شعبه با نام، کد ملی یا کد دانش‌آموزی پیدا کنید و سال تحصیلی و پایه را انتخاب کنید. اگر پایه رشته دارد، انتخاب رشته الزامی است. انتخاب کلاس اختیاری است. برای افزودن دانش‌آموز به کلاس، از بخش «اعضا» در صفحهٔ کلاس استفاده کنید.

        ارتقا به سال بعد
        ابتدا فهرست را بر اساس سال مبدأ فیلتر کنید، سپس پرونده‌های موردنظر را انتخاب کنید و «ارتقا به سال بعد» را بزنید. سال مقصد را انتخاب کنید. سامانه پروندهٔ تازه‌ای در پایهٔ بعدی و بدون کلاس می‌سازد. اگر پایهٔ بعدی رشته داشته باشد، رشتهٔ ثبت‌شده منتقل می‌شود. برای دانش‌آموزان پایهٔ آخر و کسانی که در سال مقصد پرونده دارند، پروندهٔ تازه‌ای ساخته نمی‌شود.

        دریافت کارنامه
        در ردیف پرونده، «کارنامه (PDF)» را بزنید و دورهٔ نمره‌دهی همان سال تحصیلی را انتخاب کنید. فایل از نمره‌های فعلی ساخته می‌شود و دریافت آن کارنامه را برای دانش‌آموز یا اولیا منتشر نمی‌کند.
        TEXT;
    }
}
