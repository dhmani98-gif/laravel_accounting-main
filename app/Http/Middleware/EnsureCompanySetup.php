<?php

namespace App\Http\Middleware;

use App\Support\CompanyContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Redirect;

class EnsureCompanySetup
{
    public function __construct(private readonly CompanyContext $companyContext)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        
        if (!$user || !$user->company_id) {
            return Redirect::route('setup.company')
                ->with('warning', 'يرجى إنشاء شركة أولاً');
        }

        $this->companyContext->set((int) $user->company_id);

        try {
            return $next($request);
        } finally {
            $this->companyContext->clear();
        }
    }
}
