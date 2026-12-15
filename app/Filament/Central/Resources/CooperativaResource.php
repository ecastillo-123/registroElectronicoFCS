<?php

namespace App\Filament\Central\Resources;

use App\Filament\Central\Resources\CooperativaResource\Pages\CreateCooperativa;
use App\Filament\Central\Resources\CooperativaResource\Pages\EditCooperativa;
use App\Filament\Central\Resources\CooperativaResource\Pages\ListCooperativas;
use App\Models\Company;
use App\Tenancy\CentralTenantContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class CooperativaResource extends Resource
{
    protected static ?string $model = Company::class;

    protected static ?string $slug = 'cooperativas';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice;

    protected static string|\UnitEnum|null $navigationGroup = 'Catálogo';

    protected static ?string $navigationLabel = 'Cooperativas';

    protected static ?string $modelLabel = 'Cooperativa';

    protected static ?string $pluralModelLabel = 'Cooperativas';

    public static function canViewAny(): bool
    {
        return auth()->user()?->hasRole('super_admin') ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->hasRole('super_admin') ?? false;
    }

    public static function canEdit($record): bool
    {
        return auth()->user()?->hasRole('super_admin') ?? false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function identityLocked(?Company $record): bool
    {
        return $record !== null && in_array($record->status, ['active', 'provisioning'], true);
    }

    private static function identityChangeRule(string $field, ?Company $record): \Closure
    {
        return static function (string $attribute, mixed $value, \Closure $fail) use ($field, $record): void {
            if (CooperativaResource::identityLocked($record) && $value !== $record->{$field}) {
                $fail($field === 'slug'
                    ? 'El slug de una cooperativa provisionada no puede modificarse.'
                    : 'La base de datos de una cooperativa provisionada no puede modificarse.');
            }
        };
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Datos de la cooperativa')
                    ->columns(2)
                    ->schema([
                        TextInput::make('nombre')
                            ->label('Nombre')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('direccion')
                            ->label('Dirección')
                            ->maxLength(255),
                        TextInput::make('slug')
                            ->label('Slug')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                            ->rules([fn (?Company $record): \Closure => self::identityChangeRule('slug', $record)])
                            ->helperText('Identificador único en minúsculas, números y guiones.')
                            ->maxLength(100),
                        TextInput::make('db_name')
                            ->label('Base de datos del tenant')
                            ->nullable()
                            ->unique(ignoreRecord: true)
                            ->regex('/^[a-z0-9_]+$/')
                            ->rules([fn (?Company $record): \Closure => self::identityChangeRule('db_name', $record)])
                            ->helperText('Opcional. Solo minúsculas, números y guiones bajos; si se omite se deriva del slug y se crea automáticamente al provisionar.')
                            ->maxLength(100),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('nombre')->searchable()->sortable()->weight('bold'),
                TextColumn::make('slug')->searchable(),
                TextColumn::make('db_name')->label('Base de datos'),
                TextColumn::make('status')->label('Estado')->badge(),
                TextColumn::make('created_at')->label('Creada')->dateTime('d/m/Y H:i'),
            ])
            ->recordActions([
                Action::make('ver_datos')
                    ->label('Ver datos')
                    ->icon('heroicon-o-eye')
                    ->visible(fn (Company $record): bool => $record->status === 'active')
                    ->action(function (Company $record) {
                        app(CentralTenantContext::class)->setCompany($record);

                        return redirect('/central/registros-de-jornada');
                    }),
            ]);
    }

    public static function exportTitle(): string
    {
        return 'Cooperativas';
    }

    /**
     * @return array<int, string>
     */
    public static function exportHeadings(): array
    {
        return [
            'Nombre',
            'Slug',
            'Base de datos',
            'Estado',
            'Creada',
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function exportEagerLoad(): array
    {
        return [];
    }

    /**
     * @return array<int, string|int>
     */
    public static function exportRow(Model $record): array
    {
        /** @var Company $record */

        return [
            (string) ($record->nombre ?? ''),
            (string) ($record->slug ?? ''),
            (string) ($record->db_name ?? ''),
            (string) ($record->status ?? ''),
            $record->created_at?->format('d/m/Y H:i') ?? '',
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCooperativas::route('/'),
            'create' => CreateCooperativa::route('/create'),
            'edit' => EditCooperativa::route('/{record}/edit'),
        ];
    }
}
