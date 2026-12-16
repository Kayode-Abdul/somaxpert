<?php

namespace App\Http\Controllers;

use App\Models\Instrument;
use App\Models\InstrumentStagingResult;
use App\Models\InstrumentTestMap;
use App\Models\Test;
use App\Services\InstrumentIngestService;
use App\Services\InstrumentPromoteService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class InstrumentInboxController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeView();

        $pending = InstrumentStagingResult::query()
            ->with(['instrument', 'test', 'testOrder.patient', 'message'])
            ->pending()
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        $instruments = Instrument::query()->orderBy('name')->with(['testMaps.test'])->get();
        $tests = Test::query()
            ->where('is_active', true)
            ->whereNull('parent_id')
            ->orderBy('test_name')
            ->get(['id', 'test_name', 'test_code']);

        return Inertia::render('Instruments/Inbox', [
            'pending' => $pending,
            'instruments' => $instruments,
            'tests' => $tests,
            'filters' => $request->only(['status']),
        ]);
    }

    public function updateInstrument(Request $request, Instrument $instrument)
    {
        $this->authorizeManage();
        $data = $request->validate([
            'protocol' => 'nullable|in:file,csv,astm,hl7',
            'watch_folder' => 'nullable|string|max:500',
            'processed_folder' => 'nullable|string|max:500',
            'auto_promote' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            'notes' => 'nullable|string|max:2000',
        ]);

        $instrument->update([
            'protocol' => $data['protocol'] ?? $instrument->protocol ?? 'file',
            'watch_folder' => $data['watch_folder'] ?? null,
            'processed_folder' => $data['processed_folder'] ?? null,
            'auto_promote' => $request->boolean('auto_promote'),
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $instrument->is_active,
            'notes' => $data['notes'] ?? $instrument->notes,
        ]);

        return redirect()->route('instruments.inbox')->with('success', 'Instrument updated.');
    }

    public function storeMap(Request $request)
    {
        $this->authorizeManage();
        $data = $request->validate([
            'instrument_id' => 'required|exists:instruments,id',
            'assay_code' => 'required|string|max:100',
            'test_id' => 'required|exists:tests,id',
            'subtest_key' => 'nullable|string|max:100',
            'units_override' => 'nullable|string|max:50',
        ]);

        InstrumentTestMap::updateOrCreate(
            [
                'instrument_id' => $data['instrument_id'],
                'assay_code' => strtoupper(trim($data['assay_code'])),
                'subtest_key' => $data['subtest_key'] ?: null,
            ],
            [
                'test_id' => $data['test_id'],
                'units_override' => $data['units_override'] ?? null,
                'is_active' => true,
                'lab_id' => Auth::user()->lab_id,
            ]
        );

        return redirect()->route('instruments.inbox')->with('success', 'Assay map saved.');
    }

    public function destroyMap(InstrumentTestMap $map)
    {
        $this->authorizeManage();
        $map->delete();
        return redirect()->route('instruments.inbox')->with('success', 'Assay map removed.');
    }

    public function upload(Request $request, InstrumentIngestService $ingest)
    {
        $this->authorizeEnter();
        $data = $request->validate([
            'instrument_id' => 'nullable|exists:instruments,id',
            'file' => 'required|file|max:5120',
        ]);

        $instrument = !empty($data['instrument_id'])
            ? Instrument::find($data['instrument_id'])
            : null;

        $file = $request->file('file');
        $payload = file_get_contents($file->getRealPath());

        $message = $ingest->ingest(
            (string) $payload,
            $instrument,
            $file->getClientOriginalName(),
            'upload'
        );

        return redirect()->route('instruments.inbox')->with(
            $message->status === 'error' ? 'error' : 'success',
            $message->status === 'error'
                ? ($message->error_message ?: 'Ingest failed.')
                : "Parsed {$message->parsed_count} result(s) into the inbox."
        );
    }

    public function promote(Request $request, InstrumentStagingResult $staging, InstrumentPromoteService $promote)
    {
        $this->authorizeEnter();
        $data = $request->validate([
            'amend_reason' => 'nullable|string|max:2000',
        ]);

        $promote->promote($staging, true, $data['amend_reason'] ?? null);

        return redirect()->route('instruments.inbox')->with('success', 'Result promoted to the patient order.');
    }

    public function reject(Request $request, InstrumentStagingResult $staging, InstrumentPromoteService $promote)
    {
        $this->authorizeEnter();
        $data = $request->validate([
            'reject_reason' => 'nullable|string|max:2000',
        ]);
        $promote->reject($staging, $data['reject_reason'] ?? null);

        return redirect()->route('instruments.inbox')->with('success', 'Staging result rejected.');
    }

    public function scanFolders(Request $request, InstrumentIngestService $ingest)
    {
        $this->authorizeEnter();

        $instruments = Instrument::query()
            ->where('is_active', true)
            ->whereNotNull('watch_folder')
            ->where('watch_folder', '!=', '')
            ->get();

        $imported = 0;
        foreach ($instruments as $instrument) {
            $folder = $instrument->watch_folder;
            if (!is_dir($folder)) {
                continue;
            }
            $processed = $instrument->processed_folder ?: rtrim($folder, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'processed';
            if (!is_dir($processed)) {
                @mkdir($processed, 0775, true);
            }

            foreach (glob(rtrim($folder, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . '*.*') ?: [] as $path) {
                if (!is_file($path)) {
                    continue;
                }
                $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                if (!in_array($ext, ['csv', 'txt', 'astm', 'hl7', 'dat', 'lis'], true)) {
                    continue;
                }
                $payload = @file_get_contents($path);
                if ($payload === false || trim($payload) === '') {
                    continue;
                }
                $ingest->ingest($payload, $instrument, basename($path), 'watch');
                $dest = rtrim($processed, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . basename($path);
                @rename($path, $dest);
                $imported++;
            }
        }

        return redirect()->route('instruments.inbox')->with(
            'success',
            $imported ? "Imported {$imported} file(s) from watch folders." : 'No new files found in watch folders.'
        );
    }

    /**
     * Desktop watcher config (localhost + token).
     */
    public function watchConfig()
    {
        $instruments = Instrument::query()
            ->where('is_active', true)
            ->whereNotNull('watch_folder')
            ->where('watch_folder', '!=', '')
            ->get(['id', 'name', 'protocol', 'watch_folder', 'processed_folder', 'auto_promote']);

        return response()->json([
            'instruments' => $instruments,
            'poll_seconds' => 15,
        ]);
    }

    /**
     * Desktop ingest endpoint.
     */
    public function desktopIngest(Request $request, InstrumentIngestService $ingest)
    {
        $data = $request->validate([
            'instrument_id' => 'required|exists:instruments,id',
            'filename' => 'nullable|string|max:255',
            'payload' => 'required|string',
        ]);

        $instrument = Instrument::findOrFail($data['instrument_id']);

        try {
            $message = $ingest->ingest(
                $data['payload'],
                $instrument,
                $data['filename'] ?? null,
                'desktop',
                $instrument->lab_id
            );
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'error' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'message_id' => $message->id,
            'status' => $message->status,
            'parsed_count' => $message->parsed_count,
            'error' => $message->error_message,
        ]);
    }

    protected function authorizeView(): void
    {
        $user = Auth::user();
        if (!$user || !(
            $user->hasPermission('instruments.inbox')
            || $user->hasPermission('results.enter')
            || $user->hasPermission('qc.manage')
        )) {
            abort(403);
        }
    }

    protected function authorizeEnter(): void
    {
        $user = Auth::user();
        if (!$user || !(
            $user->hasPermission('instruments.inbox')
            || $user->hasPermission('results.enter')
        )) {
            abort(403);
        }
    }

    protected function authorizeManage(): void
    {
        $user = Auth::user();
        if (!$user || !(
            $user->hasPermission('instruments.manage')
            || $user->hasPermission('qc.manage')
        )) {
            abort(403);
        }
    }
}
