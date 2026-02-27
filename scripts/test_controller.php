<?php

require __DIR__ . '/../vendor/autoload.php';

$app = require __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);

// instantiate controller manually so we bypass routing issues
$service = $app->make(App\Services\WhatsAppService::class);
$controller = new App\Http\Controllers\WhatsApp\WhatsAppIntegrationController(
    $service
);

$request = Illuminate\Http\Request::create(
    '/dummy',
    'GET',
    ['company_id' => 'seed_company_1', 'message' => 'hello']
);

$response = $controller->generateLink($request);

echo get_class($response) . "\n";
echo (string) $response->getContent() . "\n";
