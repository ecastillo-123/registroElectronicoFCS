<?php

namespace Tests\Unit\Tenancy;

use App\Models\CheckIn;
use App\Models\Company;
use App\Models\Device;
use App\Models\Employee;
use App\Models\Membership;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkCenter;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class SchemaSplitTest extends TestCase
{
    use InteractsWithTenancy;

    public function test_central_schema_holds_identity_tables_only(): void
    {
        foreach (['users', 'companies', 'user_company', 'roles', 'permissions', 'personal_access_tokens', 'sessions'] as $table) {
            $this->assertTrue(Schema::connection('central')->hasTable($table), "Missing central table: {$table}");
        }

        $this->assertTrue(Schema::connection('central')->hasColumn('users', 'username'));
        $this->assertTrue(Schema::connection('central')->hasColumn('users', 'must_change_password'));
        $this->assertFalse(Schema::connection('central')->hasColumn('users', 'employee_id'));

        foreach (['work_centers', 'employees', 'check_ins', 'devices', 'leave_requests'] as $table) {
            $this->assertFalse(Schema::connection('central')->hasTable($table), "Operational table leaked into central: {$table}");
        }
    }

    public function test_tenant_schema_holds_operational_tables_and_no_identity_tables(): void
    {
        $tables = [
            'work_centers',
            'employees',
            'devices',
            'check_ins',
            'shifts',
            'calendar_days',
            'rule_sets',
            'incidents',
            'correction_requests',
            'attendance_correction_effects',
            'correction_actions',
            'evidences',
            'signature_receipts',
            'audit_events',
            'workday_calculations',
            'alerts',
            'import_batches',
            'leave_requests',
        ];

        foreach ($tables as $table) {
            $this->assertTrue(Schema::connection('tenant')->hasTable($table), "Missing tenant table: {$table}");
        }

        $this->assertFalse(Schema::connection('tenant')->hasTable('users'));
        $this->assertFalse(Schema::connection('tenant')->hasTable('companies'));
        $this->assertFalse(Schema::connection('tenant')->hasTable('user_company'));
        $this->assertFalse(Schema::connection('tenant')->hasColumn('work_centers', 'company_id'));
        $this->assertTrue(Schema::connection('tenant')->hasColumn('employees', 'central_user_id'));
    }

    public function test_models_declare_central_or_tenant_connections(): void
    {
        $this->assertSame('central', (new User)->getConnectionName());
        $this->assertSame('central', (new Company)->getConnectionName());
        $this->assertSame('central', (new Membership)->getConnectionName());
        $this->assertSame('central', (new Role)->getConnectionName());
        $this->assertSame('central', (new Permission)->getConnectionName());

        $this->assertSame('tenant', (new WorkCenter)->getConnectionName());
        $this->assertSame('tenant', (new Employee)->getConnectionName());
        $this->assertSame('tenant', (new CheckIn)->getConnectionName());
        $this->assertSame('tenant', (new Device)->getConnectionName());
    }
}
