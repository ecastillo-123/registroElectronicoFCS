<?php

namespace App\Providers;

use App\Auth\CentralUserProvider;
use App\Models\Alert;
use App\Models\AttendanceCorrectionEffect;
use App\Models\CheckIn;
use App\Models\CorrectionAction;
use App\Models\CorrectionRequest;
use App\Models\Device;
use App\Models\Employee;
use App\Models\Evidence;
use App\Models\ImportBatch;
use App\Models\Incident;
use App\Models\LeaveRequest;
use App\Models\PersonalAccessToken;
use App\Models\RuleSet;
use App\Models\Shift;
use App\Models\WorkCenter;
use App\Models\WorkdayCalculation;
use App\Observers\AuditObserver;
use App\Tenancy\BackupDriver;
use App\Tenancy\MysqldumpBackupDriver;
use App\Tenancy\MysqlTenantDatabaseDriver;
use App\Tenancy\TenantDatabaseDriver;
use App\Tenancy\TenantManager;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(TenantManager::class);

        $this->app->bind(TenantDatabaseDriver::class, MysqlTenantDatabaseDriver::class);
        $this->app->bind(BackupDriver::class, MysqldumpBackupDriver::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        Auth::provider('central', function ($app, array $config) {
            return new CentralUserProvider($app['hash'], $config['model']);
        });

        foreach ([
            Alert::class,
            AttendanceCorrectionEffect::class,
            CheckIn::class,
            CorrectionAction::class,
            CorrectionRequest::class,
            Device::class,
            Employee::class,
            Evidence::class,
            ImportBatch::class,
            Incident::class,
            LeaveRequest::class,
            RuleSet::class,
            Shift::class,
            WorkCenter::class,
            WorkdayCalculation::class,
        ] as $model) {
            $model::observe(AuditObserver::class);
        }
    }
}
