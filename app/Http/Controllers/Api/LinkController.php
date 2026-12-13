<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\Link;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LinkController extends Controller
{
    use ApiResponse;

    public function index(): JsonResponse
    {
        return $this->successResponse(Link::orderBy('id')->get());
    }

    public function storefront(): JsonResponse
    {
        return $this->successResponse(Link::where('show', true)->orderBy('id')->get(['id', 'label', 'url']))
            ->header('Cache-Control', 'no-store');
    }

    public function store(Request $request): JsonResponse
    {
        return $this->successResponse(Link::create($this->validated($request)), 'Link added.', 201);
    }

    public function update(Request $request, Link $link): JsonResponse
    {
        $link->update($this->validated($request));

        return $this->successResponse($link, 'Link saved.');
    }

    public function destroy(Link $link): JsonResponse
    {
        $link->delete();

        return $this->successResponse(null, 'Link deleted.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'label' => 'required|string|max:100',
            'url' => 'required|string|max:2048|url:http,https',
            'show' => 'required|boolean',
        ]);
    }
}
