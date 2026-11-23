<?php

return [
    'api_rate_limit_per_minute' => max(1, (int) env('API_RATE_LIMIT_PER_MINUTE', 60)),
    'login_max_attempts' => max(1, (int) env('LOGIN_MAX_ATTEMPTS', 10)),
    'login_decay_seconds' => max(1, (int) env('LOGIN_DECAY_SECONDS', 60)),
];
