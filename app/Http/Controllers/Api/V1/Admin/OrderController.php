<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class OrderController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $orders = Order::latest()->get();

        return OrderResource::collection($orders);
    }

    public function stats(): JsonResponse
    {
        $totalOrders = Order::count();
        $totalRevenue = (float) Order::whereIn('status', ['confirmed', 'processed', 'shipped', 'completed'])
            ->sum('grand_total');

        $byStatus = [
            'pending' => Order::where('status', 'pending')->count(),
            'confirmed' => Order::where('status', 'confirmed')->count(),
            'processed' => Order::where('status', 'processed')->count(),
            'shipped' => Order::where('status', 'shipped')->count(),
            'completed' => Order::where('status', 'completed')->count(),
            'cancelled' => Order::where('status', 'cancelled')->count(),
        ];

        return response()->json([
            'data' => [
                'total_orders' => $totalOrders,
                'total_revenue' => $totalRevenue,
                'by_status' => $byStatus,
            ],
        ]);
    }

    public function show(Order $order): OrderResource
    {
        return new OrderResource($order);
    }

    public function confirm(Order $order): OrderResource|JsonResponse
    {
        if ($order->status !== 'pending') {
            return response()->json([
                'message' => "Order dengan status '{$order->status}' tidak dapat dikonfirmasi.",
            ], 409);
        }

        $order->update([
            'status' => 'confirmed',
        ]);

        return new OrderResource($order->fresh());
    }

    public function updateStatus(Request $request, Order $order): OrderResource|JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:processed,shipped,completed'],
        ]);

        $nextStatus = $validated['status'];

        $allowedTransitions = [
            'confirmed' => 'processed',
            'processed' => 'shipped',
            'shipped' => 'completed',
        ];

        if (($allowedTransitions[$order->status] ?? null) !== $nextStatus) {
            return response()->json([
                'message' => "Transisi status dari '{$order->status}' ke '{$nextStatus}' tidak valid.",
            ], 409);
        }

        $order->update([
            'status' => $nextStatus,
        ]);

        return new OrderResource($order->fresh());
    }

    public function cancel(Order $order): OrderResource|JsonResponse
    {
        if (in_array($order->status, ['shipped', 'completed', 'cancelled'], true)) {
            return response()->json([
                'message' => "Order dengan status '{$order->status}' tidak dapat dibatalkan.",
            ], 409);
        }

        $order->update([
            'status' => 'cancelled',
        ]);

        return new OrderResource($order->fresh());
    }
}
