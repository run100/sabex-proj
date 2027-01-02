<?php

return [
    'console_path' => env('CONSOLE_PATH', 'j8xq-4n2m-w9kp'),
    'admin_allow_ips' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('ADMIN_ALLOW_IPS', '127.0.0.1,::1'))
    ))),
    'trusted_proxies' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('TRUSTED_PROXIES', '127.0.0.1,::1'))
    ))),
    'trust_cf_connecting_ip' => filter_var(env('TRUST_CF_CONNECTING_IP', false), FILTER_VALIDATE_BOOL),
    'url_prefix' => env('SAB_URL_PREFIX', ''),
    'hosts' => [
        'www' => env('SAB_WWW_HOST', 'www.sabex.lab'),
        'admin' => env('SAB_ADMIN_HOST', 'x.sabex.lab'),
    ],
    'geoflow_root' => env('GEOFLOW_ROOT', dirname(base_path()).'/geo-ant-design-pro'),
    'geoflow_export_script' => env(
        'GEOFLOW_EXPORT_SCRIPT',
        dirname(base_path()).'/geo-ant-design-pro/scripts/export-sab-to-mysql.php'
    ),
    'admin_abuse_auto_sync_enabled' => filter_var(env('SAB_ADMIN_ABUSE_AUTO_SYNC_ENABLED', true), FILTER_VALIDATE_BOOL),
    'admin_abuse_sync_token' => (string) env('SAB_ADMIN_ABUSE_SYNC_TOKEN', ''),
    'admin_abuse_push_url' => (string) env('SAB_ADMIN_ABUSE_PUSH_URL', ''),
    'news_push_url' => (string) env('SAB_NEWS_PUSH_URL', ''),
    'email_subscribers_path' => (string) env('SAB_EMAIL_SUBSCRIBERS_PATH', storage_path('app/seo/sab-subscribers.json')),
    'email_deliveries_path' => (string) env('SAB_EMAIL_DELIVERIES_PATH', storage_path('app/seo/sab-email-deliveries.json')),
];
