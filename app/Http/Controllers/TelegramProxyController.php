<?php

namespace App\Http\Controllers;

use App\Models\Letter;
use App\Services\HybridMediaService;
use Throwable;

class TelegramProxyController extends Controller
{
    public function view(string $fileId, HybridMediaService $mediaService)
    {
        return $this->streamPdf($fileId, $mediaService, false);
    }

    public function download(string $fileId, HybridMediaService $mediaService)
    {
        return $this->streamPdf($fileId, $mediaService, true);
    }

    protected function streamPdf(string $fileId, HybridMediaService $mediaService, bool $asAttachment)
    {
        $attachment = $this->findAuthorizedAttachment($fileId);
        abort_if(! $attachment, 404, 'Lampiran surat tidak ditemukan di arsip.');

        $rawName = (string) ($attachment['file_name'] ?? 'surat-kdkmp.pdf');
        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', $rawName) ?: 'surat-kdkmp.pdf';
        if (! str_ends_with(strtolower($safeName), '.pdf')) {
            $safeName .= '.pdf';
        }

        try {
            $stream = $mediaService->streamFileFromTelegram($fileId);
        } catch (Throwable $e) {
            abort(502, $e->getMessage());
        }

        $disposition = $asAttachment ? 'attachment' : 'inline';

        return response($stream['body'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition.'; filename="'.$safeName.'"',
            'Content-Length' => (string) $stream['size'],
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    protected function findAuthorizedAttachment(string $fileId): ?array
    {
        $candidates = Letter::query()
            ->where('attachments', 'like', '%'.$fileId.'%')
            ->get(['id', 'attachments']);

        foreach ($candidates as $letter) {
            foreach ((array) ($letter->attachments ?? []) as $att) {
                if (($att['telegram_file_id'] ?? null) === $fileId) {
                    return $att;
                }
            }
        }

        return null;
    }
}
