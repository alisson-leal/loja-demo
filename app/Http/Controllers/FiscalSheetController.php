<?php

namespace App\Http\Controllers;

use App\Services\AuditLogger;
use App\Services\ProductFiscalService;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Planilha fiscal dos produtos ativos, para o contador preencher e devolver. */
class FiscalSheetController extends Controller
{
    public function download(ProductFiscalService $service, AuditLogger $audit): StreamedResponse
    {
        $audit->record('fiscal.sheet_exported', 'Planilha fiscal dos produtos baixada.');

        return response()->streamDownload(function () use ($service) {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ProductFiscalService::SHEET_COLUMNS, ';', '"', '');

            foreach ($service->sheetRows() as $row) {
                fputcsv($output, array_map($this->safeCell(...), $row), ';', '"', '');
            }

            fclose($output);
        }, 'classificacao-fiscal-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Impede que um texto cadastrado seja interpretado como fórmula pelo Excel. */
    private function safeCell(mixed $value): string
    {
        $text = (string) $value;

        return $text !== '' && in_array($text[0], ['=', '+', '-', '@'], true) ? "'{$text}" : $text;
    }
}
