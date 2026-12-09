<?php

use App\Http\Controllers\TaskController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::post('/tasks/request', [TaskController::class, 'requestTask'])->middleware('auth:sanctum');

Route::get('say-hello', function () {
    return response()->json(['message' => 'Hello, World!']);
});
