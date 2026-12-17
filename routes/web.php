<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Portal\PortalController;
use App\Http\Controllers\Pro\FoodController;
use App\Http\Controllers\Pro\LabController;
use App\Http\Controllers\Pro\MenuController;
use App\Http\Controllers\Pro\PatientController;
use App\Http\Controllers\Pro\PortalAdminController;
use App\Http\Controllers\Pro\PrescriptionController;
use App\Http\Controllers\Pro\VisitController;
use Illuminate\Support\Facades\Route;

// Pagina pubblica raggiunta dal QR code della stampa: spiega come installare l'app sul telefono.
Route::view('/installa', 'install')->name('install');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:20,1');
    Route::get('/invito/{token}', [AuthController::class, 'showInvitation'])->name('invitation.show');
    Route::post('/invito/{token}', [AuthController::class, 'acceptInvitation'])->middleware('throttle:10,1');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/mfa', [AuthController::class, 'mfaChallenge'])->name('mfa.challenge');
    Route::post('/mfa', [AuthController::class, 'mfaVerify'])->middleware('throttle:10,1');
});

Route::middleware(['auth', 'mfa'])->group(function () {
    Route::get('/', [AuthController::class, 'home']);
    Route::get('/prescrizioni/{publicId}/stampa', [PrescriptionController::class, 'print'])->name('prescriptions.print');

    // --- Area professionista -------------------------------------------------------
    Route::middleware('role:professional')->group(function () {
        Route::get('/home', [PatientController::class, 'home'])->name('pro.home');
        Route::get('/mfa/setup', [AuthController::class, 'mfaSetup'])->name('mfa.setup');
        Route::get('/studio', [\App\Http\Controllers\Pro\StudioController::class, 'edit'])->name('studio.edit');
        Route::patch('/studio', [\App\Http\Controllers\Pro\StudioController::class, 'update'])->name('studio.update');
        Route::post('/mfa/setup', [AuthController::class, 'mfaEnable']);

        Route::get('/patients', [PatientController::class, 'index'])->name('patients.index');
        Route::get('/patients/create', [PatientController::class, 'create'])->name('patients.create');
        Route::post('/patients', [PatientController::class, 'store'])->name('patients.store');
        Route::get('/patients/{patient}', [PatientController::class, 'show'])->name('patients.show');
        Route::patch('/patients/{patient}', [PatientController::class, 'update'])->name('patients.update');
        Route::post('/patients/{patient}/therapies', [PatientController::class, 'storeTherapy'])->name('therapies.store');
        Route::get('/patients/{patient}/visits/create', [PatientController::class, 'newVisit'])->name('visits.create');
        Route::post('/patients/{patient}/visits', [VisitController::class, 'store'])->name('visits.store');
        Route::patch('/visits/{visit}/weight', [VisitController::class, 'correct'])->name('visits.correct');
        Route::post('/periods/{period}/events', [VisitController::class, 'storeEvent'])->name('periods.events');
        Route::patch('/periods/{period}/comparison', [VisitController::class, 'comparison'])->name('periods.comparison');
        Route::post('/patients/{patient}/lab-reports', [LabController::class, 'store'])->name('lab-reports.store');
        Route::post('/patients/{patient}/lab-reports/read', [LabController::class, 'read'])->middleware('throttle:20,1')->name('lab-reports.read');
        Route::post('/patients/{patient}/invitations', [PortalAdminController::class, 'invite'])->name('patients.invite');
        Route::delete('/patients/{patient}/account', [PortalAdminController::class, 'revoke'])->name('patients.revoke');
        Route::post('/patients/{patient}/goals', [PortalAdminController::class, 'goals'])->name('patients.goals');
        Route::get('/patients/{patient}/documenti/informativa-privacy.pdf', [\App\Http\Controllers\Pro\ConsentFormController::class, 'privacy'])->name('patients.privacy-form');
        Route::get('/patients/{patient}/documenti/consenso-informato.pdf', [\App\Http\Controllers\Pro\ConsentFormController::class, 'consent'])->name('patients.consent-form');
        Route::get('/allegati/{attachment}', [\App\Http\Controllers\Pro\AttachmentController::class, 'show'])->name('attachments.show');
        Route::post('/patients/{patient}/acknowledgements', [PortalAdminController::class, 'acknowledge'])->name('patients.acknowledge');
        Route::patch('/patient-events/{event}/review', [PortalAdminController::class, 'reviewEvent'])->name('patient-events.review');

        Route::get('/menus', [MenuController::class, 'index'])->name('menus.index');
        Route::post('/menus', [MenuController::class, 'store'])->name('menus.store');
        Route::post('/menus/{menu}/versions', [MenuController::class, 'newVersion'])->name('menus.versions');
        Route::post('/menus/{menu}/archive', [MenuController::class, 'archive'])->name('menus.archive');
        Route::get('/menu-versions/{version}', [MenuController::class, 'edit'])->name('menu-versions.edit');
        Route::put('/menu-versions/{version}', [MenuController::class, 'update'])->name('menu-versions.update');
        Route::post('/menu-versions/{version}/publish', [MenuController::class, 'publish'])->name('menu-versions.publish');
        Route::post('/menu-versions/{version}/duplicate', [MenuController::class, 'duplicate'])->name('menu-versions.duplicate');

        Route::get('/foods', [FoodController::class, 'index'])->name('foods.index');
        Route::post('/foods', [FoodController::class, 'store'])->name('foods.store');
        Route::patch('/foods/{food}', [FoodController::class, 'update'])->name('foods.update');
        Route::post('/foods/{food}/merge', [FoodController::class, 'merge'])->name('foods.merge');
        Route::delete('/foods/{food}', [FoodController::class, 'destroy'])->name('foods.destroy');
    });

    // --- Portale paziente ---------------------------------------------------------------
    Route::middleware('role:patient')->prefix('me')->name('me.')->group(function () {
        Route::get('/today', [PortalController::class, 'today'])->name('today');
        Route::get('/diet', [PortalController::class, 'diet'])->name('diet');
        Route::get('/progress', [PortalController::class, 'progress'])->name('progress');
        Route::get('/profile', [PortalController::class, 'profile'])->name('profile');
        Route::put('/meals/{meal}/log', [PortalController::class, 'logMeal'])->name('meals.log');
        Route::delete('/meals/{meal}/log', [PortalController::class, 'voidMeal'])->name('meals.void');
        Route::post('/hydration', [PortalController::class, 'addWater'])->name('hydration.store');
        Route::delete('/hydration/{log}', [PortalController::class, 'voidWater'])->name('hydration.void');
        Route::post('/events', [PortalController::class, 'addEvent'])->name('events.store');
        Route::post('/weights', [PortalController::class, 'addWeight'])->name('weights.store');
        Route::put('/notification-preferences', [PortalController::class, 'savePreferences'])->name('preferences');
        Route::post('/notifications/read', [PortalController::class, 'readNotifications'])->name('notifications.read');
        Route::post('/push-subscriptions', [PortalController::class, 'storePushSubscription'])->name('push.store');
        Route::delete('/push-subscriptions', [PortalController::class, 'destroyPushSubscription'])->name('push.destroy');
        Route::post('/devices/withings/connect', [PortalController::class, 'connectWithings'])->name('devices.withings.connect');
        Route::get('/devices/withings/callback', [PortalController::class, 'withingsCallback'])->name('devices.withings.callback');
        Route::delete('/devices/{connection}', [PortalController::class, 'disconnectDevice'])->name('devices.destroy');
    });
});
