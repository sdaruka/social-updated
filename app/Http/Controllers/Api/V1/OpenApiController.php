<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

class OpenApiController extends Controller
{
    public function show(): Response
    {
        $path = base_path('openapi/openapi.yaml');
        if (!is_file($path)) {
            abort(404, 'OpenAPI contract not found.');
        }

        return response(file_get_contents($path), 200, [
            'Content-Type' => 'application/yaml; charset=UTF-8',
        ]);
    }
}
