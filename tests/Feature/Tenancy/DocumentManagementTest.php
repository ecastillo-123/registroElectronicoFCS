<?php

namespace Tests\Feature\Tenancy;

use App\Filament\Central\Resources\DocumentoResource;
use App\Filament\Central\Resources\DocumentoResource\Pages\CreateDocumento;
use App\Filament\Central\Resources\DocumentoResource\Pages\EditDocumento;
use App\Filament\Central\Resources\DocumentoResource\Pages\ListDocumentos;
use App\Models\Document;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class DocumentManagementTest extends TestCase
{
    use InteractsWithTenancy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolesAndPermissions();
    }

    private function superAdmin(): User
    {
        $suffix = bin2hex(random_bytes(3));

        $user = User::create([
            'name' => 'Super Admin',
            'username' => 'super_docs_'.$suffix,
            'email' => 'super_docs_'.$suffix.'@test.test',
            'password' => 'password',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $user->assignRole('super_admin');

        return $user;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createDocument(array $attributes = []): Document
    {
        return Document::create(array_merge([
            'clave' => 'documento-'.bin2hex(random_bytes(4)),
            'titulo' => 'Documento de prueba',
            'descripcion' => null,
            'archivo_path' => null,
            'nombre_original' => 'documento.pdf',
            'activo' => true,
        ], $attributes));
    }

    /**
     * @return array<string, array{titulo: string, nombre_original: string, archivo_legado: string}>
     */
    private function defaultDocuments(): array
    {
        return [
            'manual-institucional' => [
                'titulo' => 'Manual Institucional',
                'nombre_original' => 'manual-institucional.pdf',
                'archivo_legado' => 'ManualInstitucional.pdf',
            ],
            'convenio-acuse-individual' => [
                'titulo' => 'Convenio Acuse Individual',
                'nombre_original' => 'convenio-acuse-individual.pdf',
                'archivo_legado' => 'ConvenioAcuseIndividual.pdf',
            ],
            'aviso-privacidad' => [
                'titulo' => 'Aviso de privacidad',
                'nombre_original' => 'aviso-de-privacidad.pdf',
                'archivo_legado' => 'avisoprivacidad.pdf',
            ],
        ];
    }

    public function test_migration_seeds_default_documents_and_legacy_fallback_serves_manual(): void
    {
        $this->assertSame(3, Document::query()->count());

        foreach ($this->defaultDocuments() as $clave => $expected) {
            $document = Document::query()->where('clave', $clave)->first();

            $this->assertNotNull($document, "Missing default document [{$clave}]");
            $this->assertSame($expected['titulo'], $document->titulo);
            $this->assertSame($expected['nombre_original'], $document->nombre_original);
            $this->assertNull($document->archivo_path);
            $this->assertTrue($document->activo);
            $this->assertNotNull($document->created_at);
            $this->assertNotNull($document->updated_at);
        }

        $admin = $this->createCoopUser($this->defaultCompany, 'admin', [
            'username' => 'docs_legacy_admin',
        ]);

        $view = $this->actingAs($admin)->get(route('admin.documentos.ver', [
            'documento' => 'manual-institucional',
        ]));

        $view->assertOk();
        $view->assertHeader('content-type', 'application/pdf');
        $this->assertSame(
            realpath(base_path('ManualInstitucional.pdf')),
            realpath($view->baseResponse->getFile()->getPathname()),
        );

        $download = $this->actingAs($admin)->get(route('admin.documentos.descargar', [
            'documento' => 'manual-institucional',
        ]));

        $download->assertOk();
        $download->assertDownload('manual-institucional.pdf');
    }

    public function test_super_admin_can_list_and_create_document_in_central_panel(): void
    {
        Storage::fake('local');
        Filament::setCurrentPanel(Filament::getPanel('central'));
        $superAdmin = $this->superAdmin();
        $this->actingAs($superAdmin);

        $this->get('/central/documentos')
            ->assertOk()
            ->assertSee('Manual Institucional');

        Livewire::test(CreateDocumento::class)
            ->fillForm([
                'clave' => 'reglamento-interno',
                'titulo' => 'Reglamento Interno',
                'descripcion' => 'Normativa interna de la cooperativa.',
                'archivo_path' => UploadedFile::fake()->create('reglamento.pdf', 120, 'application/pdf'),
                'activo' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $document = Document::query()->where('clave', 'reglamento-interno')->firstOrFail();

        $this->assertSame('Reglamento Interno', $document->titulo);
        $this->assertSame('Normativa interna de la cooperativa.', $document->descripcion);
        $this->assertTrue($document->activo);
        $this->assertSame('reglamento.pdf', $document->nombre_original);
        $this->assertNotNull($document->archivo_path);
        $this->assertStringStartsWith('documents/', $document->archivo_path);
        $this->assertSame($superAdmin->getKey(), $document->updated_by);
        Storage::disk('local')->assertExists($document->archivo_path);
    }

    public function test_super_admin_can_edit_document_and_replace_pdf_file(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('documents/anterior.pdf', 'old-content');
        $document = $this->createDocument([
            'clave' => 'manual-operativo',
            'titulo' => 'Manual Operativo',
            'archivo_path' => 'documents/anterior.pdf',
            'nombre_original' => 'anterior.pdf',
        ]);
        Filament::setCurrentPanel(Filament::getPanel('central'));
        $superAdmin = $this->superAdmin();
        $this->actingAs($superAdmin);

        Livewire::test(EditDocumento::class, ['record' => $document->getKey()])
            ->fillForm([
                'titulo' => 'Manual Operativo Actualizado',
                'descripcion' => 'Descripción actualizada.',
                'archivo_path' => null,
                'activo' => false,
            ])
            ->fillForm([
                'archivo_path' => [UploadedFile::fake()->create('manual-nuevo.pdf', 80, 'application/pdf')],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $document->refresh();

        $this->assertSame('Manual Operativo Actualizado', $document->titulo);
        $this->assertSame('Descripción actualizada.', $document->descripcion);
        $this->assertFalse($document->activo);
        $this->assertSame('manual-nuevo.pdf', $document->nombre_original);
        $this->assertNotSame('documents/anterior.pdf', $document->archivo_path);
        $this->assertStringStartsWith('documents/', $document->archivo_path);
        $this->assertSame($superAdmin->getKey(), $document->updated_by);
        Storage::disk('local')->assertMissing('documents/anterior.pdf');
        Storage::disk('local')->assertExists($document->archivo_path);
    }

    public function test_super_admin_can_delete_document_and_stored_file(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('documents/borrar.pdf', 'content');
        $document = $this->createDocument([
            'clave' => 'documento-borrar',
            'archivo_path' => 'documents/borrar.pdf',
            'nombre_original' => 'borrar.pdf',
        ]);
        Filament::setCurrentPanel(Filament::getPanel('central'));
        $superAdmin = $this->superAdmin();
        $this->actingAs($superAdmin);

        Livewire::test(ListDocumentos::class)
            ->assertTableActionExists('delete')
            ->callTableAction('delete', $document);

        $this->assertNull(Document::query()->find($document->getKey()));
        Storage::disk('local')->assertMissing('documents/borrar.pdf');
    }

    public function test_admin_documentos_page_shows_only_active_documents_and_serves_files(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('documents/activo.pdf', '%PDF-1.4 test content');
        Storage::disk('local')->put('documents/inactivo.pdf', '%PDF-1.4 inactive content');

        $active = $this->createDocument([
            'clave' => 'reglamento-activo',
            'titulo' => 'Reglamento Activo',
            'descripcion' => 'Documento vigente.',
            'archivo_path' => 'documents/activo.pdf',
            'nombre_original' => 'reglamento-activo.pdf',
            'activo' => true,
        ]);
        $this->createDocument([
            'clave' => 'reglamento-inactivo',
            'titulo' => 'Reglamento Inactivo Oculto',
            'archivo_path' => 'documents/inactivo.pdf',
            'nombre_original' => 'reglamento-inactivo.pdf',
            'activo' => false,
        ]);

        $admin = $this->createCoopUser($this->defaultCompany, 'admin', [
            'username' => 'docs_admin_panel',
        ]);

        $this->actingAs($admin)
            ->get('/admin/documentos')
            ->assertOk()
            ->assertSee('Reglamento Activo')
            ->assertSee('Documento vigente.')
            ->assertDontSee('Reglamento Inactivo Oculto')
            ->assertSee(route('admin.documentos.ver', ['documento' => $active->clave]), false)
            ->assertSee(route('admin.documentos.descargar', ['documento' => $active->clave]), false);

        $view = $this->actingAs($admin)->get(route('admin.documentos.ver', [
            'documento' => $active->clave,
        ]));

        $view->assertOk();
        $view->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString(
            'inline; filename="reglamento-activo.pdf"',
            (string) $view->headers->get('content-disposition'),
        );
        $this->assertSame(
            '%PDF-1.4 test content',
            file_get_contents($view->baseResponse->getFile()->getPathname()),
        );

        $download = $this->actingAs($admin)->get(route('admin.documentos.descargar', [
            'documento' => $active->clave,
        ]));

        $download->assertOk();
        $download->assertDownload('reglamento-activo.pdf');

        $this->actingAs($admin)
            ->get(route('admin.documentos.ver', ['documento' => 'reglamento-inactivo']))
            ->assertNotFound();

        $this->actingAs($admin)
            ->get(route('admin.documentos.descargar', ['documento' => 'reglamento-inactivo']))
            ->assertNotFound();
    }

    public function test_central_document_routes_work_for_super_admin_and_are_forbidden_for_coop_admin(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('documents/central.pdf', '%PDF-1.4 central content');
        $document = $this->createDocument([
            'clave' => 'documento-central',
            'titulo' => 'Documento Central',
            'archivo_path' => 'documents/central.pdf',
            'nombre_original' => 'documento-central.pdf',
        ]);

        $superAdmin = $this->superAdmin();

        $view = $this->actingAs($superAdmin)->get(route('central.documentos.ver', [
            'documento' => $document->clave,
        ]));

        $view->assertOk();
        $view->assertHeader('content-type', 'application/pdf');
        $this->assertSame(
            '%PDF-1.4 central content',
            file_get_contents($view->baseResponse->getFile()->getPathname()),
        );

        $download = $this->actingAs($superAdmin)->get(route('central.documentos.descargar', [
            'documento' => $document->clave,
        ]));

        $download->assertOk();
        $download->assertDownload('documento-central.pdf');

        $admin = $this->createCoopUser($this->defaultCompany, 'admin', [
            'username' => 'docs_coop_denied',
        ]);

        $this->actingAs($admin)
            ->get(route('central.documentos.ver', ['documento' => $document->clave]))
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('central.documentos.descargar', ['documento' => $document->clave]))
            ->assertForbidden();

        $this->actingAs($admin);
        $this->assertFalse(DocumentoResource::canViewAny());
        $this->assertFalse(DocumentoResource::canCreate());
        $this->assertFalse(DocumentoResource::canEdit($document));
        $this->assertFalse(DocumentoResource::canDelete($document));
        $this->assertFalse(DocumentoResource::canDeleteAny());

        $this->actingAs($superAdmin);
        $this->assertTrue(DocumentoResource::canViewAny());
        $this->assertTrue(DocumentoResource::canCreate());
        $this->assertTrue(DocumentoResource::canEdit($document));
        $this->assertTrue(DocumentoResource::canDelete($document));
        $this->assertTrue(DocumentoResource::canDeleteAny());
    }

    public function test_document_with_missing_file_returns_not_found(): void
    {
        Storage::fake('local');
        $this->createDocument([
            'clave' => 'archivo-inexistente',
            'titulo' => 'Archivo inexistente',
            'archivo_path' => 'documents/no-existe.pdf',
            'nombre_original' => 'no-existe.pdf',
        ]);

        $admin = $this->createCoopUser($this->defaultCompany, 'admin', [
            'username' => 'docs_missing_file',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.documentos.ver', ['documento' => 'archivo-inexistente']))
            ->assertNotFound();

        $this->actingAs($admin)
            ->get(route('admin.documentos.descargar', ['documento' => 'archivo-inexistente']))
            ->assertNotFound();
    }
}
