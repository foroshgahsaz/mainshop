<?php

namespace App\Http\Controllers\Admin;

use App\Support\AdminAccess;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\Common\Creator\WriterFactory;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductReferencePriceImportTemplateController
{
    public function __invoke(): StreamedResponse
    {
        abort_unless(AdminAccess::canImportProductsInAdmin(), 403);

        return response()->streamDownload(function (): void {
            $writer = WriterFactory::createFromFile('reference-price-import-template.xlsx');
            $writer->openToFile('php://output');
            $writer->addRow(Row::fromValues(['کد کالا', 'قیمت مرجع']));
            $writer->addRow(Row::fromValues(['100234', '1500000']));
            $writer->close();
        }, 'reference-price-import-template.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}