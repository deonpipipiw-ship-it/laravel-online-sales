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

            $order = Order::create([
                'user_id' => $request->user()->id,
                'shipping_service_id' => $shipping->id,
                'shipping_courier' => '',
                'shipping_service' => '',
                'code' => 'ORD-' . strtoupper(uniqid()),
                'invoice_number' => 'INV-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)),
                'status' => 'pending',
                'subtotal' => $subtotal,
                'shipping_cost' => $shipping->cost,
                'total' => $subtotal + $shipping->cost,
                'grand_total' => $subtotal + $shipping->cost,
                'ordered_at' => now(),
                'recipient_name' => $request->string('recipient_name')->toString(),
                'phone' => $request->string('phone')->toString(),
                'address' => $request->string('address')->toString(),
            ]);

            foreach ($preparedItems as $row) {
                $order->items()->create([
                    'product_id' => $row['product']->id,
                    'product_name' => $row['product']->name,
                    'price' => $row['price'],
                    'quantity' => $row['quantity'],
                    'subtotal' => $row['subtotal'],
                ]);

                $row['product']->decrement('stock', $row['quantity']);

                StockMovement::create([
                    'product_id' => $row['product']->id,
                    'user_id' => $request->user()->id,
                    'type' => 'OUT',
                    'quantity' => $row['quantity'],
                    'reference' => $order->invoice_number,
                    'note' => 'Pengurangan stok melalui checkout API',
                    'movement_at' => now(),
                ]);
            }

            return $order->load(['items', 'shippingService', 'user']);
        });

        return (new OrderResource($order))
            ->additional(['message' => 'Checkout API berhasil dibuat.'])
            ->response()
            ->setStatusCode(201);
    }
}
