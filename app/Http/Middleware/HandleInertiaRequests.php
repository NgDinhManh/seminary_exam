<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'accountName' => fn (): ?string => $request->user()?->name,
            'notification' => fn (): ?array => $request->session()->has('notice') ? [
                'type' => $request->session()->get('notice_type', 'success'),
                'message' => $request->session()->get('notice'),
            ] : null,
        ];
    }
}
