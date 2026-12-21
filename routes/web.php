<?php

// routes/web.php

use App\Http\Controllers\AttestationController;
use App\Http\Controllers\AvoirController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\CommandeController;
use App\Http\Controllers\ConsultantController;
use App\Http\Controllers\DatabaseScriptController;
use App\Http\Controllers\DevisController;
use App\Http\Controllers\FactureController;
use App\Http\Controllers\FournisseurController;
use App\Http\Controllers\LivraisonController;
use App\Http\Controllers\MissionController;
use App\Http\Controllers\PaiementController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RepartitionController;
use App\Http\Controllers\StatsController;
use Illuminate\Support\Facades\Route;

// Routes publiques (authentification)
Route::get('/', function () {
    return view('welcome');
});

// Routes d'authentification (Breeze)
require __DIR__.'/auth.php';

// Routes protégées par authentification
Route::middleware(['auth'])->group(function () {

    // Dashboard principal
    Route::get('/dashboard', [MissionController::class, 'dashboard'])
        ->name('dashboard');

    // Routes pour les Consultants
    Route::resource('consultants', ConsultantController::class);
    Route::get('consultants/{consultant}/export', [ConsultantController::class, 'export'])
        ->name('consultants.export');

    // Routes pour les Clients
    // Déclarée avant la resource : sinon "clients/{client}" intercepte
    // /clients/check-identification et tente de lier la chaîne comme ID de client.
    Route::get('clients/check-identification', [ClientController::class, 'checkIdentification'])
        ->name('clients.check-identification');
    Route::post('clients/importer', [ClientController::class, 'importer'])
        ->name('clients.importer');
    Route::resource('clients', ClientController::class);

    // Routes pour les Fournisseurs
    Route::resource('fournisseurs', FournisseurController::class);

    // Routes pour les Missions
    // Routes statiques ANCIENNES avant la resource : sinon "missions/{mission}"
    // intercepte "missions/dashboard" et lie "dashboard" comme ID de mission.
    Route::get('missions/dashboard', [MissionController::class, 'dashboard'])
        ->name('missions.dashboard');
    Route::post('missions/calculate-prix-vente', [MissionController::class, 'calculatePrixVente'])
        ->name('missions.calculate-prix-vente');
    Route::post('missions/importer', [MissionController::class, 'importer'])
        ->name('missions.importer');
    Route::resource('missions', MissionController::class);
    Route::get('missions/{mission}/dupliquer', [MissionController::class, 'dupliquer'])
        ->name('missions.dupliquer');

    // Routes pour les Commandes (sous-menu Missions)
    Route::resource('commandes', CommandeController::class);

    // Routes pour les Paiements
    Route::post('paiements/importer', [PaiementController::class, 'importer'])
        ->name('paiements.importer');
    Route::resource('paiements', PaiementController::class);

    // Routes pour les Répartitions
    Route::resource('repartitions', RepartitionController::class);

    // Routes pour les Factures
    Route::post('factures/importer', [FactureController::class, 'importer'])
        ->name('factures.importer');
    Route::post('factures/dispatcher', [FactureController::class, 'dispatcher'])
        ->name('factures.dispatcher');
    Route::get('factures/dispatcher/telecharger/{token}', [FactureController::class, 'dispatcherTelecharger'])
        ->name('factures.dispatcher-telecharger');
    Route::get('factures/dispatcher/telecharger-signes/{token}', [FactureController::class, 'dispatcherTelechargerSignes'])
        ->name('factures.dispatcher-telecharger-signes');
    Route::get('factures/numero-suivant', [FactureController::class, 'numeroSuivant'])
        ->name('factures.numero-suivant');
    Route::get('factures/export', [FactureController::class, 'export'])
        ->name('factures.export');
    Route::get('factures/{facture}/pdf', [FactureController::class, 'pdf'])
        ->name('factures.pdf');
    Route::post('factures/{facture}/marquer-reglee', [FactureController::class, 'marquerReglee'])
        ->name('factures.marquer-reglee');
    Route::get('factures/{facture}/cloner', [FactureController::class, 'cloner'])
        ->name('factures.cloner');
    Route::get('factures/{facture}/cloner-donnees', [FactureController::class, 'clonerDonnees'])
        ->name('factures.cloner-donnees');
    Route::get('factures/non-reglees', [FactureController::class, 'nonReglees'])
        ->name('factures.non-reglees');
    Route::post('factures/notifier', [FactureController::class, 'notifier'])
        ->name('factures.notifier');
    Route::post('factures/synchroniser-missions', [FactureController::class, 'synchroniserMissions'])
        ->name('factures.synchroniser-missions');
    Route::resource('factures', FactureController::class);

    // Routes pour les Bons de Livraison (menu Factures)
    // Déclarées avant la resource : sinon "livraisons/{livraison}" intercepte
    // "livraisons/generation" et tente de lier la chaîne comme ID de livraison.
    Route::get('livraisons/generation', [LivraisonController::class, 'generation'])
        ->name('livraisons.generation');
    Route::post('livraisons/generation', [LivraisonController::class, 'genererEnMasse'])
        ->name('livraisons.generation.store');
    Route::get('livraisons/{livraison}/pdf', [LivraisonController::class, 'pdf'])
        ->name('livraisons.pdf');
    Route::resource('livraisons', LivraisonController::class);

    // Routes pour les Avoirs (menu Comptabilité)
    Route::get('avoirs/facture/{facture}/donnees', [AvoirController::class, 'donnees'])
        ->name('avoirs.donnees');
    Route::get('avoirs/{avoir}/pdf', [AvoirController::class, 'pdf'])
        ->name('avoirs.pdf');
    Route::resource('avoirs', AvoirController::class);

    // Routes pour les Attestations de mission (menu Documents)
    Route::get('attestations/{attestation}/pdf', [AttestationController::class, 'pdf'])
        ->name('attestations.pdf');
    Route::resource('attestations', AttestationController::class);

    // Routes pour les Devis (menu Documents)
    Route::get('devis/{devis}/pdf', [DevisController::class, 'pdf'])
        ->name('devis.pdf');
    Route::resource('devis', DevisController::class)->parameters(['devis' => 'devis']);

    // Routes pour l'exécution de scripts SQL (menu Documents > Database)
    // Réservées aux administrateurs (Gate execute-scripts : is_admin).
    Route::middleware('can:execute-scripts')->prefix('database')->group(function () {
        Route::get('/', [DatabaseScriptController::class, 'index'])
            ->name('database.index');
        Route::post('preview', [DatabaseScriptController::class, 'preview'])
            ->name('database.preview');
        Route::get('{script}/confirmer', [DatabaseScriptController::class, 'confirm'])
            ->name('database.confirm');
        Route::post('{script}/executer', [DatabaseScriptController::class, 'execute'])
            ->name('database.execute');
        Route::get('{script}', [DatabaseScriptController::class, 'show'])
            ->name('database.show');
    });

    // Routes Stats
    Route::get('/stats/prestations-non-declarees', [StatsController::class, 'prestationsNonDeclarees'])
        ->name('stats.prestations-non-declarees');
    Route::get('/stats/prestations-non-declarees/export', [StatsController::class, 'exportPrestationsNonDeclarees'])
        ->name('stats.prestations-non-declarees.export');
    Route::post('/stats/prestations-non-declarees/notifier', [StatsController::class, 'notifierPrestationsNonDeclarees'])
        ->name('stats.prestations-non-declarees.notifier');
    Route::get('/stats/missions-terminees', [StatsController::class, 'missionsTerminees'])
        ->name('stats.missions-terminees');

    // Route pour le profil utilisateur (Breeze)
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// Routes API pour les appels AJAX (optionnel)
Route::middleware(['auth'])->prefix('api')->group(function () {
    Route::get('/consultants/search', [ConsultantController::class, 'search']);
    Route::get('/clients/search', [ClientController::class, 'search']);
    Route::get('/fournisseurs/search', [FournisseurController::class, 'search']);
});
