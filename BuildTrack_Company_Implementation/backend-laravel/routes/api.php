<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ProjectController;
use Illuminate\Support\Facades\Http;

Route::prefix('v1')->group(function () {
    Route::get('/health', function () { try { $node = Http::timeout(2)->get(rtrim(config('services.node_api.url'),'/').'/health')->successful() ? 'reachable' : 'unavailable'; } catch (\Throwable $e) { $node = 'unavailable'; } return response()->json(['status'=>'ok','service'=>'buildtrack-laravel','node_api'=>$node]); });
    Route::post('/auth/register',[AuthController::class,'register'])->middleware('throttle:5,1');
    Route::post('/auth/login',[AuthController::class,'login'])->middleware('throttle:10,1');
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/auth/logout',[AuthController::class,'logout']);
        Route::get('/me',[AuthController::class,'me']);
        Route::apiResource('/projects',ProjectController::class);
    });
});
