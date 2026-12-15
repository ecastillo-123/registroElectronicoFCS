<?php

namespace Tests\Feature\Tenancy;

use App\Filament\Central\Resources\CooperativaResource;
use App\Filament\Central\Resources\CooperativaResource\Pages\CreateCooperativa;
use App\Filament\Central\Resources\CooperativaResource\Pages\EditCooperativa;
use App\Filament\Central\Resources\CooperativaResource\Pages\ListCooperativas;
use App\Models\Company;
use App\Models\Membership;
use App\Models\User;
use App\Tenancy\CentralTenantContext;
use App\Tenancy\TenantDatabaseDriver;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Support\FakeTenantDatabaseDriver;
use Tests\TestCase;

class CentralPanelTest extends TestCase
{
    use InteractsWithTenancy;

    private FakeTenantDatabaseDriver $driver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolesAndPermissions();
        $this->driver = new FakeTenantDatabaseDriver;
        $this->app->instance(TenantDatabaseDriver::class, $this->driver);
    }

    private function superAdmin(): User
    {
        $user = User::create([
            'name' => 'Super Admin',
            'username' => 'super_root',
            'email' => 'super_root@test.test',
            'password' => 'password',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $user->assignRole('super_admin');

        return $user;
    }

    public function test_super_admin_can_access_central_panel_and_catalog(): void
    {
        $superAdmin = $this->superAdmin();

        $this->actingAs($superAdmin)->get('/central')->assertOk();
        $this->actingAs($superAdmin)->get('/central/cooperativas')->assertOk();
        $this->actingAs($superAdmin)->get('/central/cooperativas/create')->assertOk();
    }

    public function test_cooperative_admin_is_denied_central_panel_and_catalog(): void
    {
        $admin = $this->createCoopUser($this->defaultCompany, 'admin', ['username' => 'coop_central_denied']);
        $this->actingAs($admin);

        $this->get('/central')->assertForbidden();
        $this->get('/central/cooperativas')->assertForbidden();

        $this->assertFalse(CooperativaResource::canViewAny());
        $this->assertFalse(CooperativaResource::canCreate());
    }

    public function test_super_admin_cannot_access_cooperative_panel(): void
    {
        $superAdmin = $this->superAdmin();
        $this->actingAs($superAdmin);

        $this->get('/admin')->assertForbidden();
        $this->get('/admin/work-centers')->assertForbidden();
    }

    public function test_super_admin_can_create_cooperativa_and_trigger_provisioning(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('central'));
        $superAdmin = $this->superAdmin();
        $this->actingAs($superAdmin);

        Livewire::test(CreateCooperativa::class)
            ->fillForm([
                'nombre' => 'Cooperativa Panel',
                'direccion' => 'Av. Panel 123',
                'slug' => 'coop-panel',
                'db_name' => 'checador_coop_panel',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $company = Company::query()->where('slug', 'coop-panel')->firstOrFail();
        $this->assertSame('active', $company->status);
        $this->assertSame(['checador_coop_panel'], $this->driver->created);
        $this->assertTrue($this->driver->exists('checador_coop_panel'));

        $membership = Membership::query()->where('company_id', $company->getKey())->firstOrFail();
        $this->assertSame('admin', $membership->role);
        $this->assertTrue($membership->active);
        $this->assertTrue($membership->user->must_change_password);
        $this->assertTrue($membership->user->hasRole('admin'));
    }

    public function test_creating_cooperativa_redirects_to_list_and_opens_credentials_modal(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('central'));
        $superAdmin = $this->superAdmin();
        $this->actingAs($superAdmin);

        Livewire::test(CreateCooperativa::class)
            ->fillForm([
                'nombre' => 'Cooperativa Modal',
                'direccion' => 'Av. Modal 456',
                'slug' => 'coop-modal',
                'db_name' => 'checador_coop_modal',
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect(CooperativaResource::getUrl('index'));

        $company = Company::query()->where('slug', 'coop-modal')->firstOrFail();
        $membership = Membership::query()->where('company_id', $company->getKey())->firstOrFail();
        $credentials = session('cooperativa_admin_credentials');

        $this->assertIsArray($credentials);
        $this->assertSame('Cooperativa Modal', $credentials['company']);
        $this->assertSame((string) $membership->user->username, $credentials['username']);
        $this->assertNotEmpty($credentials['password']);
        $this->assertTrue(Hash::check($credentials['password'], $membership->user->password));

        Livewire::test(ListCooperativas::class)
            ->assertActionMounted('showCredentials')
            ->assertMountedActionModalSee($credentials['username'])
            ->assertMountedActionModalSeeHtml(e($credentials['password']))
            ->assertMountedActionModalSee('Copiar');
    }

    public function test_editing_active_cooperativa_rejects_slug_and_db_name_changes(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('central'));
        $superAdmin = $this->superAdmin();
        $this->actingAs($superAdmin);
        $company = $this->createTenantCompany('coop-edit', 'Cooperativa Editable');

        Livewire::test(EditCooperativa::class, ['record' => $company->getKey()])
            ->fillForm([
                'nombre' => 'Cooperativa Editada',
                'slug' => 'coop-hacked',
                'db_name' => 'tenant_hacked',
            ])
            ->call('save')
            ->assertHasFormErrors(['slug', 'db_name']);

        $company->refresh();
        $this->assertSame('coop-edit', $company->slug);
        $this->assertSame('tenant_coop_edit', $company->db_name);
        $this->assertSame('Cooperativa Editable', $company->nombre);
    }

    public function test_editing_active_cooperativa_allows_non_identity_fields(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('central'));
        $superAdmin = $this->superAdmin();
        $this->actingAs($superAdmin);
        $company = $this->createTenantCompany('coop-rename', 'Cooperativa Original');

        Livewire::test(EditCooperativa::class, ['record' => $company->getKey()])
            ->fillForm([
                'nombre' => 'Cooperativa Renombrada',
                'slug' => 'coop-rename',
                'db_name' => 'tenant_coop_rename',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $company->refresh();
        $this->assertSame('Cooperativa Renombrada', $company->nombre);
        $this->assertSame('coop-rename', $company->slug);
        $this->assertSame('tenant_coop_rename', $company->db_name);
    }

    public function test_super_admin_metrics_dashboard_renders(): void
    {
        $superAdmin = $this->superAdmin();

        $this->actingAs($superAdmin)
            ->get('/central')
            ->assertOk()
            ->assertSee('Métricas globales', false);
    }

    public function test_list_cooperativas_exposes_create_action(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('central'));
        $superAdmin = $this->superAdmin();
        $this->actingAs($superAdmin);

        Livewire::test(ListCooperativas::class)
            ->assertActionExists('create');
    }

    public function test_ver_datos_action_selects_company_and_redirects(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('central'));
        $superAdmin = $this->superAdmin();
        $this->actingAs($superAdmin);
        $company = $this->createTenantCompany('coop-ver-datos', 'Cooperativa Ver Datos');

        Livewire::test(ListCooperativas::class)
            ->callTableAction('ver_datos', $company)
            ->assertRedirect('/central/registros-de-jornada');

        $this->assertSame($company->getKey(), session(CentralTenantContext::SESSION_KEY));
    }

    public function test_super_admin_can_create_cooperativa_without_db_name(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('central'));
        $superAdmin = $this->superAdmin();
        $this->actingAs($superAdmin);

        Livewire::test(CreateCooperativa::class)
            ->fillForm([
                'nombre' => 'Cooperativa Auto',
                'direccion' => 'Av. Auto 456',
                'slug' => 'coop-auto',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $company = Company::query()->where('slug', 'coop-auto')->firstOrFail();
        $this->assertSame('checador_coop_auto', $company->db_name);
        $this->assertSame('active', $company->status);
        $this->assertTrue($this->driver->exists('checador_coop_auto'));
    }
}
