<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\BancoDemo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/webhooks/banco — aviso de pago del banco (simulado).
 * Cuerpo: JSON del evento. Cabecera X-Banco-Firma: HMAC-SHA256 del cuerpo con el secreto compartido.
 */
class WebhookBancoController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $r = BancoDemo::recibirWebhook($request->getContent(), $request->header('X-Banco-Firma'));

        return response()->json($r, $r['ok'] ? 200 : 422);
    }
}
