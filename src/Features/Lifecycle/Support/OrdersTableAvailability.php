<?php

declare(strict_types=1);

namespace AIArmada\Vouchers\Features\Lifecycle\Support;

use AIArmada\Orders\Models\Order;

final class OrdersTableAvailability
{
    /** @var array<string, bool> */
    private array $available = [];

    public function check(): bool
    {
        if (! class_exists(Order::class)) {
            return false;
        }

        $order = new Order;
        $connection = $order->getConnection();
        $key = $connection->getName() . ':' . $order->getTable();

        return $this->available[$key] ??= $connection->getSchemaBuilder()->hasTable($order->getTable());
    }
}
