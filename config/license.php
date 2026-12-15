<?php

/*
|--------------------------------------------------------------------------
| Purchase-code verification endpoints
|--------------------------------------------------------------------------
|
| The installer and the add-on installers send the purchase code to the vendor's licence server and read
| back a JSON answer {"success": bool, "message": string}. ONLY those two fields are used: the answer is
| data, it is never written to disk and never executed.
|
| Set LICENSE_VERIFY=false to skip the network call entirely (the installer then only checks the format).
*/

return [
    'verify' => filter_var(env('LICENSE_VERIFY', true), FILTER_VALIDATE_BOOLEAN),

    'timeout' => (int) env('LICENSE_TIMEOUT', 40),

    'endpoints' => [
        'software' => env('LICENSE_URL_SOFTWARE', 'https://tagxi-business.ondemandappz.com/api/v1/software-check'),
        'purchase_code' => env('LICENSE_URL_PURCHASE_CODE', 'https://tagxi-business.ondemandappz.com/api/v1/purchase-code-verify'),
        'franchise' => env('LICENSE_URL_FRANCHISE', 'https://tagxi-business.ondemandappz.com/api/v1/franchise-purchase-code-verify'),
        // The WhatsApp add-on has always been verified against the franchise endpoint.
        'whatsapp' => env('LICENSE_URL_WHATSAPP', 'https://tagxi-business.ondemandappz.com/api/v1/franchise-purchase-code-verify'),
    ],
];
