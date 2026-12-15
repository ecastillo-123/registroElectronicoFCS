<?php

namespace App\Filament\Central\Resources;

use App\Tenancy\TenantManager;
use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

abstract class CentralReadOnlyResource extends Resource
{
    abstract public static function exportTitle(): string;

    /**
     * @return array<int, string>
     */
    abstract public static function exportHeadings(): array;

    /**
     * @return array<int, string|int>
     */
    abstract public static function exportRow(Model $record): array;

    /**
     * @return array<int, string>
     */
    public static function exportEagerLoad(): array
    {
        return [];
    }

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
