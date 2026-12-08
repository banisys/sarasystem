<?php

namespace Modules\Contract\Tests\Feature;

use App\Models\FormCustomization;
use App\Models\Tenant;
use App\Models\User;
use App\Sms\SmsSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Modules\Contract\Enums\ContractStatus;
use Modules\Contract\Enums\SignatureMethod;
use Modules\Contract\Enums\SignedVia;
use Modules\Contract\Filament\Resources\Contracts\ContractResource;
use Modules\Contract\Filament\Resources\Contracts\Pages\ListContracts;
use Modules\Contract\Filament\Resources\ContractTypes\ContractTypeResource;
use Modules\Contract\Filament\Resources\ContractTypes\Pages\CreateContractType;
use Modules\Contract\Filament\Resources\ContractTypes\Pages\EditContractType;
use Modules\Contract\Filament\Resources\ContractTypes\Pages\ListContractTypes;
use Modules\Contract\Forms\ContractForm;
use Modules\Contract\Models\Contract;
use Modules\Contract\Models\ContractType;
use Modules\Contract\Services\ContractException;
use Modules\Contract\Services\ContractRenderer;
use Modules\Contract\Services\Contracts;
use Modules\Contract\Tests\Concerns\MakesContracts;
use Modules\Employee\Models\JobApplication;
use Tests\Concerns\InteractsWithTenants;
use Tests\Fakes\FakeSmsSender;
use Tests\TestCase;

/**
 * Contract types and contracts in the admin panel (ADR 0020).
 */
class ContractAdminTest extends TestCase
{
    use InteractsWithTenants, MakesContracts, RefreshDatabase;

    private Tenant $primary;

    private Tenant $branch;

    private User $admin;

    private FakeSmsSender $sms;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sms = new FakeSmsSender;
        $this->app->instance(SmsSender::class, $this->sms);

        $this->primary = Tenant::factory()->create(['name' => 'ستاد']);
        $this->primary->makePrimary();
        $this->branch = Tenant::factory()->create(['name' => 'شعبه شمال']);

        $this->admin = User::factory()->create();
        $this->admin->makeSuperAdmin($this->primary);
    }

    public function test_types_are_managed_in_the_primary_tenant_only(): void
    {
        $type = $this->contractType($this->primary);
        $branchType = $this->contractType($this->branch);
        $this->actingAs($this->admin);

        $this->get(ContractTypeResource::getUrl('index', tenant: $this->primary))->assertOk();
        $this->get(ContractTypeResource::getUrl('index', tenant: $this->branch))->assertForbidden();
        $this->get(ContractTypeResource::getUrl('create', tenant: $this->primary))
            ->assertOk()
            ->assertSeeLivewire(CreateContractType::class);
        $this->get(ContractTypeResource::getUrl('create', tenant: $this->branch))->assertForbidden();
        $this->get(ContractTypeResource::getUrl('edit', ['record' => $type], tenant: $this->primary))
            ->assertOk()
            ->assertSeeLivewire(EditContractType::class);
        $this->get(ContractTypeResource::getUrl('edit', ['record' => $type], tenant: $this->branch))->assertNotFound();
        $this->get(ContractTypeResource::getUrl('edit', ['record' => $branchType], tenant: $this->branch))->assertForbidden();
    }

    public function test_a_type_viewer_cannot_open_the_creation_or_edit_page(): void
    {
        $type = $this->contractType($this->primary);
        $user = User::factory()->create();
        $this->makeStaff($user, $this->primary);
        $this->roleWithPermissions('type_viewer', ['ViewAny:ContractType']);
        $this->grantRole($user, $this->primary, 'type_viewer');

        $this->actingAs($user)->get(ContractTypeResource::getUrl('create', tenant: $this->primary))
            ->assertForbidden();
        $this->get(ContractTypeResource::getUrl('edit', ['record' => $type], tenant: $this->primary))
            ->assertForbidden();
    }

    public function test_the_create_action_links_to_the_creation_page(): void
    {
        $this->actingInPanel($this->admin, $this->primary);

        Livewire::test(ListContractTypes::class)
            ->assertActionHasUrl('create', ContractTypeResource::getUrl('create', tenant: $this->primary));
    }

    public function test_a_type_is_created_with_its_text(): void
    {
        $this->actingInPanel($this->admin, $this->primary);

        Livewire::test(CreateContractType::class)
            ->fillForm([
                'title' => 'قرارداد کارمند',
                'signature_method' => SignatureMethod::Paper->value,
                'number_prefix' => 'K-',
                'body' => '<p>طرف قرارداد: <span data-type="mergeTag" data-id="person_name"></span></p>',
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect(ContractTypeResource::getUrl('index', tenant: $this->primary));

        $type = ContractType::query()->sole();
        $this->assertSame($this->primary->id, $type->tenant_id);
        $this->assertSame(SignatureMethod::Paper, $type->signature_method);
        $this->assertStringContainsString('data-id="person_name"', $type->body);
    }

    public function test_contract_fields_action_warns_and_keeps_incomplete_creation_form_open(): void
    {
        $this->actingInPanel($this->admin, $this->primary);

        Livewire::test(CreateContractType::class)
            ->fillForm(['description' => 'توضیحات قرارداد کارمند'])
            ->callAction('createAndCustomizeFields')
            ->assertHasFormErrors(['title' => 'required'])
            ->assertNotified('ابتدا فیلدهای الزامی را تکمیل و خطاهای فرم را برطرف کنید.')
            ->assertSchemaStateSet(['description' => 'توضیحات قرارداد کارمند'])
            ->assertNoRedirect();

        $this->assertDatabaseCount(ContractType::class, 0);
    }

    public function test_contract_fields_action_creates_a_type_without_text_and_opens_its_customization_modal(): void
    {
        $this->actingInPanel($this->admin, $this->primary);

        $page = Livewire::test(CreateContractType::class)
            ->fillForm(['title' => 'قرارداد کارمند'])
            ->callAction('createAndCustomizeFields')
            ->assertHasNoFormErrors();

        $type = ContractType::query()->sole();
        $editUrl = ContractTypeResource::getUrl('edit', [
            'record' => $type,
            'action' => 'customizeForm',
        ], tenant: $this->primary);

        $page->assertRedirect($editUrl);
        $this->assertSame('قرارداد کارمند', $type->title);
        $this->assertSame('', trim(strip_tags((string) $type->body)));

        $this->get($editUrl)->assertOk()->assertSeeHtml('wire:init="mountDefaultActions"');

        $editPage = Livewire::withQueryParams(['action' => 'customizeForm'])
            ->test(EditContractType::class, ['record' => $type->getRouteKey()])
            ->call('mountDefaultActions')
            ->assertSet('mountedActions.0.name', 'customizeForm');

        $this->assertSame(
            'فیلدهای فرم شرایط قرارداد برای «قرارداد کارمند»',
            $editPage->instance()->getMountedAction()->getModalHeading(),
        );
    }

    public function test_a_type_creator_without_update_permission_cannot_use_the_contract_fields_action(): void
    {
        $user = User::factory()->create();
        $this->makeStaff($user, $this->primary);
        $this->roleWithPermissions('type_creator', ['ViewAny:ContractType', 'Create:ContractType']);
        $this->grantRole($user, $this->primary, 'type_creator');
        $this->actingInPanel($user, $this->primary);

        Livewire::test(CreateContractType::class)
            ->assertActionHidden('createAndCustomizeFields')
            ->fillForm(['title' => 'قرارداد کارمند', 'body' => '<p>متن قرارداد</p>'])
            ->call('mountAction', 'createAndCustomizeFields')
            ->assertNoRedirect();

        $this->assertDatabaseCount(ContractType::class, 0);
    }

    public function test_the_edit_action_links_to_the_edit_page(): void
    {
        $type = $this->contractType($this->primary);
        $this->actingInPanel($this->admin, $this->primary);

        Livewire::test(ListContractTypes::class)
            ->assertTableActionHasUrl('edit', ContractTypeResource::getUrl('edit', ['record' => $type], tenant: $this->primary), $type)
            ->assertTableActionDoesNotExist('customizeForm', record: $type);
    }

    public function test_a_types_text_can_be_cleared_on_the_edit_page(): void
    {
        $type = $this->contractType($this->primary, ['body' => '<p>متن قرارداد</p>']);
        $this->actingInPanel($this->admin, $this->primary);

        Livewire::test(EditContractType::class, ['record' => $type->getRouteKey()])
            ->assertSchemaStateSet(['title' => $type->title])
            ->fillForm(['title' => 'قرارداد به‌روز', 'body' => null])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect(ContractTypeResource::getUrl('index', tenant: $this->primary));

        $this->assertSame('قرارداد به‌روز', $type->refresh()->title);
        $this->assertSame('', trim(strip_tags((string) $type->body)));
    }

    public function test_the_edit_page_customizes_fields_for_the_current_type(): void
    {
        $type = $this->contractType($this->primary);
        $otherType = $this->contractType($this->primary);
        $this->addField($type, 'fwage', 'حقوق ماهانه');
        $this->actingInPanel($this->admin, $this->primary);

        $page = Livewire::test(EditContractType::class, ['record' => $type->getRouteKey()])
            ->assertSee('فیلدهای قرارداد')
            ->fillForm(['title' => 'عنوان ذخیره‌نشده', 'body' => '<p>متن ذخیره‌نشده</p>']);
        $body = $page->get('data.body');
        $this->assertSame(1, preg_match('/data-rich-editor-key="([^"]+)"/', $page->html(), $editorKey));

        $page->mountAction('customizeForm')->assertActionMounted('customizeForm');
        $this->assertSame(['حقوق ماهانه'], array_column($page->get('mountedActions.0.data.fields'), 'label'));

        $page->setActionData([
            'field_modes' => ['amount' => 'required'],
            'fields' => [['key' => 'fwage', 'label' => 'مزد ماهانه', 'type' => 'number', 'section' => 'terms']],
        ])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('تنظیمات فرم ذخیره شد.')
            ->assertSchemaStateSet(['title' => 'عنوان ذخیره‌نشده', 'body' => $body])
            ->assertSeeHtml('data-rich-editor-key="')
            ->assertDontSeeHtml($editorKey[0]);

        $customization = FormCustomization::query()->sole();
        $this->assertSame($type->getMorphClass(), $customization->owner_type);
        $this->assertSame($type->getKey(), (int) $customization->owner_id);
        $this->assertSame(['amount' => 'required'], $customization->field_modes);
        $this->assertSame('مزد ماهانه', $type->mergeTags()['fwage']);
        $this->assertArrayNotHasKey('fwage', $otherType->mergeTags());
    }

    public function test_merge_tags_include_every_partys_tags_and_the_types_added_fields(): void
    {
        $type = $this->contractType($this->primary, []);
        $this->addField($type, 'fwage', 'حقوق ماهانه');

        $tags = $type->refresh()->mergeTags();

        $this->assertSame('نام و نام خانوادگی', $tags['person_name']);
        $this->assertSame('عنوان شغل', $tags['job_title']);
        $this->assertSame('برنامه‌ی آموزشی', $tags['program']);
        $this->assertSame('حقوق ماهانه', $tags['fwage']);
    }

    public function test_staff_prepare_a_draft_for_a_member_of_their_tenant(): void
    {
        $type = $this->contractType($this->primary, []);
        $employee = $this->employeeIn($this->branch);

        $this->actingInPanel($this->admin, $this->branch);
        Livewire::test(ListContracts::class)
            ->callAction('prepare', data: [
                'party' => 'employee',
                'member' => $employee->id,
                'contract_type_id' => $type->id,
                'starts_on' => '2026-11-01',
                'ends_on' => '2027-10-31',
            ])
            ->assertHasNoActionErrors();

        $contract = Contract::withoutTenantScope()->sole();
        $this->assertSame(ContractStatus::Draft, $contract->status);
        $this->assertSame($this->branch->id, $contract->tenant_id);
        $this->assertSame($employee->user_id, $contract->user_id);
        $this->assertSame('2027-10-31', $contract->ends_on->toDateString());
        $this->assertNull($contract->number);
    }

    public function test_issuing_fixes_the_text_numbers_it_and_tells_the_person(): void
    {
        $type = $this->contractType($this->primary, ['number_prefix' => 'K-']);
        $this->addField($type, 'fwage', 'حقوق ماهانه');
        $type->update(['body' => '<p dir="rtl"><span data-type="mergeTag" data-id="person_name"></span> — <span data-type="mergeTag" data-id="tenant_name"></span> — <span data-type="mergeTag" data-id="amount_words"></span> — <span data-type="mergeTag" data-id="fwage"></span> — <span data-type="mergeTag" data-id="father_name"></span></p>']);
        $employee = $this->employeeIn($this->branch, User::factory()->create(['name' => 'سارا محمدی', 'mobile' => '09121234567']));
        $contract = $this->draftFor($employee, $type->refresh(), ['starts_on' => '2026-11-01', 'amount' => 1250000, 'custom' => ['fwage' => '۲۰۰ میلیون']]);

        $this->actingInPanel($this->admin, $this->branch);
        Livewire::test(ListContracts::class)
            ->callTableAction('issue', $contract)
            ->assertHasNoTableActionErrors();

        $contract->refresh();
        $this->assertSame(ContractStatus::Issued, $contract->status);
        $this->assertSame('K-1', $contract->number);
        $this->assertStringContainsString('سارا محمدی — شعبه شمال — یک میلیون و دویست و پنجاه هزار ریال — ۲۰۰ میلیون — '.ContractRenderer::BLANK, strip_tags($contract->body));
        $this->assertStringContainsString('<p dir="rtl">', $contract->body);
        $this->assertSame(hash('sha256', $contract->body), $contract->body_hash);
        $this->assertSame($this->admin->id, $contract->issued_by_id);
        $this->assertSame('09121234567', $this->sms->sent[0]['mobile']);
        $this->assertStringContainsString($type->title, $this->sms->sent[0]['message']);

        // Later changes to the type don't change the issued text.
        $type->update(['body' => '<p>متن تازه</p>']);
        $this->assertStringContainsString('سارا محمدی', app(ContractRenderer::class)->body($contract->refresh()));

        $this->assertSame('K-2', $this->issuedFor($this->employeeIn($this->branch), $type)->number);
    }

    public function test_no_sms_for_a_type_signed_on_paper(): void
    {
        $type = $this->contractType($this->primary, ['signature_method' => SignatureMethod::Paper]);

        $this->issuedFor($this->employeeIn($this->branch), $type);

        $this->assertSame([], $this->sms->sent);
    }

    public function test_only_drafts_change_and_an_applicants_draft_waits_for_acceptance(): void
    {
        $type = $this->contractType($this->primary);
        $issued = $this->issuedFor($this->employeeIn($this->branch), $type);

        try {
            app(Contracts::class)->saveDraft($issued, $type, $issued->contractable, ['starts_on' => '2026-12-01'], null);
            $this->fail('An issued contract should not change.');
        } catch (ContractException $exception) {
            $this->assertSame('فقط پیش‌نویس قرارداد را می‌توان تغییر داد.', $exception->getMessage());
        }

        $applicantDraft = $this->draftFor(JobApplication::factory()->for($this->primary)->create(), $type);
        $this->expectExceptionMessage('قرارداد متقاضی پس از پذیرش او صادر می‌شود.');
        app(Contracts::class)->issue($applicantDraft, null);
    }

    public function test_a_paper_signature_is_recorded_with_a_scan(): void
    {
        Storage::fake('local');
        $type = $this->contractType($this->primary, ['signature_method' => SignatureMethod::Either]);
        $contract = $this->issuedFor($this->employeeIn($this->branch), $type);

        $this->actingInPanel($this->admin, $this->branch);
        Livewire::test(ListContracts::class)
            ->assertTableActionVisible('paperSignature', $contract)
            ->callTableAction('paperSignature', $contract, data: ['scan' => UploadedFile::fake()->create('signed.pdf', 200, 'application/pdf')])
            ->assertHasNoTableActionErrors();

        $contract->refresh();
        $this->assertSame(ContractStatus::Signed, $contract->status);
        $this->assertSame(SignedVia::Paper, $contract->signed_via);
        $this->assertSame($this->admin->id, $contract->signature_recorded_by_id);
        $this->assertTrue($contract->hasMedia(Contract::SCAN_COLLECTION));
        $this->assertStringContainsString('امضای کاغذی', app(ContractRenderer::class)->signatureBlock($contract));
    }

    public function test_no_paper_signature_for_an_electronic_only_type(): void
    {
        $type = $this->contractType($this->primary, ['signature_method' => SignatureMethod::Electronic]);
        $contract = $this->issuedFor($this->employeeIn($this->branch), $type);

        $this->actingInPanel($this->admin, $this->branch);
        Livewire::test(ListContracts::class)->assertTableActionHidden('paperSignature', $contract);
    }

    public function test_an_issued_contract_is_cancelled_with_a_reason(): void
    {
        $contract = $this->issuedFor($this->employeeIn($this->branch), $this->contractType($this->primary));

        $this->actingInPanel($this->admin, $this->branch);
        Livewire::test(ListContracts::class)
            ->mountTableAction('cancel', $contract)
            ->setTableActionData(['reason' => ''])
            ->callMountedTableAction()
            ->assertHasTableActionErrors(['reason' => 'required'])
            ->setTableActionData(['reason' => 'اشتباه در مبلغ'])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $contract->refresh();
        $this->assertSame(ContractStatus::Cancelled, $contract->status);
        $this->assertSame('اشتباه در مبلغ', $contract->cancellation_reason);
    }

    public function test_the_pdf_is_made(): void
    {
        $draft = $this->draftFor($this->employeeIn($this->branch), $this->contractType($this->primary));

        $pdf = app(ContractRenderer::class)->pdf($draft);

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertStringContainsString('پیش‌نویس', app(ContractRenderer::class)->document($draft));
    }

    public function test_another_tenants_contracts_are_not_listed(): void
    {
        $type = $this->contractType($this->primary);
        $mine = $this->draftFor($this->employeeIn($this->branch), $type);
        $theirs = $this->draftFor($this->employeeIn($this->primary), $type);

        $this->actingInPanel($this->admin, $this->branch);
        Livewire::test(ListContracts::class)
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$theirs]);
    }

    public function test_staff_need_contract_permissions(): void
    {
        $clerk = User::factory()->create();
        $this->makeStaff($clerk, $this->branch);

        $this->actingAs($clerk)->get(ContractResource::getUrl('index', tenant: $this->branch))->assertForbidden();

        $this->roleWithPermissions('contracts_clerk', ['ViewAny:Contract']);
        $this->grantRole($clerk, $this->branch, 'contracts_clerk');
        $contract = $this->draftFor($this->employeeIn($this->branch), $this->contractType($this->primary));

        $this->actingInPanel($clerk, $this->branch);
        Livewire::test(ListContracts::class)
            ->assertActionHidden('prepare')
            ->assertTableActionHidden('issue', $contract)
            ->assertTableActionVisible('preview', $contract);
    }

    private function addField(ContractType $type, string $key, string $label): void
    {
        FormCustomization::withoutTenantScope()->create([
            'tenant_id' => $this->primary->id,
            'form' => ContractForm::KEY,
            'owner_type' => $type->getMorphClass(),
            'owner_id' => $type->id,
            'field_modes' => [],
            'fields' => [['key' => $key, 'label' => $label, 'type' => 'text', 'section' => 'terms']],
        ]);
    }
}
