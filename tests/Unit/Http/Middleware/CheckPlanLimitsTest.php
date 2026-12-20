<?php

namespace Tests\Unit\Http\Middleware;

use App\Http\Middleware\CheckPlanLimits;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Tests\TestCase;

class CheckPlanLimitsTest extends TestCase
{
    public function test_allows_request_when_user_is_not_authenticated(): void
    {
        $middleware = new CheckPlanLimits();
        $request = Request::create('/api/v1/posts', 'POST');
        $request->setUserResolver(static fn () => null);

        $nextCalled = false;
        $response = $middleware->handle($request, function () use (&$nextCalled) {
            $nextCalled = true;
            return new Response('', 204);
        }, 'posts_per_month');

        $this->assertTrue($nextCalled);
        $this->assertSame(204, $response->getStatusCode());
    }

    public function test_allows_request_when_plan_limit_is_not_reached(): void
    {
        $middleware = new CheckPlanLimits();
        $request = Request::create('/api/v1/posts', 'POST');
        $request->setUserResolver(function () {
            return new class {
                public int $id = 12;
                public string $role = 'user';
                public object $plan;

                public function __construct()
                {
                    $this->plan = (object) [
                        'name' => 'Starter',
                        'limits' => ['posts_per_month' => 10],
                        'features' => ['posts_per_month' => 10],
                    ];
                }

                public function canUseFeature(string $feature): bool
                {
                    return true;
                }

                public function getFeatureUsage(string $feature): int
                {
                    return 3;
                }
            };
        });

        $nextCalled = false;
        $response = $middleware->handle($request, function () use (&$nextCalled) {
            $nextCalled = true;
            return new Response('', 204);
        }, 'posts_per_month');

        $this->assertTrue($nextCalled);
        $this->assertSame(204, $response->getStatusCode());
    }

    public function test_returns_402_error_when_plan_limit_is_reached(): void
    {
        $middleware = new CheckPlanLimits();
        $request = Request::create('/api/v1/posts', 'POST');
        $request->setUserResolver(function () {
            return new class {
                public int $id = 98;
                public string $role = 'user';
                public object $plan;

                public function __construct()
                {
                    $this->plan = (object) [
                        'name' => 'Starter',
                        'limits' => ['posts_per_month' => 10],
                        'features' => ['posts_per_month' => 10],
                    ];
                }

                public function canUseFeature(string $feature): bool
                {
                    return false;
                }

                public function getFeatureUsage(string $feature): int
                {
                    return 11;
                }
            };
        });

        $nextCalled = false;
        $response = $middleware->handle($request, function () use (&$nextCalled) {
            $nextCalled = true;
            return new Response('', 204);
        }, 'posts_per_month');

        $payload = $response->getData(true);

        $this->assertFalse($nextCalled);
        $this->assertSame(402, $response->getStatusCode());
        $this->assertFalse($payload['success']);
        $this->assertSame('PLAN_LIMIT_EXCEEDED', $payload['error']['code']);
        $this->assertSame('/plans', $payload['error']['upgrade_url']);
    }
}
