<?php
// Copy this file to config.php and fill in your own values.
// config.php is in .gitignore — never commit it.

// Trail API token (Basic auth). The token decides which items are listed.
$code = 'YOUR_TRAIL_BASIC_AUTH_API_TOKEN_HERE';

// Items endpoint of your Trail instance
$trail_items_baseurl = 'https://example.trail.fi/api/v1/items';

// Site-specific texts and contact details.
// A text can be one string or a list by language (fi, sv, en).
$site = [
    // Recommended: page title and the address that gets the loan requests.
    // Without them the page uses a general title and shows no loan links.
    'title' => [
        'fi' => 'Laitteisto',
        'sv' => 'Utrustning',
        'en' => 'Equipment',
    ],
    'help_email' => 'helpdesk@example.com',

    // Subject of the loan request email
    'loan_subject' => [
        'fi' => 'Laitelaina',
        'sv' => 'Utrustningslån',
        'en' => 'Equipment loan',
    ],

    // Optional: logo per language. The files go in public/ and are not
    // committed (public/logo* is in .gitignore). A missing file is not shown.
    'logo' => [
        'fi' => ['file' => 'logo_fi.png', 'alt' => 'Logo'],
        'sv' => ['file' => 'logo_sv.png', 'alt' => 'Logo'],
        'en' => ['file' => 'logo_en.png', 'alt' => 'Logo'],
    ],

    // Optional: footer contacts. Lines without a value are not shown.
    'help_portal' => 'https://help.example.com',
    'phone'       => '+358 00 000 0000',
    'phone_hours' => [
        'fi' => '(ark. 9.00 - 16.00)',
        'sv' => '(vardagar 9.00 - 16.00)',
        'en' => '(weekdays 9.00 - 16.00)',
    ],
];
