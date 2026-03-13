<?php

return [
    /*
     * |--------------------------------------------------------------------------
     * | Service Providers
     * |--------------------------------------------------------------------------
     * | Only the providers actually needed for a stateless read-only REST API.
     * | Removed: Broadcasting, Bus, Concurrency, Cookie, Mail, Notifications,
     * |          Pagination, PasswordReset, Queue, Redis, Session, View.
     */
    'providers' => \Illuminate\Support\ServiceProvider::defaultProviders()
        ->except([
            \Illuminate\Broadcasting\BroadcastServiceProvider::class,
            \Illuminate\Bus\BusServiceProvider::class,
            \Illuminate\Concurrency\ConcurrencyServiceProvider::class,
            \Illuminate\Cookie\CookieServiceProvider::class,
            \Illuminate\Mail\MailServiceProvider::class,
            \Illuminate\Notifications\NotificationServiceProvider::class,
            \Illuminate\Pagination\PaginationServiceProvider::class,
            \Illuminate\Auth\Passwords\PasswordResetServiceProvider::class,
            \Illuminate\Queue\QueueServiceProvider::class,
            \Illuminate\Redis\RedisServiceProvider::class,
            \Illuminate\Session\SessionServiceProvider::class,
        ])
        ->toArray(),
];
