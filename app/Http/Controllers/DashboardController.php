<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/** Dashboard member (Fase 1: info dasar; poin & promo menyusul fase berikutnya). */
class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        return view('dashboard.index', [
            'user' => $request->user(),
        ]);
    }
}
