<?php

namespace Modules\School\Tests\Feature;

use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Class\Enums\ScoreScale;
use Modules\Class\Models\Subject;
use Modules\School\Database\Seeders\SchoolDatabaseSeeder;
use Modules\School\Models\Curriculum;
use Modules\School\Models\Grade;
use Modules\School\Models\Major;
use Modules\School\Models\Stage;
use Tests\TestCase;

class IranianSchoolCatalogSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_catalog_is_seeded_in_the_primary_tenant_without_overwriting_existing_entries(): void
    {
        $primary = Tenant::factory()->create();
        $primary->makePrimary();
        $branch = Tenant::factory()->create();
        $primaryMath = Subject::factory()->for($primary)->create(['title' => 'ریاضی']);
        $branchMath = Subject::factory()->for($branch)->create(['title' => 'ریاضی']);

        $branch->execute(function () use ($branch): void {
            $this->seed(SchoolDatabaseSeeder::class);

            $this->assertTrue(Tenant::current()->is($branch));
            $this->assertSame(0, Stage::query()->count());
            $this->assertSame(1, Subject::query()->count());
        });

        $this->assertSame([ScoreScale::Descriptive, ScoreScale::Numeric, ScoreScale::Numeric], Stage::definedStages()->pluck('scale')->all());
        $this->assertCount(12, Grade::definedGrades()->get());
        $this->assertSame(4, Major::definedMajors()->count());

        $first = Grade::definedGrades()->where('school_grades.title', 'اول')->firstOrFail();
        $firstMath = $first->curricula()->whereBelongsTo($primaryMath)->sole();
        $this->assertNull($firstMath->major_id);
        $this->assertFalse(Curriculum::query()->whereBelongsTo($branchMath)->exists());

        $tenth = Grade::definedGrades()->where('school_grades.title', 'دهم')->firstOrFail();
        $science = Major::definedMajors()->where('title', 'علوم تجربی')->firstOrFail();
        $biology = Subject::definedSubjects()->where('title', 'زیست‌شناسی')->firstOrFail();
        $this->assertTrue($tenth->has_majors);
        $this->assertSame(3, $tenth->curricula()->whereBelongsTo($biology)->whereBelongsTo($science)->sole()->weekly_hours);

        $firstMath->update(['coefficient' => 2]);
        $curriculumCount = Curriculum::query()->count();

        $this->seed(SchoolDatabaseSeeder::class);

        $this->assertSame($curriculumCount, Curriculum::query()->count());
        $this->assertSame('2.00', $firstMath->fresh()->coefficient);
        $this->assertSame(1, Subject::definedSubjects()->where('title', 'ریاضی')->count());
        $this->assertDatabaseEmpty('school_enrollments');
        $this->assertDatabaseEmpty('school_classroom_grades');
    }
}
