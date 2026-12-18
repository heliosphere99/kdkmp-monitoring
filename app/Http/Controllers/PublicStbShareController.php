<?php

namespace App\Http\Controllers;

use App\Models\Stb;
use App\Services\StbPublicReportService;
use Illuminate\Http\Request;

class PublicStbShareController extends Controller
{
    private function resolveActiveStbOrGone(string $token, string $type): Stb
    {
        $cleanToken = trim($token);
        $column = $type === 'qc' ? 'qc_share_token' : 'share_token';

        if ($cleanToken === '') {
            abort(410);
        }

        $stb = Stb::where($column, $cleanToken)->first();

        if (! $stb || ! $stb->isShareActive($type)) {
            abort(410);
        }

        if ($type === 'qc' && $stb->qc_status !== 'completed') {
            abort(410);
        }

        return $stb;
    }

    public function showStb(Request $request, string $token, StbPublicReportService $reportService)
    {
        $stb = $this->resolveActiveStbOrGone($token, 'stb');

        if ($reportService->shouldCountView($request, 'stb', $token)) {
            $stb->increment('share_views_count');
            $stb->forceFill(['share_last_viewed_at' => now()])->save();
            $stb->refresh();
        }

        $data = $reportService->buildStbPublicReport($stb, $token);

        return view('public-share.stb', $data);
    }

    public function stbPdf(string $token, StbPublicReportService $reportService)
    {
        $stb = $this->resolveActiveStbOrGone($token, 'stb');
        $data = $reportService->buildStbPublicReport($stb, $token);

        return view('public-share.stb-pdf', $data);
    }

    public function stbPhoto(Request $request, string $token, string $photo, StbPublicReportService $reportService)
    {
        $stb = $this->resolveActiveStbOrGone($token, 'stb');

        return $reportService->streamPhotoByIndex((array) ($stb->photos ?? []), $photo, $request->boolean('download'));
    }

    public function showQc(Request $request, string $token, StbPublicReportService $reportService)
    {
        $stb = $this->resolveActiveStbOrGone($token, 'qc');

        if ($reportService->shouldCountView($request, 'qc', $token)) {
            $stb->increment('qc_share_views_count');
            $stb->forceFill(['qc_share_last_viewed_at' => now()])->save();
            $stb->refresh();
        }

        $data = $reportService->buildQcReport($stb, $token);

        return view('public-share.qc', $data);
    }

    public function qcPdf(string $token, StbPublicReportService $reportService)
    {
        $stb = $this->resolveActiveStbOrGone($token, 'qc');
        $data = $reportService->buildQcReport($stb, $token);

        return view('public-share.qc-pdf', $data);
    }

    public function qcPhoto(Request $request, string $token, string $photo, StbPublicReportService $reportService)
    {
        $stb = $this->resolveActiveStbOrGone($token, 'qc');
        $inspection = $stb->inspections()->latest('inspected_at')->first();

        return $reportService->streamPhotoByIndex((array) ($inspection?->photos ?? []), $photo, $request->boolean('download'));
    }
}
