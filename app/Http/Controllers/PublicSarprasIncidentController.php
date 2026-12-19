<?php

namespace App\Http\Controllers;

use App\Models\SarprasIncident;
use App\Services\SarprasService;
use App\Services\StbPublicReportService;
use Illuminate\Http\Request;

class PublicSarprasIncidentController extends Controller
{
    private function resolveActiveIncidentOrGone(string $token): SarprasIncident
    {
        $clean = trim($token);
        if ($clean === '') {
            abort(410);
        }

        $incident = SarprasIncident::where('share_token', $clean)->first();
        if (! $incident || ! $incident->isShareActive()) {
            abort(410);
        }

        return $incident;
    }

    public function show(Request $request, string $token, SarprasService $sarpras, StbPublicReportService $reportService)
    {
        $incident = $this->resolveActiveIncidentOrGone($token);

        if ($reportService->shouldCountView($request, 'incident', $token)) {
            $incident->increment('share_views_count');
            $incident->forceFill(['share_last_viewed_at' => now()])->save();
            $incident->refresh();
        }

        $data = $sarpras->buildIncidentReport($incident, $token);

        return view('public-share.incident', $data);
    }

    public function pdf(string $token, SarprasService $sarpras)
    {
        $incident = $this->resolveActiveIncidentOrGone($token);
        $data = $sarpras->buildIncidentReport($incident, $token);

        return view('public-share.incident-pdf', $data);
    }

    public function photo(Request $request, string $token, string $photo, SarprasService $sarpras, StbPublicReportService $reportService)
    {
        $incident = $this->resolveActiveIncidentOrGone($token);
        [$groupList, $idxStr] = $sarpras->resolveIncidentPhotoPayload($incident, $photo);

        return $reportService->streamPhotoByIndex($groupList, $idxStr, $request->boolean('download'));
    }
}
