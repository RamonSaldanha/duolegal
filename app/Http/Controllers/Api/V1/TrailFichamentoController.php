<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\FichamentoController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Fichamento para o app. Os dados são os da web, mais `summary_blocks` (o resumo em blocos, para
 * o app desenhar e fazer a leitura guiada); o `finish` é o da web, herdado.
 */
class TrailFichamentoController extends FichamentoController
{
    /** GET /v1/trail/fichamentos/{fichamento} */
    public function fichamento(Request $request, string $fichamento): JsonResponse
    {
        $payload = $this->fichamentoPayload($request->user(), $fichamento, withBlocks: true);

        return is_array($payload) ? response()->json($payload) : TrailController::refusal($payload);
    }
}
