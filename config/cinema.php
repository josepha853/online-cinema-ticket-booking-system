<?php

return [
    'seat_hold_minutes' => max(1, (int) env('CINEMA_SEAT_HOLD_MINUTES', 10)),
    'mobile_payment_hold_minutes' => min(30, max(1, (int) env('CINEMA_MOBILE_PAYMENT_HOLD_MINUTES', 10))),
    'show_buffer_minutes' => max(0, (int) env('CINEMA_SHOW_BUFFER_MINUTES', 15)),
    'checkout' => [
        'currency' => env('CINEMA_CURRENCY', 'RWF'),
        'allow_promotion_loyalty_stacking' => (bool) env('CINEMA_ALLOW_PROMOTION_LOYALTY_STACKING', false),
        'promotion_once_per_user' => (bool) env('CINEMA_PROMOTION_ONCE_PER_USER', true),
        'loyalty_point_value_cents' => max(1, (int) env('CINEMA_LOYALTY_POINT_VALUE_CENTS', 100)),
        'loyalty_max_percent' => min(100, max(0, (int) env('CINEMA_LOYALTY_MAX_PERCENT', 20))),
        'booking_fee_type' => env('CINEMA_BOOKING_FEE_TYPE', 'none'),
        'booking_fee_value' => env('CINEMA_BOOKING_FEE_VALUE', '0'),
    ],
    'cancellation' => [
        'minimum_notice_hours' => max(0, (int) env('CINEMA_CANCELLATION_MINIMUM_NOTICE_HOURS', 2)),
        'refund_mode' => env('CINEMA_REFUND_MODE', 'wallet'),
        'restore_redeemed_loyalty' => (bool) env('CINEMA_RESTORE_LOYALTY_ON_CANCELLATION', true),
    ],
    'rescheduling' => [
        'minimum_notice_hours' => max(0, (int) env('CINEMA_RESCHEDULING_MINIMUM_NOTICE_HOURS', 2)),
    ],
    'fraud' => [
        'enabled' => (bool) env('CINEMA_FRAUD_SCAN_ENABLED', true),
        'failed_payment_limit' => max(1, (int) env('CINEMA_FRAUD_FAILED_PAYMENT_LIMIT', 3)),
        'failed_payment_window_minutes' => max(1, (int) env('CINEMA_FRAUD_FAILED_PAYMENT_WINDOW_MINUTES', 15)),
        'cancellation_limit' => max(1, (int) env('CINEMA_FRAUD_CANCELLATION_LIMIT', 3)),
        'cancellation_window_hours' => max(1, (int) env('CINEMA_FRAUD_CANCELLATION_WINDOW_HOURS', 24)),
        'booking_conflict_limit' => max(1, (int) env('CINEMA_FRAUD_BOOKING_CONFLICT_LIMIT', 3)),
        'booking_conflict_window_minutes' => max(1, (int) env('CINEMA_FRAUD_BOOKING_CONFLICT_WINDOW_MINUTES', 10)),
    ],
];
