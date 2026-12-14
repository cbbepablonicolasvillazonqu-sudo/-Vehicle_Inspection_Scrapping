<?php

use App\Http\Controllers\ArchivoController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\IdiomaController;
use App\Http\Controllers\ProfileController;
use App\Livewire\Admin\GestionUsuarios;
use App\Livewire\Admin\ReporteGanancias;
use App\Livewire\Catalizadores\ListaCatalizadores;
use App\Livewire\Catalogo\CatalogoPublico;
use App\Livewire\Catalogo\FichaPublica;
use App\Livewire\Dashboard;
use App\Livewire\Vehiculos\AsignarRecojo;
use App\Livewire\Vehiculos\EnvioJunkCar;
use App\Livewire\Vehiculos\FichaVehiculo;
use App\Livewire\Vehiculos\FormularioVehiculo;
use App\Livewire\Vehiculos\ListaVehiculos;
use Illuminate\Support\Facades\Route;

// Catálogo público: la portada del sitio, sin sesión. Solo muestra los autos
// "Listo para la venta" (Vehicle::scopeEnCatalogo). El personal entra con el
// botón "Iniciar sesión" y sigue llegando al panel como antes.
Route::get('/', CatalogoPublico::class)->name('catalogo');
Route::get('/autos/{vehiculo}', FichaPublica::class)->where('vehiculo', '[0-9]{1,18}')->name('catalogo.ficha');
Route::get('/catalogo/fotos/{foto}', [ArchivoController::class, 'fotoCatalogo'])
    ->whereNumber('foto')
    ->middleware('throttle:240,1')
    ->name('catalogo.foto');

// Página de respaldo del service worker cuando no hay conexión (PWA).
Route::view('/offline', 'offline')->name('offline');

// Cambio de idioma (es/en). Accesible con o sin sesión (también en el login).
Route::get('/idioma/{locale}', [IdiomaController::class, 'cambiar'])
    ->name('idioma.cambiar');

Route::middleware('auth')->group(function () {
    // Panel principal (se conserva el nombre "dashboard" que usa Breeze
    // para las redirecciones posteriores al inicio de sesión).
    Route::get('/panel', Dashboard::class)->name('dashboard');

    // Perfil propio (cualquier usuario autenticado).
    Route::get('/perfil', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/perfil', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/perfil', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// Gestión de usuarios y reportes: exclusivos del Administrador.
Route::middleware(['auth', 'role:admin'])->group(function () {
    Route::get('/usuarios', GestionUsuarios::class)->name('usuarios.index');
    Route::get('/reportes/ganancias', ReporteGanancias::class)->name('reportes.ganancias');
    Route::get('/exportar/ganancias', [ExportController::class, 'ganancias'])->name('exportar.ganancias');
});

// Exportación de vehículos (XLSX/CSV) según permisos del rol.
Route::middleware(['auth', 'permission:exportar datos'])->group(function () {
    Route::get('/exportar/vehiculos/{formato}', [ExportController::class, 'vehiculos'])
        ->whereIn('formato', ['xlsx', 'csv'])
        ->name('exportar.vehiculos');
});

// Vehículos: todas las rutas exigen sesión + permiso "ver vehiculos";
// crear/editar además exigen rol admin. Las policies y los componentes
// Livewire validan de nuevo (defensa en profundidad).
Route::middleware(['auth', 'permission:ver vehiculos'])->group(function () {
    // El listado del inventario exige además "ver inventario": el Gruero
    // trabaja desde su panel y solo abre las fichas que tiene asignadas.
    Route::middleware('permission:ver inventario')->group(function () {
        Route::get('/vehiculos', ListaVehiculos::class)->name('vehiculos.index');
    });

    Route::middleware('role:admin')->group(function () {
        Route::get('/vehiculos/crear', FormularioVehiculo::class)->name('vehiculos.crear');
        Route::get('/vehiculos/{vehiculo}/editar', FormularioVehiculo::class)->name('vehiculos.editar');
    });

    Route::get('/vehiculos/{vehiculo}', FichaVehiculo::class)->name('vehiculos.ficha');
});

// Archivos que suben los usuarios (fotos, documentos y contratos): solo con
// sesión. El controlador vuelve a pedir el permiso de la sección donde se ven.
Route::middleware('auth')->prefix('archivos')->name('archivos.')->group(function () {
    Route::get('/fotos/{foto}', [ArchivoController::class, 'foto'])->whereNumber('foto')->name('foto');
    Route::get('/documentos/{documento}', [ArchivoController::class, 'documento'])->whereNumber('documento')->name('documento');
    Route::get('/contratos/{venta}', [ArchivoController::class, 'contrato'])->whereNumber('venta')->name('contrato');
});

// Asignación de recojo al Gruero (solo Admin).
Route::middleware(['auth', 'permission:asignar recojo'])->group(function () {
    Route::get('/recojos/asignar', AsignarRecojo::class)->name('recojos.asignar');
});

// "Enviar a CAT": registro de catalizadores, su Excel y sus fotos (solo
// Admin). El controlador y el componente vuelven a pedir el permiso.
Route::middleware(['auth', 'permission:gestionar catalizadores'])->group(function () {
    Route::get('/catalizadores', ListaCatalizadores::class)->name('catalizadores.index');
    Route::get('/exportar/catalizadores', [ExportController::class, 'catalizadores'])->name('exportar.catalizadores');
    Route::get('/archivos/catalizadores/{catalizador}', [ArchivoController::class, 'catalizador'])
        ->whereNumber('catalizador')
        ->name('archivos.catalizador');
});

// Envío masivo a Junk car con búsqueda y filtros (solo Admin: es él quien
// decide qué vehículo va a Junk car).
Route::middleware(['auth', 'permission:enviar a junk'])->group(function () {
    Route::get('/junk-car', EnvioJunkCar::class)->name('junk.masivo');
});

require __DIR__.'/auth.php';
