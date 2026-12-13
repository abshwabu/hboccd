<?php

return [
    'session_timeout_minutes' => (int) env('CORE_SESSION_TIMEOUT_MINUTES', 30),
    'max_failed_login_attempts' => 5,
    'lockout_minutes' => 15,
    'branch_switcher_roles' => ['Owner/General Manager', 'Owner', 'General Manager'],
];
