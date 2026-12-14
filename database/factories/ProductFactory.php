<?php

namespace Database\Factories;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'sku' => 'SKU-'.fake()->unique()->numerify('#####'),
            'name' => fake()->randomElement(['帆布托特包', '保溫杯', '手工皂', '香氛蠟燭', '亞麻抱枕套']).' '.fake()->numerify('##號'),
            'price' => fake()->numberBetween(2, 60) * 50,
            'stock' => fake()->numberBetween(10, 100),
            'low_stock_threshold' => 5,
        ];
    }

    public function stock(int $stock): static
    {
        return $this->state(fn (array $attributes) => ['stock' => $stock]);
    }
}
