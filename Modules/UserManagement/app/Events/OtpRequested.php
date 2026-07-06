<?php

namespace Modules\UserManagement\Events;

use Illuminate\Foundation\Events\Dispatchable;

class OtpRequested
{
    use Dispatchable;

    public function __construct(
        public string $email,
        public string $usage,
    ) {}
}
