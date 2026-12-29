<?php

return [
    // Shown until an administrator saves other values in the website settings.
    'brand_title' => env('WEBSITE_BRAND_TITLE', 'MUONLINE'),
    'web_client_url' => env('GAME_WEB_CLIENT_URL'),

    // Images inside the public directory. Uploaded ones replace the logo and the share image.
    'logo_path' => env('WEBSITE_LOGO_PATH'),
    'share_image_path' => env('WEBSITE_SHARE_IMAGE_PATH'),
    'icon_path' => env('WEBSITE_ICON_PATH', 'favicon.svg'),
];
