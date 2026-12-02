<?php

namespace Tests\Feature;

use Tests\TestCase;

class MghCatalogFlipbookRouteTest extends TestCase
{
    public function test_catalog_route_serves_flipbook_html(): void
    {
        $response = $this->get('/catalog');

        $response->assertOk();
        $response->assertHeader('content-type', 'text/html; charset=UTF-8');
        $this->assertStringContainsString('کاتالوگ ام جی اچ', $response->getContent());
    }
}