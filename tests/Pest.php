<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Foundation\Testing\WithCachedCommands;
use Illuminate\Foundation\Testing\WithCachedConfig;
use Illuminate\Foundation\Testing\WithCachedConnections;
use Illuminate\Foundation\Testing\WithCachedEvents;
use Illuminate\Foundation\Testing\WithCachedRoutes;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\ResponseCache\Facades\ResponseCache;
use Tests\CreatesApplication;

expect()
    ->extend('toBeSameModel', fn (Model $model) => $this->is($model)->toBeTrue());

uses(
    TestCase::class,
    CreatesApplication::class,
    RefreshDatabase::class,
    WithCachedCommands::class,
    WithCachedConfig::class,
    WithCachedConnections::class,
    WithCachedEvents::class,
    WithCachedRoutes::class,
)
    ->beforeEach(function () {
        // Make sure we do not run on production
        throw_if(app()->environment() === 'production');

        // Fake instances
        Bus::fake();
        Mail::fake();
        Notification::fake();
        Queue::fake();
        Storage::fake();

        // RefreshDatabase rolls back between tests, but the response cache
        // store lives outside that transaction — without this, a route
        // cached by one test (e.g. every ProjectControllerTest case hits
        // the same /test-project URL) leaks its stale response into every
        // later test against that same URL.
        ResponseCache::clear();

        // Setup database
        $this->seed();
    })
    ->in(__DIR__);
