<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CheckoutRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Models\Product;
use App\Models\ShippingService;
use App\Models\StockMovement;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CheckoutController extends Controller
{
    public function store(CheckoutRequest $request): JsonResponse
    {
        $shipping = ShippingService::whereKey($request->integer('shipping_service_id'))
            ->where('is_active', true)
            ->firstOrFail();

        $order = DB::transaction(function () use ($request, $shipping) {
            $subtotal = 0;
            $preparedItems = [];

            foreach ($request->input('items') as $item) {
                $product = Product::whereKey($item['product_id'])
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->first();

                if (! $product || $product->stock < $item['quantity']) {
                    throw ValidationException::withMessages([
                        'items' => ["Stok produk ID {$item['product_id']} tidak mencukupi."],
                    ]);
                }

                $lineSubtotal = $product->price * $item['quantity'];
                $subtotal += $lineSubtotal;

                $preparedItems[] = [
                    'product' => $product,
                    'quantity' => $item['quantity'],
                    'price' => $product->price,
                    'subtotal' => $lineSubtotal,
                ];
            }

            $generatedCode = 'ORD-'.now()->format('Ymd').'-'.Str::upper(Str::random(6));

            $orderData = [
                'user_id' => $request->user()->id,
                'shipping_service_id' => $shipping->id,
                'status' => 'pending',
                'subtotal' => $subtotal,
                'shipping_cost' => $shipping->cost,
                'total' => $subtotal + $shipping->cost,
                'recipient_name' => $request->string('recipient_name')->toString(),
                'phone' => $request->string('phone')->toString(),
                'address' => $request->string('address')->toString(),
            ];

            if (Schema::hasColumn('orders', 'code')) {
                $orderData['code'] = $generatedCode;
            }
            if (Schema::hasColumn('orders', 'invoice_number')) {
                $orderData['invoice_number'] = $generatedCode;
            }

            $order = Order::forceCreate($orderData);

            foreach ($preparedItems as $row) {
                $itemData = [
                    'product_id' => $row['product']->id,
                    'price' => $row['price'],
                    'quantity' => $row['quantity'],
                    'subtotal' => $row['subtotal'],
                ];

                if (Schema::hasColumn('order_items', 'product_name')) {
                    $itemData['product_name'] = $row['product']->name;
                }

                $order->items()->forceCreate($itemData);

                $row['product']->decrement('stock', $row['quantity']);

                $movementData = [
                    'product_id' => $row['product']->id,
                    'user_id' => $request->user()->id,
                    'type' => 'OUT',
                    'quantity' => $row['quantity'],
                    'note' => 'Pengurangan stok melalui checkout API',
                ];

                if (Schema::hasColumn('stock_movements', 'reference')) {
                    $movementData['reference'] = $generatedCode;
                }

                StockMovement::forceCreate($movementData);
            }

            return $order->load(['items', 'shippingService', 'user']);
        });

        return (new OrderResource($order))
            ->additional(['message' => 'Checkout API berhasil dibuat.'])
            ->response()
            ->setStatusCode(201);
    }
}
