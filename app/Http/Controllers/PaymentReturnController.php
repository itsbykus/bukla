<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Where the provider sends the customer back after the payment form. Completed in Task 7. */
final class PaymentReturnController
{
    public function __invoke(Request $request): RedirectResponse
    {
        return redirect('/', 303);
    }
}
