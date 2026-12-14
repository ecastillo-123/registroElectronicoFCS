<?php

use App\Http\Controllers\DocumentoPdfController;
use App\Http\Controllers\ExpedientePdfController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\VacacionesAusenciasPdfController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware(['auth', 'password.changed', 'tenant.resolve'])->group(function () {
    Route::get('/admin/documentos/{documento}/ver', [DocumentoPdfController::class, 'ver'])
        ->name('admin.documentos.ver');

    Route::get('/admin/documentos/{documento}/descargar', [DocumentoPdfController::class, 'descargar'])
        ->name('admin.documentos.descargar');

    Route::get('/admin/expediente/pdf', [ExpedientePdfController::class, 'show'])
        ->name('admin.expediente.pdf');

    Route::get('/admin/vacaciones-ausencias/pdf', [VacacionesAusenciasPdfController::class, 'show'])
        ->name('admin.vacaciones-ausencias.pdf');

    Route::get('/admin/reportes/generar', [ReportController::class, 'generar'])
        ->name('admin.reportes.generar');
});
