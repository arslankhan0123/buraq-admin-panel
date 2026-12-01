<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use Illuminate\View\View;
use Throwable;

class HomeController extends Controller
{
    public function __invoke(): View
    {
        try {
            $plans = Plan::where('is_active', true)->orderBy('price')->take(3)->get();
        } catch (Throwable) {
            $plans = collect(); // database not migrated yet
        }

        return view('welcome', compact('plans'));
    }
}
