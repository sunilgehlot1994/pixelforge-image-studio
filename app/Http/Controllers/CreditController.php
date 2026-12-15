<?php

namespace App\Http\Controllers;

use App\Services\WalletService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CreditController
{
    public function purchase(Request $request, WalletService $wallet): RedirectResponse
    {
        $wallet->purchase($request->user());

        return back();
    }
}
