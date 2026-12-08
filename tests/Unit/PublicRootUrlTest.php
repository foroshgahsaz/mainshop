<?php

namespace Tests\Unit;

use App\Providers\AppServiceProvider;
use ReflectionMethod;
use Tests\TestCase;

class PublicRootUrlTest extends TestCase
{
    public function test_strips_redis_port_from_app_url(): void
    {
        $method = new ReflectionMethod(AppServiceProvider::class, 'normalizePublicRootUrl');
        $method->setAccessible(true);

        $provider = app(AppServiceProvider::class);

        $this->assertSame(
            'https://www.chinibazar.ir',
            $method->invoke($provider, 'https://www.chinibazar.ir:6379')
        );
    }
}