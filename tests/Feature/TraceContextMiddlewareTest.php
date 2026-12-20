<?php

namespace Tests\Feature;

use Tests\TestCase;

class TraceContextMiddlewareTest extends TestCase
{
    public function test_health_endpoint_returns_generated_trace_header(): void
    {
        $response = $this->getJson('/api/v1/health');

        $response->assertOk();
        $response->assertHeader('X-Trace-Id');
        $this->assertNotEmpty($response->headers->get('X-Trace-Id'));
    }

    public function test_health_endpoint_preserves_incoming_trace_header(): void
    {
        $traceId = 'trace-test-123';

        $response = $this->withHeaders(['X-Trace-Id' => $traceId])
            ->getJson('/api/v1/health');

        $response->assertOk();
        $response->assertHeader('X-Trace-Id', $traceId);
    }
}
