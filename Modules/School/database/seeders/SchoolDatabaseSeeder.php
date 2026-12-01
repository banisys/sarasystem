<?php

namespace Modules\School\Database\Seeders;

use App\Models\Tenant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Class\Enums\ScoreScale;
use Modules\Class\Models\Subject;
use Modules\School\Models\Grade;
use Modules\School\Models\Major;
use Modules\School\Models\Stage;
use RuntimeException;

class SchoolDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $primary = Tenant::primary() ?? throw new RuntimeException('An active primary tenant is required to seed the Iranian school catalog.');

        $primary->execute(function () use ($primary): void {
            DB::transaction(function () use ($primary): void {
                Tenant::query()->lockForUpdate()->findOrFail($primary->getKey());

                $stages = [
                    ['دبستان', ScoreScale::Descriptive, ['اول', 'دوم', 'سوم', 'چهارم', 'پنجم', 'ششم']],
                    ['متوسطه اول', ScoreScale::Numeric, ['هفتم', 'هشتم', 'نهم']],
                    ['متوسطه دوم', ScoreScale::Numeric, ['دهم', 'یازدهم', 'دوازدهم']],
                ];

                $grades = [];
                foreach ($stages as $stageIndex => [$title, $scale, $gradeTitles]) {
                    $stage = Stage::query()->firstOrCreate(
                        ['title' => $title],
                        ['scale' => $scale, 'sort' => $stageIndex + 1],
                    );

                    foreach ($gradeTitles as $gradeIndex => $gradeTitle) {
                        $grades[$gradeTitle] = Grade::query()->firstOrCreate(
                            ['stage_id' => $stage->id, 'title' => $gradeTitle],
                            ['has_majors' => $title === 'متوسطه دوم', 'sort' => $gradeIndex + 1],
                        );
                    }
                }

                $programs = require __DIR__.'/iranian-curriculum.php';
                $subjects = [];
                $majorSort = 0;

                foreach ($programs as $majorTitle => $curricula) {
                    $major = $majorTitle === '' ? null : Major::query()->firstOrCreate(
                        ['title' => $majorTitle],
                        ['sort' => ++$majorSort],
                    );

                    foreach ($curricula as $gradeTitle => $lessons) {
                        $grade = $grades[$gradeTitle];
                        $sort = 1;

                        foreach ($lessons as $subjectTitle => $weeklyHours) {
                            $subject = $subjects[$subjectTitle] ??= Subject::query()->orderBy('id')->firstOrCreate(
                                ['title' => $subjectTitle],
                                ['is_active' => true],
                            );

                            $grade->curricula()->firstOrCreate(
                                ['major_id' => $major?->id, 'subject_id' => $subject->id],
                                ['weekly_hours' => $weeklyHours, 'sort' => $sort],
                            );
                            $sort++;
                        }
                    }
                }
            });
        });
    }
}
