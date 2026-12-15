<?php

namespace App\Filament\Central\Resources;

use App\Tenancy\TenantManager;
use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Builder;

abstract class CentralReadOnlyResource extends Resource
{
    public static function canViewAny(): bool
    {
        return auth()->user()?->hasRole('super_admin') ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function canView($record): bool
    {
        return static::canViewAny();
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        if (static::requiresTenant() && app(TenantManager::class)->connectedCompany() === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query;
    }

    protected static function requiresTenant(): bool
    {
        return true;
    }
}
