<?php

use App\Models\Order;
use App\Models\OrderLine;
use App\Models\Product;

$testOrders = Order::where('number', 'like', 'ORD-GRID-%')->get();
OrderLine::whereIn('order_id', $testOrders->modelKeys())->delete();
Order::whereKey($testOrders->modelKeys())->delete();
Product::where('name', 'like', 'Zeta %')->delete();

foreach (json_decode(file_get_contents(__DIR__ . '/orders-backup.json'), true) as $row) {
    Order::whereKey($row['id'])->update(collect($row)->except('id')->all());
}

OrderLine::where('order_id', 1)->delete();
$voluptas = Product::where('name', 'voluptas sint occaecati')->value('id');
OrderLine::insert([
    ['order_id' => 1, 'product_id' => $voluptas, 'description' => 'voluptas sint occaecati', 'quantity' => 1, 'unit_price' => 578.65, 'sort' => 1, 'created_at' => now(), 'updated_at' => now()],
    ['order_id' => 1, 'product_id' => 4, 'description' => 'et aliquam rerum', 'quantity' => 4, 'unit_price' => 362.86, 'sort' => 2, 'created_at' => now(), 'updated_at' => now()],
    ['order_id' => 1, 'product_id' => 8, 'description' => 'sed sunt hic', 'quantity' => 2, 'unit_price' => 42.03, 'sort' => 3, 'created_at' => now(), 'updated_at' => now()],
]);

echo Order::count() . ' orders, ' . OrderLine::where('order_id', 1)->count() . ' lines on order 1, voluptas product ' . ($voluptas ?? 'missing');
