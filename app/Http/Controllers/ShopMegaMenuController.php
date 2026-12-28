<?php

namespace App\Http\Controllers;

use App\Services\Cache\ShopCacheService;
use Illuminate\Http\JsonResponse;

class ShopMegaMenuController extends Controller
{
    public function __invoke(ShopCacheService $cache): JsonResponse
    {
        $data = $cache->headerViewData();

        return response()->json([
            'desktop' => view('shop.partials.mega-menu-desktop', $data)->render(),
            'mobile' => view('shop.partials.mega-menu-mobile', $data)->render(),
        ]);
    }
}
