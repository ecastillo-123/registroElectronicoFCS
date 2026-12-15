<?php

namespace App\Filament\Central\Resources\CooperativaResource\Pages;

use App\Filament\Central\Pages\Concerns\InteractsWithCentralExports;
use App\Filament\Central\Resources\CooperativaResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCooperativas extends ListRecords
{
    use InteractsWithCentralExports;

    protected static string $resource = CooperativaResource::class;

    /**
     * @var array{company?: string, username?: string, password?: string}
     */
    public array $newCooperativaCredentials = [];

    public function mount(): void
    {
        parent::mount();

        $credentials = session()->pull('cooperativa_admin_credentials');

        if (! is_array($credentials)
            || blank($credentials['username'] ?? null)
            || blank($credentials['password'] ?? null)) {
            return;
        }

        $this->newCooperativaCredentials = [
            'company' => (string) ($credentials['company'] ?? ''),
            'username' => (string) $credentials['username'],
            'password' => (string) $credentials['password'],
        ];

        $this->mountAction('showCredentials');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
            ...$this->getCentralExportActions(),
        ];
    }

    public function showCredentialsAction(): Action
    {
        return Action::make('showCredentials')
            ->modalHeading('Cooperativa creada')
            ->modalDescription('Guarda estas credenciales. La contraseña temporal se muestra una sola vez.')
            ->modalContent(fn () => view('filament.central.cooperativa-credentials', [
                'credentials' => $this->newCooperativaCredentials,
            ]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Cerrar');
    }
}
