<?php

require __DIR__ . '/../vendor/autoload.php';

$app = require __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);


$request = Illuminate\Http\Request::create(
    '/api/integration/whatsapp/generate-link',
    'GET',
    ['company_id' => 'seed_company_1', 'message' => 'hi']
);

$response = $kernel->handle($request);
echo $response->getStatusCode() . "\n";
echo $response->getContent() . "\n";
