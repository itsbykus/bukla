<?php

namespace App\Http\Controllers;

use App\Legal\LegalDocuments;
use Illuminate\View\View;

/** The platform's legal texts at /yasal/{key} (spec §14). The tenant's customer notice is PublicPageController::privacy. */
final class LegalPageController
{
    public function __invoke(string $key): View
    {
        abort_unless(in_array($key, LegalDocuments::keys('platform'), true), 404);

        return view('legal.page', [
            'title' => LegalDocuments::title($key),
            'version' => LegalDocuments::version($key),
            'text' => LegalDocuments::render($key),
            'back' => null,
        ]);
    }
}
