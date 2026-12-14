<?php

namespace Tests\Unit\Tenancy;

use App\Models\AuditEvent;
use App\Models\CheckIn;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use Tests\TestCase;

class AuditObserverScopeTest extends TestCase
{
    public function test_audit_observer_is_registered_only_for_tenant_models(): void
    {
        $dispatcher = Employee::getEventDispatcher();

        $this->assertTrue($dispatcher->hasListeners('eloquent.created: '.Employee::class));
        $this->assertTrue($dispatcher->hasListeners('eloquent.updated: '.CheckIn::class));
        $this->assertFalse($dispatcher->hasListeners('eloquent.created: '.User::class));
        $this->assertFalse($dispatcher->hasListeners('eloquent.created: '.Company::class));
        $this->assertFalse($dispatcher->hasListeners('eloquent.created: '.Role::class));
        $this->assertFalse($dispatcher->hasListeners('eloquent.created: '.AuditEvent::class));
    }
}
