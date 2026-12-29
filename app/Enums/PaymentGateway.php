<?php

namespace App\Enums;

enum PaymentGateway: string
{
    case Esewa = 'esewa';
    case Khalti = 'khalti';
    case Cash = 'cash';
}
