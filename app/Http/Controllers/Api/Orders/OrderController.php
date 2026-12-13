<?php

namespace App\Http\Controllers\Api\Orders;

use App\Http\Controllers\Api\Orders\Services\OrderIndexService;
use App\Http\Controllers\Api\Orders\Services\OrderShowService;
use App\Http\Controllers\Api\Orders\Services\OrderStatusService;
use App\Http\Controllers\Api\Orders\Services\OrderStoreService;
use App\Http\Controllers\Api\Orders\Services\OrderUpdateService;
use App\Http\Controllers\Api\Orders\Services\OrderWorkflowService;
use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class OrderController extends Controller
{
    public function destroy(OrderWorkflowService $service, Request $request, int $id): Response
    {
        $service->delete($id, $request->user()->id);

        return response()->noContent();
    }

    public function orders(Request $request, OrderIndexService $service): LengthAwarePaginator
    {
        return $service->handle($request);
    }

    public function order(OrderShowService $service, int $id): array
    {
        return $service->handle($id);
    }

    public function createOrder(OrderStoreService $service, Request $request): Order
    {
        return $service->handle($request);
    }

    public function status(OrderStatusService $service, Request $request, int $id): Order
    {
        return $service->handle($request, $id);
    }

    public function update(OrderUpdateService $service, Request $request, int $id): Order
    {
        return $service->handle($request, $id);
    }
}
