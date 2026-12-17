<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Auth\AuthContract;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuthContract $authService,
    ) {}
}
