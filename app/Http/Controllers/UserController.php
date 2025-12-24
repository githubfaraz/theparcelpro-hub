<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;

class UserController extends Controller
{
    /**
     * Return the authenticated user.
     */
    public function user(Request $request)
    {
        return $request->user();
    }
}