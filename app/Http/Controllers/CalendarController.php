<?php

namespace App\Http\Controllers;

use App\Models\OperationalAgenda;
use App\Services\OperationalCalendarService;
use Illuminate\Http\Request;

class CalendarController extends Controller
{
    public function __construct(private readonly OperationalCalendarService $calendar) {}

    public function index(Request $request)
    {
        $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
        $month = trim((string) $request->query('month', now($tz)->format('Y-m')));
        $initialPayload = $this->calendar->buildMonthPayload($month, auth()->check());
        $categories = OperationalAgenda::CATEGORIES;
        $canManageAgenda = $request->user()->isManager()
            || $request->user()->role_jabatan === 'Asisten Manajer'
            || kdkmp_can('kalender', 'can_create');

        return view('kalender.index', compact(
            'initialPayload',
            'categories',
            'canManageAgenda',
            'tz'
        ));
    }

    public function events(Request $request)
    {
        $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
        $month = trim((string) $request->query('month', now($tz)->format('Y-m')));
        $payload = $this->calendar->buildMonthPayload($month, auth()->check());

        return response()->json([
            'ok' => true,
            'data' => $payload,
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeAgendaWrite($request, 'can_create');
        $validated = $this->validateAgenda($request);

        $agenda = OperationalAgenda::create([
            ...$validated,
            'is_closed_operational' => $request->boolean('is_closed_operational'),
            'created_by' => $request->user()?->id,
        ]);

        \App\Services\ActivityLogger::log('AGENDA_KALENDER', 'Kalender', "Menambah agenda kalender: {$agenda->title}", $request->user(), $request);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => "Agenda \"{$agenda->title}\" berhasil ditambahkan.",
                'agenda' => $agenda,
            ], 201);
        }

        return back()->with('success', "Agenda \"{$agenda->title}\" berhasil ditambahkan.");
    }

    public function update(Request $request, OperationalAgenda $agenda)
    {
        $this->authorizeAgendaWrite($request, 'can_edit');
        $validated = $this->validateAgenda($request);

        $agenda->update([
            ...$validated,
            'is_closed_operational' => $request->boolean('is_closed_operational'),
        ]);

        \App\Services\ActivityLogger::log('AGENDA_KALENDER', 'Kalender', "Memperbarui agenda kalender: {$agenda->title}", $request->user(), $request);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => "Agenda \"{$agenda->title}\" berhasil diperbarui.",
                'agenda' => $agenda->fresh(),
            ]);
        }

        return back()->with('success', "Agenda \"{$agenda->title}\" berhasil diperbarui.");
    }

    public function destroy(Request $request, OperationalAgenda $agenda)
    {
        $this->authorizeAgendaWrite($request, 'can_delete');
        $title = $agenda->title;
        $agenda->delete();

        \App\Services\ActivityLogger::log('AGENDA_KALENDER', 'Kalender', "Menghapus agenda kalender: {$title}", $request->user(), $request);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => "Agenda \"{$title}\" berhasil dihapus.",
            ]);
        }

        return back()->with('success', "Agenda \"{$title}\" berhasil dihapus.");
    }

    private function validateAgenda(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'category' => ['required', 'in:libur,dropping,rapat_kunjungan,stock_opname,pelaporan_keuangan,lainnya'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'is_closed_operational' => ['nullable', 'boolean'],
            'location' => ['nullable', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
        ], [
            'title.required' => 'Judul agenda wajib diisi.',
            'start_date.required' => 'Tanggal mulai wajib diisi.',
            'end_date.after_or_equal' => 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai.',
            'start_time.date_format' => 'Format jam mulai harus HH:MM (misal 08:30).',
            'end_time.date_format' => 'Format jam selesai harus HH:MM (misal 15:00).',
        ]);
    }

    private function authorizeAgendaWrite(Request $request, string $ability): void
    {
        $user = $request->user();
        $allowed = $user && (
            $user->isManager()
            || ($user->role_jabatan === 'Asisten Manajer' && $ability !== 'can_delete')
            || kdkmp_can('kalender', $ability)
        );
        abort_unless($allowed, 403, 'Hanya Manajer / Admin yang dapat mengelola agenda operasional.');
    }
}
