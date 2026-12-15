<?php

namespace App\Filament\Central\Resources;

use App\Filament\Central\Resources\DocumentoResource\Pages\CreateDocumento;
use App\Filament\Central\Resources\DocumentoResource\Pages\EditDocumento;
use App\Filament\Central\Resources\DocumentoResource\Pages\ListDocumentos;
use App\Models\Document;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class DocumentoResource extends Resource
{
    protected static ?string $model = Document::class;

    protected static ?string $slug = 'documentos';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|\UnitEnum|null $navigationGroup = 'Documentos';

    protected static ?string $navigationLabel = 'Documentos';

    protected static ?string $modelLabel = 'Documento';

    protected static ?string $pluralModelLabel = 'Documentos';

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
        return auth()->user()?->hasRole('super_admin') ?? false;
    }

    public static function canDeleteAny(): bool
    {
        return auth()->user()?->hasRole('super_admin') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('clave')
                    ->label('Clave')
                    ->required()
                    ->maxLength(100)
                    ->unique(ignoreRecord: true)
                    ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                    ->helperText('Identificador único en minúsculas, números y guiones.'),
                TextInput::make('titulo')
                    ->label('Título')
                    ->required()
                    ->maxLength(255),
                Textarea::make('descripcion')
                    ->label('Descripción')
                    ->rows(3)
                    ->maxLength(500),
                FileUpload::make('archivo_path')
                    ->label('Archivo PDF')
                    ->disk('local')
                    ->directory('documents')
                    ->acceptedFileTypes(['application/pdf'])
                    ->maxSize(20480)
                    ->storeFileNamesIn('nombre_original')
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->helperText('Sube el PDF del documento. Al editar puedes reemplazarlo por uno nuevo.'),
                Toggle::make('activo')
                    ->label('Activo')
                    ->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('clave')
                    ->label('Clave')
                    ->searchable(),
                TextColumn::make('titulo')
                    ->label('Título')
                    ->searchable()
                    ->weight('bold'),
                TextColumn::make('descripcion')
                    ->label('Descripción')
                    ->limit(60)
                    ->toggleable(),
                TextColumn::make('archivo_path')
                    ->label('Archivo')
                    ->badge()
                    ->formatStateUsing(fn (Document $record): string => $record->archivoAbsoluto() !== null ? 'Disponible' : 'Falta archivo')
                    ->color(fn (Document $record): string => $record->archivoAbsoluto() !== null ? 'success' : 'danger'),
                TextColumn::make('activo')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(fn ($state): string => $state ? 'Activo' : 'Inactivo')
                    ->color(fn ($state): string => $state ? 'success' : 'danger'),
                TextColumn::make('updated_at')
                    ->label('Actualizado')
                    ->dateTime('d/m/Y H:i'),
            ])
            ->recordActions([
                Action::make('ver_pdf')
                    ->label('Ver PDF')
                    ->icon('heroicon-o-eye')
                    ->url(fn (Document $record): string => route('central.documentos.ver', ['documento' => $record->clave]))
                    ->openUrlInNewTab()
                    ->visible(fn (Document $record): bool => $record->archivoAbsoluto() !== null),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDocumentos::route('/'),
            'create' => CreateDocumento::route('/create'),
            'edit' => EditDocumento::route('/{record}/edit'),
        ];
    }
}
