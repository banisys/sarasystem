<?php

namespace Modules\Class\Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Class\Filament\Resources\ScorePeriods\Pages\ListScorePeriods;
use Modules\Class\Filament\Resources\Terms\Pages\ListTerms;
use Modules\Class\Models\Classroom;
use Modules\Class\Models\ScorePeriod;
use Modules\Class\Models\Term;
use Modules\Class\Services\TermTimeline;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/**
 * «نمودار بازه‌ها» on «ترم‌های آموزشی» (ADR 0170): every term's range on one
 * time axis, with its length, classes and the term in progress today.
 */
class TermTimelineTest extends TestCase
{
    use InteractsWithTenants, RefreshDatabase;

    private Tenant $primary;

    private Tenant $west;

    private Term $current;

    private Term $past;

    private Term $old;

    protected function setUp(): void
    {
        parent::setUp();

        // 1405/09/09, inside «سال ۱۴۰۵-۱۴۰۶».
        $this->travelTo(CarbonImmutable::parse('2026-11-30 12:00'));

        $this->primary = Tenant::factory()->create();
        $this->primary->makePrimary();
        $this->west = Tenant::factory()->create();

        $this->current = Term::factory()->for($this->primary)->create([
            'title' => 'سال ۱۴۰۵-۱۴۰۶', 'starts_on' => '2026-09-23', 'ends_on' => '2027-06-21',
        ]);
        $this->past = Term::factory()->for($this->primary)->create([
            'title' => 'سال ۱۴۰۴-۱۴۰۵', 'starts_on' => '2025-09-23', 'ends_on' => '2026-06-21',
        ]);
        $this->old = Term::factory()->for($this->primary)->create([
            'title' => 'ترم پاییز ۱۴۰۳', 'starts_on' => '2024-09-22', 'ends_on' => '2025-01-20', 'is_active' => false,
        ]);

        // Another tenant's term is not part of the organization's timeline.
        Term::factory()->for($this->west)->create(['title' => 'ترم شعبه', 'starts_on' => '2026-01-01', 'ends_on' => '2026-02-01']);

        Classroom::factory()->for($this->west)->count(2)->create(['term_id' => $this->current->id]);
        Classroom::factory()->for($this->west)->create(['term_id' => $this->past->id]);
    }

    public function test_each_term_carries_its_range_length_classes_and_status(): void
    {
        $timeline = app(TermTimeline::class)->build();

        $this->assertSame(['terms' => 3, 'active' => 2, 'classrooms' => 3], $timeline['totals']);
        $this->assertSame(['from' => '2024-09-22', 'to' => '2027-06-21'], $timeline['range']);
        $this->assertSame(['ترم پاییز ۱۴۰۳', 'سال ۱۴۰۴-۱۴۰۵', 'سال ۱۴۰۵-۱۴۰۶'], array_column($timeline['terms'], 'title'));

        $current = $timeline['terms'][2];
        $this->assertSame([1405, '07/01', 272, 39, 2, true, true], [
            (int) substr($current['starts_label'], 0, 4),
            substr($current['starts_label'], 5),
            $current['days'],
            $current['weeks'],
            $current['classrooms'],
            $current['is_active'],
            $current['is_current'],
        ]);
        $this->assertSame(['1406/03/31', '2027-06-21'], [$current['ends_label'], $current['ends_on']]);

        $old = $timeline['terms'][0];
        $this->assertSame(['1403/07/01', 121, 18, false, false], [$old['starts_label'], $old['days'], $old['weeks'], $old['is_active'], $old['is_current']]);
        $this->assertFalse($timeline['terms'][1]['is_current']);
    }

    public function test_the_header_button_shows_every_term_in_a_modal(): void
    {
        $this->actingInPanel($this->staff(), $this->primary);

        Livewire::test(ListTerms::class)
            ->assertActionExists('timeline')
            ->mountAction('timeline')
            ->assertMountedActionModalSee([
                'بازه‌ی ترم‌های آموزشی',
                'سال ۱۴۰۵-۱۴۰۶', '1405/07/01 تا 1406/03/31',
                'ترم پاییز ۱۴۰۳', '1403/07/01 تا 1403/11/01',
            ])
            ->assertMountedActionModalDontSee(['ترم شعبه', '3 ترم', '2 فعال', '3 کلاس', 'اکنون: سال ۱۴۰۵-۱۴۰۶']);
    }

    public function test_the_button_is_hidden_while_no_term_is_defined(): void
    {
        Classroom::withoutTenantScope()->delete();
        Term::withoutTenantScope()->delete();

        $this->actingInPanel($this->staff(), $this->primary);

        Livewire::test(ListTerms::class)->assertActionHidden('timeline');
    }

    public function test_the_grading_period_chart_combines_primary_branch_terms_and_periods(): void
    {
        $this->createScorePeriod($this->primary, 'ارزشیابی آبان');
        $this->createScorePeriod($this->west, 'ارزشیابی شعبه');
        $this->actingInPanel($this->staff(['ViewAny:Term', 'ViewAny:ScorePeriod']), $this->primary);

        Livewire::test(ListScorePeriods::class)
            ->assertActionVisible('timeline')
            ->mountAction('timeline')
            ->assertMountedActionModalSee([
                'بازه‌ی ترم‌های آموزشی و دوره‌های نمره‌دهی',
                'سال ۱۴۰۵-۱۴۰۶', '1405/07/01 تا 1406/03/31',
                'ارزشیابی آبان', '1405/08/01 تا 1405/08/30',
            ])
            ->assertMountedActionModalDontSee(['ترم شعبه', 'ارزشیابی شعبه']);

        Livewire::test(ListTerms::class)
            ->mountAction('timeline')
            ->assertMountedActionModalDontSee(['ارزشیابی آبان']);
    }

    public function test_staff_can_see_period_bars_without_access_to_term_ranges(): void
    {
        $this->createScorePeriod($this->primary, 'ارزشیابی آبان');
        $this->actingInPanel($this->staff(['ViewAny:ScorePeriod']), $this->primary);

        Livewire::test(ListScorePeriods::class)
            ->assertActionVisible('timeline')
            ->mountAction('timeline')
            ->assertMountedActionModalSee(['بازه‌ی دوره‌های نمره‌دهی', 'ارزشیابی آبان'])
            ->assertMountedActionModalDontSee(['سال ۱۴۰۵-۱۴۰۶', '1405/07/01 تا 1406/03/31']);
    }

    private function createScorePeriod(Tenant $tenant, string $title): void
    {
        ScorePeriod::query()->create([
            'tenant_id' => $tenant->id,
            'term_id' => $this->current->id,
            'title' => $title,
            'starts_on' => '2026-10-23',
            'ends_on' => '2026-11-21',
        ]);
    }

    /** @param list<string> $permissions */
    private function staff(array $permissions = ['ViewAny:Term']): User
    {
        $user = User::factory()->create();
        $this->makeStaff($user, $this->primary);
        $this->roleWithPermissions('term_viewer', $permissions);
        $this->grantRole($user, $this->primary, 'term_viewer');

        return $user;
    }
}
