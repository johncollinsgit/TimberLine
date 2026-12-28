<?php

return [
    // Absolute path to the isolated interpreter described in docs/markets-and-makers/application-pdf.md.
    'python' => env('MARKETPLACE_APPLICATION_PDF_PYTHON', PHP_OS_FAMILY === 'Windows' ? 'python' : 'python3'),
    'ai_key' => env('MARKETPLACE_APPLICATION_AI_KEY'),
    'ai_model' => env('MARKETPLACE_APPLICATION_AI_MODEL', 'gpt-5.4-mini'),
];
