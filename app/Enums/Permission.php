<?php

namespace App\Enums;

/** Areas an owner can open to a staff member. Each has a "manage-<value>" gate. */
enum Permission: string
{
    case Products = 'products';
    case Orders = 'orders';
    case Refunds = 'refunds';
    case Pages = 'pages';
    case Settings = 'settings';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
