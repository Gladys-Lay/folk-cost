<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Sirve las fotos subidas (storage/app/public). Así no hace falta "php artisan storage:link". */
class ImagenController extends Controller
{
    public function __invoke(string $ruta): StreamedResponse
    {
        abort_if(str_contains($ruta, '..') || ! Storage::disk('public')->exists($ruta), 404);

        return Storage::disk('public')->response($ruta, null, ['Cache-Control' => 'public, max-age=86400']);
    }
}
