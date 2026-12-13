<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\StockMovementService;
use Illuminate\Http\Request;

class StockHistoryController extends Controller
{
    public function __construct(private readonly StockMovementService $service) {}

    public function index(Request $request)
    {
        $data = $this->service->buildIndexData($request);

        return view('riwayat-barang.index', $data);
    }

    public function history(Request $request, Product $product)
    {
        return response()->json($this->service->getProductHistory($product, $request));
    }

    public function export(Request $request)
    {
        $spreadsheet = $this->service->buildExportSpreadsheet($request);
        $tempPath = $this->service->writeSpreadsheetToTempFile($spreadsheet);
        $downloadName = 'riwayat_keluar_masuk_barang_'.now('Asia/Jakarta')->format('Ymd_His').'.xlsx';

        return response()->download(
            $tempPath,
            $downloadName,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        )->deleteFileAfterSend(true);
    }
}
