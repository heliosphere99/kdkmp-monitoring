<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpFoundation\Response;

class HandleModalAjaxResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->header('X-Kdkmp-Modal-Ajax') !== '1') {
            return $response;
        }

        if (! ($response instanceof RedirectResponse)) {
            return $response;
        }

        $session = $request->hasSession() ? $request->session() : null;
        if (! $session) {
            return response()->json([
                'ok' => true,
                'redirect' => $response->getTargetUrl(),
            ]);
        }

        $errorBag = $session->get('errors');
        $validationMessages = [];
        if ($errorBag instanceof ViewErrorBag) {
            foreach ($errorBag->getMessages() as $field => $msgs) {
                $validationMessages[$field] = array_values((array) $msgs);
            }
        }

        $hasSuccess = $session->has('success');
        $flashError = $session->get('error');
        $flashWarning = $session->get('warning');

        if (! empty($validationMessages) || $flashError || ($flashWarning && ! $hasSuccess)) {
            $allMessages = [];
            foreach ($validationMessages as $msgs) {
                foreach ($msgs as $m) {
                    $allMessages[] = $m;
                }
            }
            if ($flashError) {
                $allMessages[] = (string) $flashError;
            }
            if ($flashWarning) {
                $allMessages[] = (string) $flashWarning;
            }

            // Bersihkan flash error dari sesi agar tidak muncul ganda saat reload berikutnya
            $session->forget(['errors', 'error', 'warning']);

            $primary = $allMessages[0] ?? 'Terjadi kesalahan validasi.';

            return response()->json([
                'ok' => false,
                'message' => $primary,
                'errors' => ! empty($validationMessages)
                    ? $validationMessages
                    : ['_general' => [$primary]],
            ], 422);
        }

        if ($request->header('X-Kdkmp-Modal-Partial') === '1') {
            $successMsg = $session->get('success');
            $warningMsg = $session->get('warning');
            $session->forget(['success', 'warning']);

            return response()->json([
                'ok' => true,
                'partial_refresh' => true,
                'level' => ($warningMsg && ! $successMsg) ? 'warning' : 'success',
                'message' => (string) ($successMsg ?: $warningMsg ?: 'Data berhasil disimpan.'),
            ]);
        }

        return response()->json([
            'ok' => true,
            'redirect' => $response->getTargetUrl(),
        ]);
    }
}
