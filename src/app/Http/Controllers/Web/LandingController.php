<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Tenancy\TenantManager;
use Illuminate\Http\Request;

class LandingController extends Controller
{
    public function __invoke(Request $request, TenantManager $tenants)
    {
        if ($tenants->tenant()) {
            return redirect()->route($request->user() ? 'panel' : 'login');
        }

        return view('landing', ['tenants' => Tenant::orderBy('name')->get()]);
    }
}
