<?php

namespace Tests\Feature;

use App\Services\Catalog\CatalogPrintPdfService;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class CatalogPrintPdfCommandTest extends TestCase
{
    public function test_build_view_data_includes_gate_categories_with_products(): void
    {
        $service = new CatalogPrintPdfService;
        $data = $service->buildViewData(CatalogPrintPdfService::CATALOG_URL);

        $this->assertArrayHasKey('sections', $data);
        $this->assertNotEmpty($data['sections']);

        foreach ($data['sections'] as $section) {
            $this->assertArrayHasKey('productPages', $section);
            $this->assertNotEmpty($section['productPages']);
            foreach ($section['productPages'] as $page) {
                $this->assertLessThanOrEqual(2, count($page));
                foreach ($page as $product) {
                    $this->assertArrayHasKey('title', $product);
                    $this->assertArrayNotHasKey('price', $product);
                }
            }
        }
    }

    public function test_catalog_print_pdf_command_writes_file(): void
    {
        if (! is_file(resource_path('fonts/Lalezar-Regular.ttf'))) {
            $this->markTestSkipped('Lalezar font missing for mPDF.');
        }

        $output = storage_path('app/testing/catalog-print-'.uniqid().'.pdf');
        File::ensureDirectoryExists(dirname($output));

        try {
            $this->artisan('shop:catalog-print-pdf', ['--output' => $output])
                ->assertSuccessful();

            $this->assertFileExists($output);
            $this->assertGreaterThan(10000, filesize($output));
        } finally {
            if (is_file($output)) {
                unlink($output);
            }
        }
    }
}