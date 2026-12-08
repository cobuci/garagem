<?php

namespace App\Ai\Support;

use App\Enums\PaymentMethod;
use Illuminate\Support\Carbon;

final class ChatPresentation
{
    public static function date(?string $value): ?string
    {
        return $value === null ? null : Carbon::parse($value)->format('d-m-Y');
    }

    public static function dateTime(?string $value): ?string
    {
        return $value === null ? null : Carbon::parse($value)->format('d-m-Y H:i');
    }

    public static function paymentMethod(?string $value): ?string
    {
        return $value === null ? null : PaymentMethod::fromRaw($value)->label();
    }

    public static function saleStatus(?string $value): ?string
    {
        return in_array($value, ['paid', 'pending', 'cancelled', 'gift'], true)
            ? __('chat.' . $value, [], 'pt_BR')
            : $value;
    }

    public static function monthYear(string $value): string
    {
        if (! preg_match('/^(\d{4})-(\d{2})$/', $value, $matches)) {
            return $value;
        }

        return ucfirst(Carbon::createFromFormat('!Y-m', $value)->locale('pt_BR')->translatedFormat('F/Y'));
    }
}
