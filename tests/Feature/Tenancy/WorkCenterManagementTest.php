<?php

namespace Tests\Feature\Tenancy;

use App\Filament\Resources\WorkCenterResource\Pages\CreateWorkCenter;
use App\Models\Company;
use App\Models\Employee;
use App\Models\User;
use App\Models\WorkCenter;
use App\Tenancy\TenantManager;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class WorkCenterManagementTest extends TestCase
{
    use InteractsWithTenancy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolesAndPermissions();
    }

    private function coopAdmin(Company $company, string $username): User
    {
        $admin = $this->createCoopUser($company, 'admin', ['username' => $username]);

        app(TenantManager::class)->connect($company);
        Employee::create([
            'numero_empleado' => 'EMP-ADM-'.bin2hex(random_bytes(3)),
            'nombre' => 'Admin',
            'apellido_paterno' => $company->slug,
            'activo' => true,
            'central_user_id' => $admin->getKey(),
        ]);

        return $admin;
    }

    public function test_coop_admin_creates_sucursal_in_own_tenant_only(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $adminA = $this->coopAdmin($this->defaultCompany, 'wc_admin_a');
        $companyB = $this->createTenantCompany('wc-coop-b', 'Sucursales B');

        $this->actingAs($adminA);

        Livewire::test(CreateWorkCenter::class)
            ->fillForm([
                'nombre' => 'Sucursal A',
                'direccion' => 'Calle A 1',
                'radio_metros' => 150,
                'activo' => true,
                'lat' => '20.659698',
                'lng' => '-103.349609',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->connectTenant($this->defaultCompany);
        $this->assertDatabaseHas('work_centers', ['nombre' => 'Sucursal A'], 'tenant');
        $this->assertSame(1, WorkCenter::query()->where('nombre', 'Sucursal A')->count());

        app(TenantManager::class)->runFor($companyB, function (): void {
            $this->assertSame(0, WorkCenter::query()->where('nombre', 'Sucursal A')->count());
        });
    }

    public function test_cross_cooperative_sucursal_access_is_denied(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $adminA = $this->coopAdmin($this->defaultCompany, 'wc_admin_cross');
        $companyB = $this->createTenantCompany('wc-coop-foreign', 'Sucursales Foráneas');

        $ownCenter = WorkCenter::create([
            'nombre' => 'Propia A',
            'lat' => 20.1,
            'lng' => -103.1,
            'radio_metros' => 100,
            'activo' => true,
        ]);

        $foreignId = app(TenantManager::class)->runFor($companyB, function (): int {
            WorkCenter::create([
                'nombre' => 'Foránea 1',
                'lat' => 20.1,
                'lng' => -103.1,
                'radio_metros' => 100,
                'activo' => true,
            ]);
            $center = WorkCenter::create([
                'nombre' => 'Foránea 2',
                'lat' => 20.1,
                'lng' => -103.1,
                'radio_metros' => 100,
                'activo' => true,
            ]);

            return $center->id;
        });

        $this->connectTenant($this->defaultCompany);
        $this->assertNotSame($ownCenter->id, $foreignId);

        $this->actingAs($adminA)
            ->get('/admin/work-centers/'.$foreignId.'/edit')
            ->assertNotFound();
    }

    public function test_super_admin_cannot_mutate_sucursales(): void
    {
        $superAdmin = User::create([
            'name' => 'Super',
            'username' => 'super_wc',
            'email' => 'super_wc@test.test',
            'password' => 'password',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $superAdmin->assignRole('super_admin');

        $this->actingAs($superAdmin)
            ->get('/admin/work-centers/create')
            ->assertForbidden();

        $this->actingAs($superAdmin)
            ->get('/admin/work-centers')
            ->assertForbidden();
    }
}
