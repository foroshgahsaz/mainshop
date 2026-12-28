<?php

namespace App\Http\Controllers\Ops;

use App\Http\Controllers\Controller;
use App\Support\DeployRevision;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

class DeployWebhookController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $expected = (string) config('shop.deploy.webhook_token');

        if ($expected === '') {
            return response()->json([
                'ok' => false,
                'message' => 'Deploy webhook is disabled. Set DEPLOY_WEBHOOK_TOKEN in environment.',
            ], 503);
        }

        $provided = (string) ($request->header('X-Deploy-Token') ?: $request->query('token', ''));

        if ($provided === '' || ! hash_equals($expected, $provided)) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized'], 401);
        }

        $shaHint = $request->input('revision') ?: $request->input('sha');
        if (is_string($shaHint) && $shaHint !== '') {
            DeployRevision::stamp(trim($shaHint), ['source' => 'webhook']);
        } else {
            DeployRevision::stamp(null, ['source' => 'webhook']);
        }

        Artisan::call('shop:deploy-recover');
        $recoverOutput = trim(Artisan::output());

        Artisan::call('shop:cache-warm');
        $warmOutput = trim(Artisan::output());

        return response()->json([
            'ok' => true,
            'message' => 'Post-deploy tasks finished (deploy-recover + cache-warm).',
            'build' => DeployRevision::publicPayload(),
            'logs' => [
                'deploy_recover' => $recoverOutput !== '' ? $recoverOutput : null,
                'cache_warm' => $warmOutput !== '' ? $warmOutput : null,
            ],
        ]);
    }
}