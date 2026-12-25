<?php

namespace Durai\TeamChat;

use Durai\TeamChat\Contracts\ChatHost;
use Durai\TeamChat\Http\Middleware\BlockUnsafeUploads;
use Durai\TeamChat\Support\DefaultHost;
use Durai\TeamChat\Support\WordFilter;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;

class TeamChatServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/team-chat.php', 'team-chat');
        $this->app->singleton(WordFilter::class, fn () => WordFilter::fromConfig());
        $this->app->singleton(ChatHost::class, fn ($app) => $app->make(config('team-chat.host', DefaultHost::class)));
    }

    public function boot(Router $router): void
    {
        $this->loadJsonTranslationsFrom(__DIR__ . '/../lang');
        $this->loadRoutesFrom(__DIR__ . '/../routes/web.php');
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'team-chat');
        $this->publishes([__DIR__ . '/../config/team-chat.php' => config_path('team-chat.php')], 'team-chat-config');
        $this->publishes([__DIR__ . '/../resources/words' => resource_path('team-chat/words')], 'team-chat-words');
        $this->publishes([__DIR__ . '/../resources/views' => resource_path('views/vendor/team-chat')], 'team-chat-views');

        $router->aliasMiddleware('team-chat.safe-uploads', BlockUnsafeUploads::class);
        // through the HTTP kernel: it re-syncs its own groups onto the router, which would drop a router-only push
        if (config('team-chat.global_upload_guard.enabled', true)) {
            $kernel = $this->app->make(HttpKernel::class);
            if (method_exists($kernel, 'appendMiddlewareToGroup')) {
                $kernel->appendMiddlewareToGroup('web', BlockUnsafeUploads::class);
            }
        }
    }
}
