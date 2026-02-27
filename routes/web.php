<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// include WhatsApp integration routes (the file itself contains an API
// prefix so routing remains namespaced). previously the sample
// whatsapp.php warned that you should add this include to your main
// routes file; doing it here makes the feature runnable.

require __DIR__ . '/whatsapp.php';
