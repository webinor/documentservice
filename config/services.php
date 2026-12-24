<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'internal' =>[
                'token' => env('INTERNAL_SERVICE_TOKEN') //'wf_8s7d98f7ds98f7ds'
    ],

    'user_service' => [
    'base_url' => env('USER_SERVICE_BASE_URL', 'http://localhost:8088/api/users'),
],

  'supplier_service' => [
    'base_url' => env('SUPPLIER_SERVICE_BASE_URL', 'http://localhost:8097/api/suppliers'),
],

'department_service' => [
    'base_url' => env('DEPARTMENT_SERVICE_BASE_URL', 'http://localhost:8089/api/departments'),
],

'workflow_service' => [
    'base_url' => env('WORKFLOW_SERVICE_BASE_URL', 'http://localhost:8094/api/workflows'),
    'token' => env('WORKFLOW_SERVICE_TOKEN'),
],

    'frontend_service' => [
        'base_url' => env('FRONTEND_SERVICE_BASE_URL', 'http://localhost:5173'),
    ],

    'purchase' => [
    'purchase_order_signatory_responsibility' => env(
        'PURCHASE_ORDER_SIGNATORY_RESPONSIBILITY','OPERATIONS_DIRECTOR'
    ),
],

    'app_url' =>  rtrim(config('app.url'), '/')

];
