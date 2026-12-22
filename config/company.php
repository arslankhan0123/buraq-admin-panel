<?php

/*
| Default company details. They are shown (panel, login page, PDFs) until real details are saved in
| Settings → Company details. Change them here or with COMPANY_* values in .env.
*/
return [
    'name' => env('COMPANY_NAME', 'Buraq'),
    'tagline' => env('COMPANY_TAGLINE', 'Security & workforce management'),
    'email' => env('COMPANY_EMAIL', 'info@buraq.com'),
    'phone' => env('COMPANY_PHONE', '+92 300 0000000'),
    'mobile' => env('COMPANY_MOBILE', '+92 300 0000000'),
    'website' => env('COMPANY_WEBSITE', 'https://buraq.com'),
    'address' => env('COMPANY_ADDRESS', ''),
    'city' => env('COMPANY_CITY', ''),
    'country' => env('COMPANY_COUNTRY', 'Pakistan'),
];
