<?php

namespace App\Http\Requests\Concerns;

use App\Http\Requests\QrCartRequest;
use App\Models\Product;
use App\Models\ProductBundle;
use App\Models\ProductBundleItem;
use App\Models\Setting;
use Illuminate\Validation\Validator;

/**
 * Enforces per-line quantity limits: tracked-inventory items are capped at
 * their available stock, while untracked items use the admin setting.
 */
trait ValidatesOrderLineQuantities
{
    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $lines = $this->input('items', []);

                if (! is_array($lines) || $lines === []) {
                    return;
                }

                $products = Product::with('inventory')
                    ->whereKey(collect($lines)->where('type', 'product')->pluck('id'))
                    ->get()
                    ->keyBy('id');

                $bundles = ProductBundle::with('items.product.inventory')
                    ->whereKey(collect($lines)->where('type', 'bundle')->pluck('id'))
                    ->get()
                    ->keyBy('id');

                $maxNonStock = (int) Setting::get('max_quantity_per_item');

                foreach ($lines as $index => $line) {
                    if ($validator->errors()->hasAny(["items.{$index}.type", "items.{$index}.id", "items.{$index}.quantity"])) {
                        continue;
                    }

                    $quantity = (int) ($line['quantity'] ?? 0);

                    if (($line['type'] ?? null) === 'bundle') {
                        $bundle = $bundles->get((int) ($line['id'] ?? 0));

                        if (! $bundle) {
                            continue;
                        }

                        $bundleStock = $bundle->items
                            ->filter(fn (ProductBundleItem $item): bool => $item->product?->inventory !== null)
                            ->map(fn (ProductBundleItem $item): int => intdiv(max(0, $item->product->inventory->availableQuantity()), max(1, $item->quantity)))
                            ->min();

                        if ($bundleStock !== null) {
                            if ($this instanceof QrCartRequest && $quantity > $bundleStock) {
                                $validator->errors()->add(
                                    "items.{$index}.quantity",
                                    $bundleStock > 0
                                        ? "Combo “{$bundle->name}” chỉ còn {$bundleStock}."
                                        : "Combo “{$bundle->name}” đã hết hàng."
                                );
                            }
                        } elseif ($quantity > $maxNonStock) {
                            $validator->errors()->add(
                                "items.{$index}.quantity",
                                "Combo “{$bundle->name}” chỉ được gọi tối đa {$maxNonStock} phần."
                            );
                        }

                        continue;
                    }

                    $product = $products->get((int) ($line['id'] ?? 0));

                    if (! $product) {
                        continue;
                    }

                    if ($product->inventory !== null) {
                        $stock = max(0, $product->inventory->availableQuantity());

                        if ($this instanceof QrCartRequest && $quantity > $stock) {
                            $validator->errors()->add(
                                "items.{$index}.quantity",
                                $stock > 0
                                    ? "“{$product->name}” chỉ còn {$stock}."
                                    : "“{$product->name}” đã hết hàng."
                            );
                        }
                    } elseif ($quantity > $maxNonStock) {
                        $validator->errors()->add(
                            "items.{$index}.quantity",
                            "“{$product->name}” chỉ được gọi tối đa {$maxNonStock} phần."
                        );
                    }
                }
            },
        ];
    }
}
