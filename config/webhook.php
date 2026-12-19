<?php

return [
    'secret' => env('WEBHOOK_SECRET', ''),
    'max_skew_seconds' => (int) env('WEBHOOK_MAX_SKEW_SECONDS', 300),
];
