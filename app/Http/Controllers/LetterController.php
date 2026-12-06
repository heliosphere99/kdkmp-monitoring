<?php

namespace App\Http\Controllers;

use App\Exports\LetterAgendaExport;
use App\Http\Requests\StoreLetterRequest;
use App\Models\Employee;
use App\Models\Letter;
use App\Models\User;
use App\Services\DynamicConfigService;
use App\Services\HybridMediaService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Throwable;

class LetterController extends Controller
{
    public function index(Request $request, HybridMediaService $mediaService)
    {
        $tab = $request->input('tab', 'masuk') === 'keluar' ? 'keluar' : 'masuk';
        $filters = $this->extractFilters($request, $tab);

        $perPage = (int) $request->input('per_page', 10);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 10;
        }

        $letters = $this->buildFilteredQuery($tab, $filters, $request)
            ->paginate($perPage)
            ->withQueryString();

        $counts = [
            'masuk' => Letter::where('type', 'masuk')->count(),
            'keluar' => Letter::where('type', 'keluar')->count(),
            'perlu_tindak_lanjut' => Letter::where('type', 'masuk')
                ->where('follow_up_status', 'Perlu Tindak Lanjut')
                ->count(),
        ];

        $telegramConfigured = $mediaService->isTelegramConfigured();
        $nextAgendaMasuk = Letter::generateNextAgendaNumber('masuk');
        $nextAgendaKeluar = Letter::generateNextAgendaNumber('keluar');

        return view('surat.index', compact(
            'tab',
            'filters',
            'letters',
            'perPage',
            'counts',
            'telegramConfigured',
            'nextAgendaMasuk',
            'nextAgendaKeluar'
        ));
    }

    public function store(StoreLetterRequest $request, HybridMediaService $mediaService)
    {
        $type = $request->input('type') === 'keluar' ? 'keluar' : 'masuk';
        $agendaNumber = Letter::generateNextAgendaNumber($type, $request->input('letter_date'));

        $attachments = [];
        $files = $request->file('pdf_files', []);
        if (! empty($files)) {
            try {
                $caption = $this->buildTelegramCaption(
                    $type,
                    $agendaNumber,
                    $request->input('letter_number'),
                    $request->input('letter_date'),
                    $request->input('sender_or_recipient'),
                    $request->input('subject')
                );
                foreach ($files as $file) {
                    if ($file instanceof UploadedFile) {
                        $attachments[] = $mediaService->uploadDocumentDirectToTelegram($file, $caption);
                    }
                }
            } catch (Throwable $e) {
                return back()->withInput()->withErrors(['pdf_files' => $e->getMessage()]);
            }
        }

        Letter::create([
            'type' => $type,
            'agenda_number' => $agendaNumber,
            'letter_number' => trim((string) $request->input('letter_number')),
            'letter_date' => $request->input('letter_date'),
            'received_or_sent_date' => $request->input('received_or_sent_date') ?: null,
            'sender_or_recipient' => trim((string) $request->input('sender_or_recipient')),
            'subject' => trim((string) $request->input('subject')),
            'category' => $request->input('category'),
            'follow_up_status' => $type === 'masuk'
                ? ($request->input('follow_up_status') ?: 'Perlu Tindak Lanjut')
                : null,
            'disposition_notes' => trim((string) $request->input('disposition_notes', '')) ?: null,
            'attachments' => $attachments,
            'created_by' => $request->user()->id,
        ]);

        return redirect()
            ->route('surat.index', ['tab' => $type])
            ->with('success', ($type === 'masuk' ? 'Surat Masuk' : 'Surat Keluar')." ({$agendaNumber}) berhasil diarsipkan.");
    }

    public function update(StoreLetterRequest $request, Letter $letter, HybridMediaService $mediaService)
    {
        $type = $letter->type;
        $keptIds = array_map('strval', (array) $request->input('existing_attachments', []));
        $attachments = [];

        foreach ((array) ($letter->attachments ?? []) as $att) {
            if (in_array((string) ($att['telegram_file_id'] ?? ''), $keptIds, true)) {
                $attachments[] = $att;
            }
        }

        $newFiles = $request->file('pdf_files', []);
        if (! empty($newFiles)) {
            try {
                $caption = $this->buildTelegramCaption(
                    $type,
                    $letter->agenda_number,
                    $request->input('letter_number'),
                    $request->input('letter_date'),
                    $request->input('sender_or_recipient'),
                    $request->input('subject')
                );
                foreach ($newFiles as $file) {
                    if ($file instanceof UploadedFile && count($attachments) < 2) {
                        $attachments[] = $mediaService->uploadDocumentDirectToTelegram($file, $caption);
                    }
                }
            } catch (Throwable $e) {
                return back()->withInput()->withErrors(['pdf_files' => $e->getMessage()]);
            }
        }

        $letter->update([
            'letter_number' => trim((string) $request->input('letter_number')),
            'letter_date' => $request->input('letter_date'),
            'received_or_sent_date' => $request->input('received_or_sent_date') ?: null,
            'sender_or_recipient' => trim((string) $request->input('sender_or_recipient')),
            'subject' => trim((string) $request->input('subject')),
            'category' => $request->input('category'),
            'follow_up_status' => $type === 'masuk'
                ? ($request->input('follow_up_status') ?: 'Perlu Tindak Lanjut')
                : null,
            'disposition_notes' => trim((string) $request->input('disposition_notes', '')) ?: null,
            'attachments' => $attachments,
        ]);

        return redirect()
            ->route('surat.index', ['tab' => $type])
            ->with('success', "Arsip surat {$letter->agenda_number} berhasil diperbarui.");
    }

    public function destroy(Letter $letter)
    {
        $type = $letter->type;
        $agenda = $letter->agenda_number;
        $letter->delete();

        return redirect()
            ->route('surat.index', ['tab' => $type])
            ->with('success', "Arsip surat {$agenda} berhasil dihapus.");
    }

    public function printA4(Request $request, DynamicConfigService $configService)
    {
        $tab = $request->input('tab', 'masuk') === 'keluar' ? 'keluar' : 'masuk';
        $filters = $this->extractFilters($request, $tab);
        $letters = $this->buildFilteredQuery($tab, $filters, $request)->get();
        $printedAt = now((string) kdkmp_setting('timezone', 'Asia/Jakarta'))->format('d/m/Y H:i').' WIB';
        $managerName = $this->resolveManagerName();

        return view('surat.print', array_merge($configService->kopSuratWebData(), compact(
            'tab',
            'filters',
            'letters',
            'printedAt',
            'managerName'
        )));
    }

    public function exportExcel(Request $request)
    {
        $tab = $request->input('tab', 'masuk') === 'keluar' ? 'keluar' : 'masuk';
        $filters = $this->extractFilters($request, $tab);
        $letters = $this->buildFilteredQuery($tab, $filters, $request)->get();
        $printedAt = now((string) kdkmp_setting('timezone', 'Asia/Jakarta'))->format('d/m/Y H:i').' WIB';

        $parts = [];
        if ($filters['start_date'] || $filters['end_date']) {
            $parts[] = ($filters['start_date'] ?: '...').' s/d '.($filters['end_date'] ?: '...');
        }
        if ($filters['category'] !== '') {
            $parts[] = 'Kategori: '.$filters['category'];
        }
        if ($tab === 'masuk' && $filters['follow_up_status'] !== '') {
            $parts[] = 'Status: '.$filters['follow_up_status'];
        }
        if ($filters['q'] !== '') {
            $parts[] = 'Cari: '.$filters['q'];
        }
        $summary = empty($parts) ? 'Semua Periode' : implode(' | ', $parts);
        $slug = $tab === 'keluar' ? 'Surat-Keluar' : 'Surat-Masuk';
        $filename = "Buku-Agenda-{$slug}-".now((string) kdkmp_setting('timezone', 'Asia/Jakarta'))->format('Ymd-His').'.xlsx';

        return (new LetterAgendaExport($letters, $tab, $summary, $printedAt))->download($filename);
    }

    protected function extractFilters(Request $request, string $tab): array
    {
        return [
            'q' => trim((string) $request->input('q', '')),
            'start_date' => trim((string) $request->input('start_date', '')),
            'end_date' => trim((string) $request->input('end_date', '')),
            'category' => trim((string) $request->input('category', '')),
            'follow_up_status' => $tab === 'masuk' ? trim((string) $request->input('follow_up_status', '')) : '',
        ];
    }

    protected function buildFilteredQuery(string $tab, array $filters, Request $request): Builder
    {
        $query = Letter::query()
            ->with('creator')
            ->where('type', $tab);

        if ($filters['q'] !== '') {
            $q = $filters['q'];
            $query->where(function ($sub) use ($q) {
                $sub->where('letter_number', 'like', "%{$q}%")
                    ->orWhere('agenda_number', 'like', "%{$q}%")
                    ->orWhere('subject', 'like', "%{$q}%")
                    ->orWhere('sender_or_recipient', 'like', "%{$q}%");
            });
        }

        if ($filters['start_date'] !== '') {
            $query->whereDate('letter_date', '>=', $filters['start_date']);
        }
        if ($filters['end_date'] !== '') {
            $query->whereDate('letter_date', '<=', $filters['end_date']);
        }
        if ($filters['category'] !== '') {
            $query->where('category', $filters['category']);
        }
        if ($tab === 'masuk' && $filters['follow_up_status'] !== '') {
            $query->where('follow_up_status', $filters['follow_up_status']);
        }

        $allowedSorts = [
            'agenda_number',
            'letter_number',
            'letter_date',
            'received_or_sent_date',
            'sender_or_recipient',
            'category',
            'follow_up_status',
            'created_at',
        ];
        $sort = (string) $request->input('sort', 'letter_date');
        $dir = strtolower((string) $request->input('dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        if (! in_array($sort, $allowedSorts, true)) {
            $sort = 'letter_date';
        }

        return $query->orderBy($sort, $dir)->orderByDesc('id');
    }

    protected function buildTelegramCaption(
        string $type,
        string $agendaNumber,
        ?string $letterNumber,
        ?string $letterDate,
        ?string $senderOrRecipient,
        ?string $subject
    ): string {
        $jenisLabel = $type === 'keluar' ? 'SURAT KELUAR' : 'SURAT MASUK';
        $pihakLabel = $type === 'keluar' ? 'Tujuan' : 'Pengirim';

        return implode("\n", [
            "[{$jenisLabel}] {$agendaNumber}",
            "No. Surat: {$letterNumber}",
            "Tanggal: {$letterDate}",
            "{$pihakLabel}: {$senderOrRecipient}",
            "Perihal: {$subject}",
        ]);
    }

    protected function resolveManagerName(): ?string
    {
        $fromEmployee = Employee::query()
            ->where('jabatan', 'Manajer')
            ->where('is_active', true)
            ->orderBy('id')
            ->value('nama_lengkap')
            ?: Employee::query()
                ->where('jabatan', 'Manajer')
                ->orderBy('id')
                ->value('nama_lengkap');

        if (! empty($fromEmployee)) {
            return (string) $fromEmployee;
        }

        $fromUser = User::query()
            ->where('role_jabatan', 'Manajer')
            ->where('is_active', true)
            ->orderBy('id')
            ->value('name')
            ?: User::query()
                ->where('role_jabatan', 'Manajer')
                ->orderBy('id')
                ->value('name');

        return $fromUser ? (string) $fromUser : (kdkmp_setting('nama_ketua') ?: null);
    }
}
