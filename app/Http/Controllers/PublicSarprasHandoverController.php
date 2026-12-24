<?php

namespace App\Http\Controllers;

use App\Models\SarprasHandover;
use App\Services\SarprasService;
use App\Services\StbPublicReportService;
use Illuminate\Http\Request;

class PublicSarprasHandoverController extends Controller
{
    private function resolveActiveHandoverOrGone(string $token): SarprasHandover
    {
        $clean = trim($token);
        if ($clean === '') {
            abort(410);
        }

        $handover = SarprasHandover::where('public_token', $clean)->first();
        if (! $handover || ! $handover->isShareActive()) {
            abort(410);
        }

        return $handover;
    }

    public function show(Request $request, string $token, SarprasService $sarpras, StbPublicReportService $reportService)
    {
        $handover = $this->resolveActiveHandoverOrGone($token);

        if ($reportService->shouldCountView($request, 'sarpras_handover', $token)) {
            $handover->increment('share_views_count');
            $handover->forceFill(['share_last_viewed_at' => now()])->save();
            $handover->refresh();
        }

        $data = $sarpras->buildHandoverReport($handover, $token);

        return view('public-share.handover', $data);
    }

    public function pdf(string $token, SarprasService $sarpras)
    {
        $handover = $this->resolveActiveHandoverOrGone($token);
        $data = $sarpras->buildHandoverReport($handover, $token);

        return view('public-share.handover-pdf', $data);
    }

    public function photo(Request $request, string $token, string $photo, StbPublicReportService $reportService)
    {
        $handover = $this->resolveActiveHandoverOrGone($token);

        return $reportService->streamPhotoByIndex((array) ($handover->photos ?? []), $photo, $request->boolean('download'));
    }
}
