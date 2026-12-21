<?php

namespace App\Http\Controllers\Campaigns;

use App\Http\Controllers\Controller;
use App\Services\Settings\SettingsService;
use App\Services\Settings\YaldaSettingsService;
use App\Services\Shop\YaldaDiscountListingService;
use App\Support\ShopMedia;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class YaldaController extends Controller
{
    public function __invoke(
        Request $request,
        YaldaSettingsService $yalda,
        YaldaDiscountListingService $listing,
        SettingsService $settings,
    ): View|Response {
        if (! $yalda->isPublished()) {
            abort(404);
        }

        $page = $yalda->all();
        $bandKey = $request->query('discount_band');
        if (! is_string($bandKey) || $bandKey === '') {
            $bandKey = null;
        }

        $discountMin = $request->filled('discount_min') ? (int) $request->query('discount_min') : null;
        if ($discountMin !== null && $discountMin <= 0) {
            $discountMin = null;
        }

        if ($bandKey !== null && $listing->bandDefinition($bandKey) === null) {
            $bandKey = null;
        }

        $categoryId = $request->filled('category_id') ? (int) $request->query('category_id') : null;
        if ($categoryId !== null && $categoryId <= 0) {
            $categoryId = null;
        }

        $filters = [
            'category_id' => $categoryId,
            'discount_band' => $bandKey,
            'discount_min' => $bandKey !== null ? null : $discountMin,
            'page' => $request->query('page', 1),
        ];

        $products = $listing->paginate($filters);
        $categories = $listing->categoriesWithDiscount();

        return view('campaigns.yalda', [
            'siteName' => $settings->site()['name'] ?? config('app.name'),
            'page' => $page,
            'heroImageUrl' => ShopMedia::url($page['hero_image'] ?? null),
            'products' => $products,
            'categories' => $categories,
            'filters' => $filters,
            'discountBands' => YaldaDiscountListingService::DISCOUNT_BANDS,
            'minPercentChips' => YaldaDiscountListingService::MIN_PERCENT_CHIPS,
        ]);
    }
}