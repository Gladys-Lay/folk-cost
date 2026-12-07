<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\DanzaRequest;
use App\Models\Danza;
use Illuminate\Http\JsonResponse;

class DanzaController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(Danza::withCount('vestimentas')->orderBy('nombre')->get());
    }

    public function store(DanzaRequest $request): JsonResponse
    {
        return response()->json(Danza::create($request->validated()), 201);
    }

    public function update(DanzaRequest $request, Danza $danza): JsonResponse
    {
        $danza->update($request->validated());

        return response()->json($danza);
    }

    public function destroy(Danza $danza): JsonResponse
    {
        abort_if($danza->vestimentas()->exists(), 422, 'No se puede eliminar: hay vestimentas de esta danza.');
        $danza->delete();

        return response()->json(['message' => 'Danza eliminada.']);
    }
}
