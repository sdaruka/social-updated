<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OpenApiContractEndpointTest extends TestCase
{
    use RefreshDatabase;

    public function test_openapi_contract_endpoint_returns_yaml(): void
    {
        $response = $this->get('/api/v1/openapi');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/yaml; charset=UTF-8');
        $response->assertSee('openapi: 3.0.3', false);
        $response->assertSee('/api/v1/health', false);
    }
}
