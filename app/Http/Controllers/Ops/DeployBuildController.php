<?php

namespace App\Http\Controllers\Ops;

use App\Http\Controllers\Controller;
use App\Support\DeployRevision;
use Illuminate\Http\JsonResponse;

class DeployBuildController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()
            ->json(DeployRevision::publicPayload())
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }
}