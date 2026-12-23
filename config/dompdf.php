<?php

/*
| PDF files are made in PHP because the hosting has no browser. Pages may not load anything from the
| internet or from outside the folders below. Pass images as data: addresses.
*/

return [

    'show_warnings' => false,

    'public_path' => null,

    'convert_entities' => true,

    'options' => [
        'font_dir' => storage_path('framework/cache/pdf'),
        'font_cache' => storage_path('framework/cache/pdf'),
        'temp_dir' => storage_path('framework/cache/pdf'),
        'chroot' => [public_path()],
        'allowed_protocols' => ['data://' => ['rules' => []]],
        'enable_font_subsetting' => true,
        'pdf_backend' => 'CPDF',
        'default_media_type' => 'print',
        'default_paper_size' => 'a4',
        'default_paper_orientation' => 'portrait',
        'default_font' => 'helvetica',
        'dpi' => 96,
        'enable_php' => false,
        'enable_javascript' => false,
        'enable_remote' => false,
        'font_height_ratio' => 1.1,
        'enable_html5_parser' => true,
    ],

];
