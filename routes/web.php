<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/api/documentation', function () {
    return response()->make(<<<'HTML'
<!doctype html>
<html lang="fr">
<head><meta charset="utf-8"><title>Documentation API - École de formation</title>
<link rel="stylesheet" href="https://unpkg.com/swagger-ui-dist@5/swagger-ui.css"></head>
<body><div id="swagger-ui"></div>
<script src="https://unpkg.com/swagger-ui-dist@5/swagger-ui-bundle.js"></script>
<script>SwaggerUIBundle({url:'/openapi.yaml',dom_id:'#swagger-ui',deepLinking:true,persistAuthorization:true});</script>
</body></html>
HTML, 200, ['Content-Type' => 'text/html']);
});

Route::get('/openapi.yaml', function () {
    $path = base_path('openapi.yaml');
    abort_unless(is_file($path), 404);
    return response()->file($path, ['Content-Type' => 'application/yaml']);
});
