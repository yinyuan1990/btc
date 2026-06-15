<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class DingoRouteServiceProvider extends ServiceProvider
{
    public function boot()
    {
        $api = app('Dingo\Api\Routing\Router');
        
        \Log::info('DingoRouteServiceProvider boot - loading admin routes');
        
        // 加载admin路由
        require base_path('routes/admin.php');
        
        \Log::info('DingoRouteServiceProvider boot - admin routes loaded');
    }
}
