<?php

namespace App\WebSocket;

use BeyondCode\LaravelWebSockets\Apps\App;
use BeyondCode\LaravelWebSockets\Apps\AppProvider;
use Illuminate\Support\Facades\Log;

class DebugAppProvider implements AppProvider
{
    protected $apps = [];

    public function __construct()
    {
        // 硬编码app配置
        $this->apps = [
            new App(
                'escrow-app',
                'escrow-key',
                'escrow-secret'
            )
        ];
        
        Log::info('DebugAppProvider initialized with apps:', [
            'count' => count($this->apps),
            'apps' => array_map(fn($app) => [
                'id' => $app->id,
                'key' => $app->key,
            ], $this->apps)
        ]);
    }

    public function all(): array
    {
        Log::info('DebugAppProvider::all() called, returning ' . count($this->apps) . ' apps');
        return $this->apps;
    }

    public function findById($appId): ?App
    {
        Log::info('DebugAppProvider::findById() called', ['appId' => $appId]);
        
        foreach ($this->apps as $app) {
            if ($app->id === $appId) {
                Log::info('Found app by ID', ['appId' => $appId]);
                return $app;
            }
        }
        
        Log::warning('App not found by ID', ['appId' => $appId]);
        return null;
    }

    public function findByKey(string $appKey): ?App
    {
        Log::info('DebugAppProvider::findByKey() called', ['appKey' => $appKey]);
        
        foreach ($this->apps as $app) {
            if ($app->key === $appKey) {
                Log::info('Found app by key', ['appKey' => $appKey, 'appId' => $app->id]);
                return $app;
            }
        }
        
        Log::warning('App not found by key', ['appKey' => $appKey]);
        return null;
    }

    public function findBySecret(string $appSecret): ?App
    {
        Log::info('DebugAppProvider::findBySecret() called');
        
        foreach ($this->apps as $app) {
            if ($app->secret === $appSecret) {
                Log::info('Found app by secret');
                return $app;
            }
        }
        
        Log::warning('App not found by secret');
        return null;
    }
}
