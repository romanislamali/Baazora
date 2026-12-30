<?php

// Only settings that differ from Livewire's defaults, which are merged in.

return [

    // Uses the build that works without 'unsafe-eval' in the Content-Security-Policy.
    'csp_safe' => true,

    'temporary_file_upload' => [
        'disk' => env('LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK'),
        'rules' => null,
        'directory' => null,
        'middleware' => null,
        // No SVG: it can contain scripts.
        'preview_mimes' => ['png', 'gif', 'jpg', 'jpeg', 'webp'],
        'max_upload_time' => 5,
        'cleanup' => true,
    ],

];
