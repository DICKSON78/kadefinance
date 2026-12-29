<?php

use App\Http\Controllers\Api\ApiController;
use App\Http\Middleware\ApiAccess;
use App\Http\Middleware\ApiOnce;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API for other systems, /api/v1
|--------------------------------------------------------------------------
| Every request carries a key made under Admin > Connections. A request that
| changes something also carries an Idempotency-Key.
*/

Route::prefix('v1')->name('api.')->middleware('throttle:api')->controller(ApiController::class)->group(function (): void {
    Route::middleware(ApiAccess::class.':read')->group(function (): void {
        Route::get('/me', 'me')->name('me');
        Route::get('/clients', 'clients')->name('clients');
        Route::get('/clients/{number}', 'client')->name('client');
        Route::get('/products', 'products')->name('products');
        Route::get('/loans', 'loans')->name('loans');
        Route::get('/loans/{number}', 'loan')->name('loan');
        Route::get('/loans/{number}/payoff', 'payoff')->name('payoff');
        Route::get('/loans/{number}/payments', 'payments')->name('payments');
        Route::get('/savings', 'savings')->name('savings');
        Route::get('/policies', 'policies')->name('policies');
    });

    Route::post('/clients', 'storeClient')->name('clients.store')->middleware([ApiAccess::class.':clients.write', ApiOnce::class]);
    Route::post('/loans/{number}/payments', 'storePayment')->name('payments.store')->middleware([ApiAccess::class.':payments.write', ApiOnce::class]);
});
