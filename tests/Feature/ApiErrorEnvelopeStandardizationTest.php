<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiErrorEnvelopeStandardizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_api_response_uses_standard_error_envelope(): void
    {
        $response = $this->getJson('/api/v1/auth/me');

        $response->assertStatus(401)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'UNAUTHORIZED')
            ->assertJsonPath('retryable', false);
    }

    public function test_validation_error_uses_standard_error_envelope(): void
    {
        $response = $this->postJson('/api/v1/auth/login', []);

        $response->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'VALIDATION_ERROR')
            ->assertJsonPath('retryable', false)
            ->assertJsonStructure(['details']);
    }
}
