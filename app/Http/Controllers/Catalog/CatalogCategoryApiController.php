<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Services\Catalog\CatalogStaticProductGalleryEnricher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CatalogCategoryApiController extends Controller
{
    public function __invoke(Request $request, string $slug, CatalogStaticProductGalleryEnricher $enricher): JsonResponse
    {
        if (! preg_match('/^[a-z0-9\-]+$/', $slug)) {
            return response()->json(['message' => 'Invalid slug'], 404);
        }

        $path = public_path('catalog/data/products/'.$slug.'.json');
        if (! is_file($path)) {
            return response()->json(['message' => 'Not found'], 404);
        }

        $raw = file_get_contents($path);
        if ($raw === false) {
            return response()->json(['message' => 'Unreadable'], 500);
        }

        $data = json_decode($raw, true);
        if (! is_array($data)) {
            return response()->json(['message' => 'Invalid JSON'], 500);
        }

        $data = $enricher->enrichCategoryPayload($data);

        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return response()->json(['message' => 'Encode failed'], 500);
        }

        $etag = '"'.sha1($json).'"';
        if ($request->header('If-None-Match') === $etag) {
            return response()->json(null, 304);
        }

        return response()->json($data)
            ->header('Cache-Control', 'public, max-age=300')
            ->header('ETag', $etag)
            ->header('X-Catalog-Enriched', '1');
    }
}