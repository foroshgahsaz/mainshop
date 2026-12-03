<?php

namespace App\Services\Catalog;

use Illuminate\Support\Facades\File;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

class CatalogPrintPdfService
{
    public const CATALOG_URL = 'https://chinibazar.ir/catalog/';

    /**
     * @return array{path: string, pages: int}
     */
    public function generate(string $outputPath, ?string $catalogUrl = null): array
    {
        $catalogUrl = $catalogUrl ?: self::CATALOG_URL;
        $payload = $this->buildViewData($catalogUrl);

        $html = view('catalog.print-catalog', $payload)->render();

        $mpdf = $this->makeEngine();
        $mpdf->WriteHTML($html);

        File::ensureDirectoryExists(dirname($outputPath), 0755, true);
        $mpdf->Output($outputPath, Destination::FILE);

        return [
            'path' => $outputPath,
            'pages' => $mpdf->page,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function buildViewData(string $catalogUrl): array
    {
        $categoriesPath = public_path('catalog/data/categories.json');
        $categories = json_decode((string) file_get_contents($categoriesPath), true);
        if (! is_array($categories)) {
            throw new \RuntimeException('Invalid categories.json');
        }

        $logoPath = $this->publicFilePath('catalog/assets/hooman-tejarat-etemad-logo.png');
        $qrPath = $this->publicFilePath('catalog/print/catalog-qr.png');

        $sections = [];
        foreach ($categories['groups'] ?? [] as $group) {
            foreach ($group['children'] ?? [] as $child) {
                $slug = (string) ($child['slug'] ?? '');
                if ($slug === '') {
                    continue;
                }

                $jsonPath = public_path('catalog/data/products/'.$slug.'.json');
                if (! is_file($jsonPath)) {
                    continue;
                }

                $data = json_decode((string) file_get_contents($jsonPath), true);
                if (! is_array($data)) {
                    continue;
                }

                $products = $data['products'] ?? [];
                if ($products === []) {
                    continue;
                }

                $normalized = [];
                foreach ($products as $product) {
                    if (! is_array($product)) {
                        continue;
                    }
                    $main = (string) ($product['image'] ?? '');
                    $images = $product['images'] ?? [];
                    if (is_array($images) && $images !== []) {
                        $main = (string) $images[0];
                    }
                    $thumbs = $product['images_thumb'] ?? [];
                    if (! is_array($thumbs) || $thumbs === []) {
                        $thumbs = is_array($images) ? $images : [$main];
                    }

                    $normalized[] = [
                        'title' => (string) ($product['title'] ?? ''),
                        'main' => $this->assetPath($main),
                        'thumbs' => array_values(array_filter(array_map(
                            fn ($u) => $this->assetPath((string) $u),
                            array_slice($thumbs, 0, 5)
                        ))),
                    ];
                }

                $sections[] = [
                    'groupTitle' => (string) ($data['groupTitle'] ?? $group['title'] ?? ''),
                    'title' => (string) ($data['title'] ?? $child['title'] ?? $slug),
                    'divider' => $this->assetPath((string) ($data['dividerImage'] ?? '')),
                    'productPages' => array_chunk($normalized, 2),
                ];
            }
        }

        return [
            'catalogUrl' => $catalogUrl,
            'logoPath' => $logoPath,
            'qrPath' => $qrPath,
            'sections' => $sections,
            'yearLabel' => $this->jalaliYearLabel(),
        ];
    }

    protected function jalaliYearLabel(): string
    {
        if (class_exists(\Morilog\Jalali\Jalalian::class)) {
            return \Morilog\Jalali\Jalalian::now()->format('Y');
        }

        return (string) date('Y');
    }

    protected function assetPath(string $relative): ?string
    {
        $relative = trim($relative);
        if ($relative === '') {
            return null;
        }
        if (str_starts_with($relative, 'http://') || str_starts_with($relative, 'https://')) {
            return null;
        }

        return $this->publicFilePath('catalog/'.ltrim($relative, '/'));
    }

    protected function publicFilePath(string $relative): ?string
    {
        $path = public_path($relative);

        return is_file($path) ? $path : null;
    }

    protected function makeEngine(): Mpdf
    {
        $fontDir = resource_path('fonts');

        File::ensureDirectoryExists(storage_path('app/mpdf'), 0755, true);

        return new Mpdf([
            'tempDir' => storage_path('app/mpdf'),
            'mode' => 'utf-8',
            'format' => 'A4',
            'margin_left' => 0,
            'margin_right' => 0,
            'margin_top' => 0,
            'margin_bottom' => 0,
            'fontDir' => array_merge((new ConfigVariables)->getDefaults()['fontDir'], [$fontDir]),
            'fontdata' => array_merge((new FontVariables)->getDefaults()['fontdata'], [
                'vazirmatn' => [
                    'R' => 'Vazirmatn-Regular.ttf',
                ],
                'lalezar' => [
                    'R' => 'Lalezar-Regular.ttf',
                ],
            ]),
            'default_font' => 'vazirmatn',
            'directionality' => 'rtl',
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
        ]);
    }
}