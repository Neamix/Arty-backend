<?php

namespace Modules\UserManagement\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\UserManagement\Events\OtpRequested;
use Modules\UserManagement\Events\UserRegistered;
use Modules\UserManagement\Events\WorkspaceInvitationCreated;
use Modules\UserManagement\Listeners\SendOtpListener;
use Modules\UserManagement\Listeners\SendWelcomeEmailListener;
use Modules\UserManagement\Listeners\SendWorkspaceInvitationListener;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event handler mappings for the application.
     *
     * @var array<string, array<int, string>>
     */
    protected $listen = [
        OtpRequested::class => [
            SendOtpListener::class,
        ],
        UserRegistered::class => [
            SendWelcomeEmailListener::class,
        ],
        WorkspaceInvitationCreated::class => [
            SendWorkspaceInvitationListener::class,
        ],
    ];

    /**
     * Indicates if events should be discovered.
     *
     * @var bool
     */
    protected static $shouldDiscoverEvents = false;
}
