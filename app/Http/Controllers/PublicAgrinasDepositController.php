<?php

namespace App\Http\Controllers;

use App\Models\AgrinasTransfer;
use App\Services\AgrinasReconciliationService;
use App\Services\StbPublicReportService;
use Illuminate\Http\Request;

class PublicAgrinasDepositController extends Controller
{
    private function resolveActiveTransferOrGone(string $token): AgrinasTransfer
    {
        $clean = trim($token);
        if ($clean === '') {
            abort(410);
        }

        $transfer = AgrinasTransfer::where('public_token', $clean)->first();
        if (! $transfer || ! $transfer->isShareActive()) {
            abort(410);
        }

        return $transfer;
    }

    public function show(Request $request, string $token, AgrinasReconciliationService $service, StbPublicReportService $reportService)
    {
        $transfer = $this->resolveActiveTransferOrGone($token);

        if ($reportService->shouldCountView($request, 'agrinas_deposit', $token)) {
            $transfer->increment('share_views_count');
            $transfer->forceFill(['share_last_viewed_at' => now()])->save();
            $transfer->refresh();
        }

        $data = $service->buildReport($transfer, $token);

        return view('public-share.agrinas-deposit', $data);
    }

    public function pdf(string $token, AgrinasReconciliationService $service)
    {
        $transfer = $this->resolveActiveTransferOrGone($token);
        $data = $service->buildReport($transfer, $token);

        return view('public-share.agrinas-deposit-pdf', $data);
    }

    public function file(Request $request, string $token, string $docKey, AgrinasReconciliationService $service)
    {
        $transfer = $this->resolveActiveTransferOrGone($token);

        return $service->streamDocument($transfer, $docKey, $request->boolean('download'));
    }
}
