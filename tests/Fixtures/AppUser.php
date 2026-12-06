<?php

namespace Odenis\AppKit\Tests\Fixtures;

use Illuminate\Foundation\Auth\User;

class AppUser extends User
{
    protected $table = 'users';

    protected $guarded = [];
}
