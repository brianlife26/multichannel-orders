<?php

namespace Database\Factories;

use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'order_no' => 'MO'.fake()->unique()->numerify('##########'),
            'channel' => 'website',
            'channel_order_no' => null,
            'status' => 'pending',
            'payment_status' => 'unpaid',
            'shipping_status' => 'pending',
            'recipient_name' => fake('zh_TW')->name(),
            'recipient_phone' => fake()->numerify('09########'),
            'recipient_email' => fake()->safeEmail(),
            'total' => 0,
        ];
    }

    /** 指定通路；蝦皮、momo 訂單帶通路自己的訂單號。 */
    public function channel(string $channel): static
    {
        return $this->state(fn (array $attributes) => [
            'channel' => $channel,
            'channel_order_no' => $channel === 'website'
                ? null
                : strtoupper($channel).fake()->unique()->numerify('########'),
        ]);
    }

    public function status(string $status): static
    {
        return $this->state(fn (array $attributes) => ['status' => $status]);
    }
}
