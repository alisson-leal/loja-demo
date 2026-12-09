<?php

namespace App\Http\Controllers;

use App\Models\FiscalDocument;
use App\Models\StoreFiscalSetting;
use App\Support\Fiscal\QrCode;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FiscalDocumentController extends Controller
{
    /** DANFE da NFC-e (documento auxiliar), para impressora térmica de 80 mm ou comum. */
    public function danfe(Request $request, FiscalDocument $document): View
    {
        $document->load('sale');
        abort_unless($document->sale->isVisibleTo($request->user()) || $request->user()->can('fiscal.ver'), 403);
        abort_unless(in_array($document->status, [FiscalDocument::AUTHORIZED, FiscalDocument::CANCELLED], true), 404);

        return view('fiscal.danfe', [
            'document' => $document,
            'payload' => $document->payload,
            'settings' => StoreFiscalSetting::where('store_id', $document->store_id)->first(),
            'qrCode' => $document->qr_code_url ? QrCode::svg($document->qr_code_url) : null,
        ]);
    }
}
