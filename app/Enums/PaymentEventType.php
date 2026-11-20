<?php

declare(strict_types=1);

namespace App\Enums;

enum PaymentEventType: string
{
    case Initiated = 'initiated';
    case GatewayInitialized = 'gateway_initialized';
    case TransferMarkedMade = 'transfer_marked_made';
    case Renewed = 'renewed';
    case Paid = 'paid';
    case Failed = 'failed';
    case Expired = 'expired';
    case Refunded = 'refunded';
    case WebhookReceived = 'webhook_received';
}
