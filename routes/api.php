<?php

use Illuminate\Support\Facades\Route;

// this is the main API routes file; we include the WhatsApp-specific
// routes here so they are registered when Laravel boots.  the original
// whatsapp.php contained a comment reminding us to do this.

require __DIR__ . '/whatsapp.php';
