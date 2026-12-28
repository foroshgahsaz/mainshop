<?php

namespace Tests\Feature;

use App\Support\DeployRevision;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeployBuildEndpointTest extends TestCase
{
    use RefreshDatabase;

    public function test_build_endpoint_returns_revision_json(): void
    {
        DeployRevision::stamp('abcdef1234567890abcdef1234567890abcd');

        $response = $this->getJson(route('ops.deploy.build'));

        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('revision_short', 'abcdef1')
            ->assertJsonPath('revision', 'abcdef1234567890abcdef1234567890abcd');
    }

    public function test_deploy_webhook_requires_token(): void
    {
        config(['shop.deploy.webhook_token' => 'test-deploy-token']);

        $this->postJson(route('ops.deploy.webhook'))->assertUnauthorized();
    }

    public function test_deploy_webhook_accepts_valid_token_and_stamps_revision(): void
    {
        config(['shop.deploy.webhook_token' => 'test-deploy-token']);

        $response = $this->postJson(route('ops.deploy.webhook'), [
            'revision' => '1111111111111111111111111111111111111111',
        ], [
            'X-Deploy-Token' => 'test-deploy-token',
        ]);

        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('build.revision_short', '1111111');
    }

    public function test_deploy_webhook_disabled_without_env_token(): void
    {
        config(['shop.deploy.webhook_token' => '']);

        $this->postJson(route('ops.deploy.webhook'), [], [
            'X-Deploy-Token' => 'anything',
        ])->assertStatus(503);
    }
}