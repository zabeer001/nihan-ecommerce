<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Services\Content\OurStoryContent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use JsonException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class OurStoryController extends Controller
{
    use ApiResponse;

    public function show(OurStoryContent $content): JsonResponse
    {
        try {
            return $this->successResponse($content->read())->header('Cache-Control', 'private, no-store');
        } catch (JsonException|RuntimeException $exception) {
            report($exception);
            return $this->errorResponse('Our Story content could not be loaded. Please try again.', 503)->header('Cache-Control', 'no-store');
        }
    }

    public function storefront(OurStoryContent $content): JsonResponse
    {
        $response = $this->show($content);
        if ($response->getStatusCode() !== 200) return $response;
        $data = $response->getData(true)['data'];
        abort_unless($data['is_published'], 404);
        unset($data['version']);

        return $this->successResponse($data)->header('Cache-Control', 'no-store');
    }

    public function update(Request $request, OurStoryContent $content): JsonResponse
    {
        $data = $request->validate(OurStoryContent::rules() + ['version' => 'required|string|size:64|regex:/\A[a-f0-9]+\z/']);
        try {
            return $this->successResponse($content->save($data, $data['version']), 'Our Story saved.')
                ->header('Cache-Control', 'private, no-store');
        } catch (HttpExceptionInterface $exception) {
            throw $exception;
        } catch (JsonException|RuntimeException $exception) {
            report($exception);
            return $this->errorResponse('Our Story could not be saved. Your changes have not been published.', 503);
        }
    }
}
