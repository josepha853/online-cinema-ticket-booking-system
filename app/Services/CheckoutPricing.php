<?php

namespace App\Services;

use App\Exceptions\BookingConflictException;
use App\Models\Promotion;
use InvalidArgumentException;

class CheckoutPricing
{
    public function currency(): string
    {
        $currency = (string) config('cinema.checkout.currency');
        if (! preg_match('/^[A-Z]{3}$/', $currency)) {
            throw new InvalidArgumentException('Cinema checkout currency must be a three-letter uppercase code.');
        }

        return $currency;
    }

    /**
     * @return array{subtotal: int, promotion_discount: int, loyalty_points: int, loyalty_discount: int, booking_fee: int, total: int}
     */
    public function calculate(int $subtotalCents, ?Promotion $promotion, int $requestedPoints): array
    {
        $promotionDiscount = $this->promotionDiscount($subtotalCents, $promotion);
        if (
            $promotion
            && $requestedPoints > 0
            && ! config('cinema.checkout.allow_promotion_loyalty_stacking')
        ) {
            throw new BookingConflictException('Promotion and loyalty discounts cannot be combined.');
        }

        $loyaltyPoints = 0;
        $loyaltyDiscount = 0;
        if ($requestedPoints > 0) {
            $pointValueCents = (int) config('cinema.checkout.loyalty_point_value_cents');
            $maximumPercent = (int) config('cinema.checkout.loyalty_max_percent');
            $maximumDiscount = min(
                $subtotalCents - $promotionDiscount,
                intdiv($subtotalCents * $maximumPercent, 100),
            );
            $maximumPoints = intdiv($maximumDiscount, $pointValueCents);

            if ($requestedPoints > $maximumPoints) {
                throw new BookingConflictException('The requested loyalty points exceed the checkout redemption limit.');
            }

            $loyaltyPoints = $requestedPoints;
            $loyaltyDiscount = $loyaltyPoints * $pointValueCents;
        }

        $bookingFee = $this->bookingFee($subtotalCents);
        $total = $subtotalCents - $promotionDiscount - $loyaltyDiscount + $bookingFee;
        if ($total < 0) {
            throw new BookingConflictException('The checkout total cannot be negative.');
        }

        return [
            'subtotal' => $subtotalCents,
            'promotion_discount' => $promotionDiscount,
            'loyalty_points' => $loyaltyPoints,
            'loyalty_discount' => $loyaltyDiscount,
            'booking_fee' => $bookingFee,
            'total' => $total,
        ];
    }

    public function toMinorUnits(string|int|float $amount): int
    {
        $value = trim((string) $amount);
        if (! preg_match('/^-?\d+(?:\.\d{1,2})?$/', $value)) {
            throw new InvalidArgumentException('Money values must have no more than two decimal places.');
        }

        $negative = str_starts_with($value, '-');
        $parts = explode('.', ltrim($value, '-'), 2);
        $minorUnits = ((int) $parts[0] * 100)
            + (int) str_pad($parts[1] ?? '0', 2, '0');

        return $negative ? -$minorUnits : $minorUnits;
    }

    public function fromMinorUnits(int $amount): string
    {
        $absoluteAmount = abs($amount);
        $formatted = sprintf('%d.%02d', intdiv($absoluteAmount, 100), $absoluteAmount % 100);

        return $amount < 0 ? '-'.$formatted : $formatted;
    }

    private function promotionDiscount(int $subtotalCents, ?Promotion $promotion): int
    {
        if (! $promotion) {
            return 0;
        }

        $value = $this->toMinorUnits($promotion->discount_value);
        if ($value < 0) {
            throw new BookingConflictException('The promotion discount value is invalid.');
        }
        if (in_array($promotion->discount_type, ['percentage', 'percent'], true)) {
            if ($value > 10000) {
                throw new BookingConflictException('The promotion percentage is invalid.');
            }

            return intdiv($subtotalCents * $value, 10000);
        }

        if (in_array($promotion->discount_type, ['fixed', 'amount'], true)) {
            return min($subtotalCents, $value);
        }

        throw new BookingConflictException('The promotion discount type is not supported.');
    }

    private function bookingFee(int $subtotalCents): int
    {
        $type = config('cinema.checkout.booking_fee_type');
        $value = config('cinema.checkout.booking_fee_value');
        if (! is_numeric($value) || (float) $value < 0) {
            throw new InvalidArgumentException('Cinema checkout fee configuration must be a non-negative number.');
        }

        if ($type === 'none') {
            return 0;
        }
        if ($type === 'fixed') {
            return $this->toMinorUnits($value);
        }
        if ($type === 'percentage') {
            $percentageCents = $this->toMinorUnits($value);
            if ($percentageCents > 10000) {
                throw new InvalidArgumentException('Cinema checkout percentage fee cannot exceed 100 percent.');
            }

            return intdiv($subtotalCents * $percentageCents, 10000);
        }

        throw new InvalidArgumentException('Cinema checkout fee type must be none, fixed, or percentage.');
    }
}
