<?php

use App\Http\Controllers\CrashReportController;
use App\Http\Controllers\IgnoredTraceFragmentController;
use App\Http\Controllers\WynntilsOAuthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/', static function () {
    return ['Laravel' => app()->version()];
});

if (config('app.debug') !== false) {
    Route::get('/phpinfo', static function () {
        return phpinfo();
    });
}

Route::get('oauth/{provider}', [WynntilsOAuthController::class, 'redirectToProvider'])->name('oauth.redirect');
Route::get('oauth/{provider}/callback', [WynntilsOAuthController::class, 'handleProviderCallback'])->name('oauth.callback');

Route::prefix('crash')->middleware(['auth', 'staff'])->group(static function () {
    Route::get('/', [CrashReportController::class, 'index'])->name('crash.index');
    Route::get('view/{crashReport}', [CrashReportController::class, 'view'])->name('crash.view');
    Route::get('combined/{combinedCrashReport}', [CrashReportController::class, 'viewCombined'])->name('crash.combined.view');
    Route::put('combined/{combinedCrashReport}/handled', [CrashReportController::class, 'setHandled'])->name('crash.handled');
    Route::put('combined/{combinedCrashReport}/muted', [CrashReportController::class, 'setMuted'])->name('crash.muted');
    Route::put('combined/{combinedCrashReport}/comment', [CrashReportController::class, 'addComment'])->name('crash.comment');
    Route::delete('combined/{combinedCrashReport}/comment', [CrashReportController::class, 'deleteComment'])->name('crash.comment.delete');
    Route::post('combined/{combinedCrashReport}/merge', [CrashReportController::class, 'merge'])->name('crash.combined.merge');
    Route::post('combined/{combinedCrashReport}/split', [CrashReportController::class, 'split'])->name('crash.combined.split');
    Route::delete('combined/{combinedCrashReport}', [CrashReportController::class, 'destroy'])->name('crash.combined.delete');
    Route::post('actions/{crashReportAction}/undo', [CrashReportController::class, 'undo'])->name('crash.action.undo');
    Route::get('ignored', [IgnoredTraceFragmentController::class, 'index'])->name('crash.ignored.index');
    Route::post('ignored', [IgnoredTraceFragmentController::class, 'store'])->name('crash.ignored.store');
    Route::delete('ignored/{ignoredTraceFragment}', [IgnoredTraceFragmentController::class, 'destroy'])->name('crash.ignored.destroy');
});

Route::prefix('auth')->name('auth.')->group(static function () {
    Route::middleware('guest')->group(function () {
        Route::view('login', 'auth.login')->name('login');
    });

    Route::middleware('auth')->group(function () {
        Route::post('logout', static function () {
            auth()->logout();

            return redirect()->route('auth.login');
        })->name('logout');
    });
});

Route::fallback(static function () {
    return response()->json(['message' => 'Not found.'], 404);
});
