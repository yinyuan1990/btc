<?php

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

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});
Route::get('/kline', function () {
    return view('kline');
});
Route::get('/data', 'HomeController@data');

// 自定义广播认证路由（支持多guard）
Route::match(['get', 'post'], '/broadcasting/auth', 'Api\BroadcastingAuthController@authenticate');

Route::any('test', 'TestController@home');
Route::view('ws', 'ws');
Route::post('hook_deploy', 'WebHook@deploy');

// ==================== 截图上传中转（公共接口，无需认证） ====================
Route::prefix('screenshot')->group(function () {
    Route::get('Isconfig', 'Api\ScreenshotProxyController@isConfig');
    Route::post('configOne', 'Api\ScreenshotProxyController@configOne');
    Route::post('config2', 'Api\ScreenshotProxyController@config2');
});

// 测试 API 路由
Route::get('/test-api-routes', function () {
    $routes = [];
    foreach (Route::getRoutes() as $route) {
        if (str_contains($route->uri(), 'admin/login')) {
            $routes[] = [
                'method' => implode('|', $route->methods()),
                'uri' => $route->uri(),
                'action' => $route->getActionName(),
            ];
        }
    }
    return response()->json([
        'message' => 'API Routes Test',
        'admin_login_routes' => $routes,
        'total_routes' => count(Route::getRoutes()),
    ]);
});
