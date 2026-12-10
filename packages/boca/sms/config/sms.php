<?php

/*
|--------------------------------------------------------------------------
| BOCA SMS module settings
|--------------------------------------------------------------------------
| Publish this file with:  php artisan vendor:publish --tag=sms-config
| Most values can also be set in the PMP's .env file (names shown below).
*/

return [

    // URL prefix for every SMS page: https://bocapmp.com/sms/...
    'route_prefix' => env('SMS_ROUTE_PREFIX', 'sms'),

    // Middleware for the staff pages. "sms.auth" sends logged-out users to the login page.
    // Inside the PMP you can swap it for the PMP's own, e.g. ['web', 'auth'].
    'middleware' => ['web', 'sms.auth'],

    /*
    | Layout. Leave empty to use the module's own layout (BOCA header + dark menu bar).
    | To show the SMS pages inside the PMP's existing layout, set the Blade view name
    | and the section that layout yields, e.g. SMS_LAYOUT=layouts.app, SMS_LAYOUT_SECTION=content
    */
    'layout' => env('SMS_LAYOUT'),
    'layout_section' => env('SMS_LAYOUT_SECTION', 'content'),

    // Load Bootstrap 5, jQuery, DataTables and Select2 from a CDN.
    // Set to false inside the PMP, which already loads them.
    'load_vendor_assets' => env('SMS_LOAD_VENDOR_ASSETS', true),

    // Where those libraries load from. Change these to local copies if the PMP's computers can't reach CDNs.
    'vendor_assets' => [
        'css' => [
            'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css',
            'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css',
            'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css',
            'https://cdn.datatables.net/2.1.8/css/dataTables.bootstrap5.min.css',
        ],
        'js' => [
            'https://code.jquery.com/jquery-3.7.1.min.js',
            'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js',
            'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js',
            'https://cdn.datatables.net/2.1.8/js/dataTables.min.js',
            'https://cdn.datatables.net/2.1.8/js/dataTables.bootstrap5.min.js',
        ],
    ],

    // Where logged-out users are sent. Empty = the PMP's "login" route, or the demo login page.
    'login_url' => env('SMS_LOGIN_URL'),

    // A simple login page for trying the module outside the PMP. Keep false in production.
    'demo_login' => env('SMS_DEMO_LOGIN', false),

    // The pharmacy's time zone. Quiet hours, store hours and all times on screen use it.
    'timezone' => env('SMS_TIMEZONE', 'America/New_York'),

    // Pickup codes are made automatically when a text goes out: the patient's initials + local time.
    // TAVERAS GLENNI (first name Glenni) texted at 3:30 PM -> GT0330. Always 12-hour time.
    // Use {pickup_code} in a template; staff can type their own code before sending if they prefer.
    'pickup_code' => [
        'order' => env('SMS_PICKUP_CODE_ORDER', 'first_last'),   // first_last (GT) or last_first (TG)
    ],

    // "log" = test mode: nothing is sent, texts are written to storage/logs/laravel.log.
    // "twilio" = real texts.
    'driver' => env('SMS_DRIVER', 'log'),

    'twilio' => [
        'sid' => env('TWILIO_ACCOUNT_SID'),
        'token' => env('TWILIO_AUTH_TOKEN'),
        'from' => env('TWILIO_FROM_NUMBER'),                 // +17186187878
        'whatsapp_from' => env('TWILIO_WHATSAPP_FROM'),      // whatsapp:+17186187878
        'validate_signature' => env('TWILIO_VALIDATE_SIGNATURE', true),
    ],

    // Public address Twilio can reach (no trailing slash). Used for delivery receipts.
    'public_url' => env('SMS_PUBLIC_URL'),

    // Secret for /sms/api/rx-status if another system reports prescription changes over HTTP.
    'pmp_token' => env('SMS_PMP_TOKEN'),

    // Only for the cost estimates shown on screen.
    'rate_per_segment' => (float) env('SMS_RATE_PER_SEGMENT', 0.0083),

    'store' => [
        'name' => env('SMS_STORE_NAME', 'BOCA Pharmacy'),
        'phone' => env('SMS_STORE_PHONE', '718-618-7878'),
        'address' => env('SMS_STORE_ADDRESS', '1070 Southern Blvd, Bronx, NY 10459'),
    ],

    /*
    | Roles. Every logged-in user can reply and add notes (technician).
    | Pharmacists can also send in bulk and see full numbers. Managers can do everything.
    | Managers assign roles on the Settings page. SMS_MANAGERS lists the first managers
    | (emails or names, comma separated) so someone can get in to assign the rest.
    | If the PMP already has roles, point role_resolver at a callable: fn ($user) => 'manager'|'pharmacist'|'technician'
    */
    'managers' => array_values(array_filter(array_map('trim', explode(',', (string) env('SMS_MANAGERS', ''))))),
    'role_resolver' => null,

    // Register `sms:run-automations` with the Laravel scheduler (every minute).
    'schedule' => env('SMS_SCHEDULE', true),
];
