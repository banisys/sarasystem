<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\Tenants\Pages\CreateTenant;
use App\Filament\Resources\Tenants\Pages\EditTenant;
use App\Filament\Resources\Tenants\Pages\ManageTenants;
use App\Filament\Resources\Tenants\TenantResource;
use App\Models\Tenant;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class TenantResourceTest extends TestCase
{
    use InteractsWithTenants, RefreshDatabase;

    public function test_super_admin_can_list_tenants(): void
    {
        $tenant = Tenant::factory()->create();
        $tenant->makePrimary();
        $admin = User::factory()->superAdmin()->create();
        $other = Tenant::factory()->create();

        $this->actingAs($admin)->get("/cpadmin/{$tenant->slug}/tenants")
            ->assertOk()
            ->assertSee($other->name)
            ->assertSeeInOrder(['class="fi-tenant-menu-trigger-tenant-name"', $tenant->name], escape: false)
            ->assertDontSee('مستقل از شعبه');
    }

    public function test_tenant_management_is_hidden_and_forbidden_outside_the_primary_tenant(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $primary = Tenant::factory()->create();
        $primary->makePrimary();
        $other = Tenant::factory()->create();
        $primaryListUrl = TenantResource::getUrl(panel: 'admin', tenant: $primary);
        $otherListUrl = TenantResource::getUrl(panel: 'admin', tenant: $other);

        $this->actingAs($admin)->get("/cpadmin/{$other->slug}")
            ->assertOk()
            ->assertDontSee("href=\"{$otherListUrl}\"", false)
            ->assertDontSee("href=\"{$primaryListUrl}\"", false);
        $this->get($otherListUrl)->assertForbidden();
        $this->get("{$otherListUrl}/create")->assertForbidden();
        $this->get("{$otherListUrl}/{$primary->id}/edit")->assertForbidden();
    }

    public function test_staff_cannot_open_tenant_management_even_with_every_user_permission(): void
    {
        $tenant = Tenant::factory()->create();
        $tenant->makePrimary();
        $manager = User::factory()->create();
        $this->makeStaff($manager, $tenant);
        $this->roleWithPermissions('manager', ['ViewAny:User', 'Create:User', 'Update:User']);
        $this->grantRole($manager, $tenant, 'manager');

        $other = Tenant::factory()->create();
        $this->actingAs($manager)->get("/cpadmin/{$tenant->slug}/tenants")->assertForbidden();
        $this->get("/cpadmin/{$tenant->slug}/tenants/create")->assertForbidden();
        $this->get("/cpadmin/{$tenant->slug}/tenants/{$other->id}/edit")->assertForbidden();
    }

    public function test_create_action_opens_a_standalone_page(): void
    {
        $tenant = Tenant::factory()->create();
        $tenant->makePrimary();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);
        $url = "/cpadmin/{$tenant->slug}/tenants/create";

        Livewire::test(ManageTenants::class)
            ->assertActionHasUrl('create', url($url))
            ->call('mountAction', 'create', [], ['mountedFromUrl' => true])
            ->assertActionNotMounted();

        $this->get($url)
            ->assertOk()
            ->assertSeeLivewire(CreateTenant::class)
            ->assertSee('مستقل از شعبه')
            ->assertDontSee('تعیین به‌عنوان شعبه اصلی')
            ->assertSee('لوگوها');
    }

    public function test_edit_action_opens_a_standalone_page_for_another_tenant(): void
    {
        $tenant = Tenant::factory()->create();
        $tenant->makePrimary();
        $other = Tenant::factory()->create();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);
        $url = "/cpadmin/{$tenant->slug}/tenants/{$other->id}/edit";

        Livewire::test(ManageTenants::class)
            ->assertActionHasUrl(TestAction::make('edit')->table($other), url($url))
            ->call('mountAction', 'edit', [], ['table' => true, 'recordKey' => (string) $other->id, 'mountedFromUrl' => true])
            ->assertActionNotMounted();

        $this->get($url)
            ->assertOk()
            ->assertSee('مستقل از شعبه')
            ->assertSee('تعیین به‌عنوان شعبه اصلی')
            ->assertSee('ظاهر')
            ->assertSee('اطلاعات تماس')
            ->assertSee('شبکه‌های اجتماعی');
    }

    public function test_super_admin_saves_and_reopens_another_tenants_details(): void
    {
        Storage::fake('local');
        $tenant = Tenant::factory()->create();
        $tenant->makePrimary();
        $retainedLogo = 'tenant-logos/retained.png';
        Storage::disk('local')->put($retainedLogo, 'retained');
        $other = Tenant::factory()->create(['logo_2_path' => $retainedLogo]);
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);
        $links = [
            ['key' => 'instagram', 'label' => 'اینستاگرام', 'url' => 'https://www.instagram.com/example/'],
            ['key' => 'telegram', 'label' => 'تلگرام', 'url' => 'https://t.me/example'],
        ];

        Livewire::test(EditTenant::class, ['record' => $other->id])
            ->fillForm([
                'display_name' => 'شعبهٔ نمونه',
                'logo_path' => UploadedFile::fake()->image('logo.png'),
                'logo_6_path' => UploadedFile::fake()->image('logo-6.png'),
                'phone' => '۰۲۱ ۱۲۳۴۵۶۷۸',
                'address' => 'تهران، خیابان نمونه',
                'social_profiles' => array_column($links, 'url', 'key'),
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified();

        $other->refresh();
        $this->assertSame('شعبهٔ نمونه', $other->display_name);
        $this->assertSame('۰۲۱ ۱۲۳۴۵۶۷۸', $other->phone);
        $this->assertSame('تهران، خیابان نمونه', $other->address);
        $this->assertSame(array_column($links, 'key'), array_column($other->social_links, 'key'));
        $this->assertSame(array_column($links, 'label'), array_column($other->social_links, 'label'));
        $this->assertSame(array_column($links, 'url'), array_column($other->social_links, 'url'));
        $this->assertDatabaseHas('tenants', ['id' => $tenant->id, 'display_name' => null, 'phone' => null, 'address' => null, 'logo_path' => null, 'social_links' => null]);
        Storage::disk('local')->assertExists($other->logo_path);

        Livewire::test(EditTenant::class, ['record' => $other->id])
            ->assertSchemaStateSet(function (array $state) use ($other, $links): array {
                $this->assertContains($other->logo_path, $state['logo_path']);
                $this->assertContains($other->logo_6_path, $state['logo_6_path']);

                return [
                    'display_name' => 'شعبهٔ نمونه',
                    'phone' => $other->phone,
                    'address' => $other->address,
                    'social_profiles.instagram' => $links[0]['url'],
                    'social_profiles.telegram' => $links[1]['url'],
                ];
            })
            ->fillForm(['logo_path' => null, 'logo_6_path' => null, 'social_profiles' => ['instagram' => null, 'telegram' => null]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('tenants', ['id' => $other->id, 'logo_path' => null, 'logo_2_path' => $retainedLogo, 'logo_6_path' => null]);
        Storage::disk('local')->assertMissing([$other->logo_path, $other->logo_6_path]);
        Storage::disk('local')->assertExists($retainedLogo);
        $this->assertSame([], $other->fresh()->social_links);
    }

    public function test_tenant_editor_rejects_non_web_links(): void
    {
        $tenant = Tenant::factory()->create();
        $tenant->makePrimary();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);
        Livewire::test(EditTenant::class, ['record' => $tenant->id])
            ->fillForm(['social_profiles' => ['eitaa' => 'ftp://eitaa.com/example']])
            ->call('save')
            ->assertHasFormErrors(['social_profiles.eitaa' => 'url']);

        $this->assertNull($tenant->fresh()->social_links);
    }

    public function test_editor_recognizes_old_social_links_and_preserves_custom_links(): void
    {
        $tenant = Tenant::factory()->create();
        $tenant->makePrimary();
        $other = Tenant::factory()->create(['social_links' => [
            ['label' => 'کانال شعبه', 'url' => 'https://telegram.me/branch'],
            ['label' => 'انجمن', 'url' => 'https://t.me.example.com/forum'],
        ]]);
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);
        $undoRepeaterFake = Repeater::fake();

        try {
            Livewire::test(EditTenant::class, ['record' => $other->id])
                ->assertSchemaStateSet([
                    'social_profiles.telegram' => 'https://telegram.me/branch',
                    'social_links.0.url' => 'https://t.me.example.com/forum',
                ])
                ->fillForm(['social_profiles' => ['telegram' => 'https://t.me/new-branch']])
                ->call('save')
                ->assertHasNoFormErrors();
        } finally {
            $undoRepeaterFake();
        }

        $links = $other->fresh()->social_links;
        $this->assertSame(['telegram', null], array_column($links, 'key'));
        $this->assertSame(['تلگرام', 'انجمن'], array_column($links, 'label'));
        $this->assertSame(['https://t.me/new-branch', 'https://t.me.example.com/forum'], array_column($links, 'url'));
    }

    public function test_create_tenant_saves_only_filled_social_profiles_with_their_platform_keys(): void
    {
        $tenant = Tenant::factory()->create();
        $tenant->makePrimary();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);

        Livewire::test(CreateTenant::class)
            ->fillForm([
                'name' => 'شعبه نمونه',
                'slug' => 'social-profiles',
                'social_profiles' => [
                    'eitaa' => 'https://eitaa.com/branch',
                    'instagram' => 'https://www.instagram.com/branch',
                    'rubika' => '',
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect("/cpadmin/{$tenant->slug}/tenants");

        $links = Tenant::query()->where('slug', 'social-profiles')->sole()->social_links;
        $this->assertSame(['eitaa', 'instagram'], array_column($links, 'key'));
        $this->assertSame(['ایتا', 'اینستاگرام'], array_column($links, 'label'));
        $this->assertSame(['https://eitaa.com/branch', 'https://www.instagram.com/branch'], array_column($links, 'url'));
    }

    public function test_super_admin_creates_a_tenant(): void
    {
        $tenant = Tenant::factory()->create();
        $tenant->makePrimary();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);

        Livewire::test(CreateTenant::class)
            ->fillForm(['name' => 'شعبه مرزداران', 'slug' => 'marzdaran-1', 'is_active' => true])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified()
            ->assertRedirect("/cpadmin/{$tenant->slug}/tenants");

        $this->assertDatabaseHas('tenants', ['slug' => 'marzdaran-1', 'name' => 'شعبه مرزداران']);
    }

    public function test_super_admin_can_upload_six_logos_when_creating_a_tenant(): void
    {
        Storage::fake('local');
        $tenant = Tenant::factory()->create();
        $tenant->makePrimary();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);
        $uploads = [
            'logo_path' => UploadedFile::fake()->image('main.png'),
            'logo_2_path' => UploadedFile::fake()->image('second.png'),
            'logo_3_path' => UploadedFile::fake()->image('third.png'),
            'logo_4_path' => UploadedFile::fake()->image('fourth.png'),
            'logo_5_path' => UploadedFile::fake()->image('fifth.png'),
            'logo_6_path' => UploadedFile::fake()->image('sixth.png'),
        ];

        Livewire::test(CreateTenant::class)
            ->fillForm(['name' => 'شعبه نمونه', 'slug' => 'six-logos', ...$uploads])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect("/cpadmin/{$tenant->slug}/tenants");

        $branch = Tenant::query()->where('slug', 'six-logos')->sole();
        $paths = array_values(array_filter($branch->only(array_keys($uploads))));
        $this->assertCount(6, array_unique($paths));
        Storage::disk('local')->assertExists($paths);
        $this->assertSame([], array_intersect_key($branch->toArray(), $uploads));
    }

    public function test_an_additional_logo_cannot_reference_another_tenants_file(): void
    {
        Storage::fake('local');
        $path = 'tenant-logos/other.png';
        Storage::disk('local')->put($path, 'existing logo');
        $tenant = Tenant::factory()->create(['logo_6_path' => $path]);
        $tenant->makePrimary();
        $other = Tenant::factory()->create();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);

        Livewire::test(EditTenant::class, ['record' => $other->id])
            ->set('data.logo_6_path', [$path])
            ->call('save')
            ->assertHasFormErrors(['logo_6_path']);

        $this->assertNull($other->fresh()->logo_6_path);
        Storage::disk('local')->assertExists($path);
    }

    public function test_super_admin_selects_a_palette_when_creating_a_tenant(): void
    {
        $tenant = Tenant::factory()->create();
        $tenant->makePrimary();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);

        Livewire::test(CreateTenant::class)
            ->fillForm(['name' => 'دخترانه', 'slug' => 'girls', 'is_active' => true, 'primary_color' => '#ec4899'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('tenants', ['slug' => 'girls', 'primary_color' => '#ec4899']);
    }

    public function test_the_palette_must_be_a_preset_or_the_default(): void
    {
        $tenant = Tenant::factory()->create();
        $tenant->makePrimary();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);

        Livewire::test(CreateTenant::class)
            ->fillForm(['name' => 'x', 'slug' => 'bad-color', 'primary_color' => '#123456'])
            ->call('create')
            ->assertHasFormErrors(['primary_color' => 'in']);

        Livewire::test(CreateTenant::class)
            ->fillForm(['name' => 'x', 'slug' => 'no-color', 'is_active' => true, 'primary_color' => 'default'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('tenants', ['slug' => 'no-color', 'primary_color' => null]);
    }

    public function test_super_admin_can_keep_a_legacy_color_or_replace_it_with_a_palette(): void
    {
        $tenant = Tenant::factory()->create();
        $tenant->makePrimary();
        $north = Tenant::factory()->create(['slug' => 'north', 'primary_color' => '#123456']);
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);

        Livewire::test(EditTenant::class, ['record' => $north->id])
            ->fillForm(['display_name' => 'شعبهٔ شمال'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('tenants', ['id' => $north->id, 'primary_color' => '#123456']);

        Livewire::test(EditTenant::class, ['record' => $north->id])
            ->fillForm(['primary_color' => '#2563eb'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('tenants', ['id' => $north->id, 'primary_color' => '#2563eb']);

        Livewire::test(EditTenant::class, ['record' => $north->id])
            ->fillForm(['primary_color' => 'default'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('tenants', ['id' => $north->id, 'primary_color' => null]);
    }

    public function test_slug_must_be_url_safe_and_unique(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'taken']);
        $tenant->makePrimary();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);

        Livewire::test(CreateTenant::class)
            ->fillForm(['name' => 'x', 'slug' => 'Not Valid'])
            ->call('create')
            ->assertHasFormErrors(['slug' => 'regex']);

        Livewire::test(CreateTenant::class)
            ->fillForm(['name' => 'x', 'slug' => 'taken'])
            ->call('create')
            ->assertHasFormErrors(['slug' => 'unique']);
    }

    public function test_slug_may_not_hide_another_route(): void
    {
        $tenant = Tenant::factory()->create();
        $tenant->makePrimary();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);

        Livewire::test(CreateTenant::class)
            ->fillForm(['name' => 'x', 'slug' => 'cpadmin'])
            ->call('create')
            ->assertHasFormErrors(['slug' => 'not_in']);
    }

    public function test_super_admin_makes_a_tenant_primary_by_saving_its_details(): void
    {
        $tenant = Tenant::factory()->create();
        $tenant->makePrimary();
        $west = Tenant::factory()->create();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);

        Livewire::test(ManageTenants::class)
            ->assertActionDoesNotExist(TestAction::make('makePrimary')->table($west));

        Livewire::test(EditTenant::class, ['record' => $west->id])
            ->assertActionDoesNotExist('makePrimary')
            ->assertFormSet(['is_primary' => false])
            ->assertFormFieldEnabled('details.is_primary')
            ->fillForm(['is_primary' => true, 'name' => 'West Branch'])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified('«West Branch» اصلی شد.')
            ->assertRedirect(TenantResource::getUrl(tenant: $west));

        $this->assertTrue(Tenant::primary()->is($west));
        $this->assertFalse($tenant->fresh()->is_primary);
        $this->assertSame('West Branch', $west->fresh()->name);
    }

    public function test_a_branch_can_only_be_made_primary_if_saved_as_active(): void
    {
        $tenant = Tenant::factory()->create();
        $tenant->makePrimary();
        $inactive = Tenant::factory()->create(['is_active' => false]);
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);

        $edit = Livewire::test(EditTenant::class, ['record' => $inactive->id])
            ->assertFormFieldDisabled('details.is_primary')
            ->fillForm(['is_primary' => true])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue(Tenant::primary()->is($tenant));
        $this->assertFalse($inactive->fresh()->is_primary);

        $edit->fillForm(['is_active' => true, 'is_primary' => true])
            ->assertFormFieldEnabled('details.is_primary')
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect(TenantResource::getUrl(tenant: $inactive));

        $this->assertTrue(Tenant::primary()->is($inactive));
    }

    public function test_the_primary_tenant_cannot_be_demoted_or_deactivated_from_its_details(): void
    {
        $tenant = Tenant::factory()->create();
        $tenant->makePrimary();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);

        Livewire::test(EditTenant::class, ['record' => $tenant->id])
            ->assertFormSet(['is_primary' => true])
            ->assertFormFieldDisabled('details.is_primary')
            ->fillForm(['is_active' => false, 'is_primary' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue($tenant->fresh()->is_active);
        $this->assertTrue(Tenant::primary()->is($tenant));
    }

    public function test_super_admin_deletes_a_tenant_with_its_roles(): void
    {
        Storage::fake('local');
        $logo = 'tenant-logos/deleted.png';
        Storage::disk('local')->put($logo, 'logo');
        $tenant = Tenant::factory()->create();
        $tenant->makePrimary();
        $other = Tenant::factory()->create(['logo_6_path' => $logo]);
        $staff = User::factory()->create();
        $this->makeStaff($staff, $other);
        $this->roleWithPermissions('manager', ['ViewAny:User']);
        $this->grantRole($staff, $other, 'manager');
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);

        Livewire::test(ManageTenants::class)
            ->callAction(TestAction::make(DeleteAction::getDefaultName())->table($other));

        $this->assertDatabaseMissing('tenants', ['id' => $other->id]);
        $this->assertDatabaseMissing('model_has_roles', ['tenant_id' => $other->id]);
        $this->assertDatabaseHas('tenants', ['id' => $tenant->id]);
        Storage::disk('local')->assertMissing($logo);
    }

    public function test_the_primary_tenant_cannot_be_deleted(): void
    {
        $tenant = Tenant::factory()->create();
        $tenant->makePrimary();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);

        Livewire::test(ManageTenants::class)
            ->assertActionHidden(TestAction::make(DeleteAction::getDefaultName())->table($tenant));

        $this->assertDatabaseHas('tenants', ['id' => $tenant->id]);
    }

    public function test_a_tenant_holding_a_super_admin_cannot_be_deleted(): void
    {
        $tenant = Tenant::factory()->create();
        $tenant->makePrimary();
        $admin = User::factory()->superAdmin()->create();
        $held = Tenant::query()->where('slug', 'head-office')->firstOrFail();
        $this->actingInPanel($admin, $tenant);

        Livewire::test(ManageTenants::class)
            ->callAction(TestAction::make(DeleteAction::getDefaultName())->table($held));

        $this->assertDatabaseHas('tenants', ['id' => $held->id]);
    }
}
