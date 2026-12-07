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
        return match ($value) {
            'paid'      => 'Paga',
            'pending'   => 'Pendente',
            'cancelled' => 'Cancelada',
            default     => $value,
        };
    }

    public static function monthYear(string $value): string
    {
        if (! preg_match('/^(\d{4})-(\d{2})$/', $value, $matches)) {
            return $value;
        }

        $months = [
            1 => 'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho',
            'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro',
        ];

        return ($months[(int) $matches[2]] ?? $matches[2]) . '/' . $matches[1];
    }
}
