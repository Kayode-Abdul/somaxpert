<?php

namespace App\Http\Controllers;

use App\Models\DiagnosticStudy;
use App\Models\DiagnosticStudyFile;
use App\Services\FileEncryptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DiagnosticStudyFileController extends Controller
{
    public function store(Request $request, DiagnosticStudy $diagnosticStudy)
    {
        $user = auth()->user();
        if (
            !$user->hasPermission('studies.acquire')
            && !$user->hasPermission('studies.report')
            && !$user->hasPermission('results.enter')
            && !$user->hasPermission('instruments.inbox')
        ) {
            abort(403);
        }

        $validated = $request->validate([
            'file' => [
                'required',
                'file',
                'max:51200', // 50MB
                function (string $attribute, mixed $value, \Closure $fail) {
                    if (!$value instanceof \Illuminate\Http\UploadedFile) {
                        return;
                    }
                    $ext = strtolower($value->getClientOriginalExtension());
                    $allowedExt = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'pdf', 'dcm', 'dicom', 'txt', 'csv'];
                    $blockedMimes = ['text/html', 'application/xhtml+xml', 'image/svg+xml', 'application/javascript', 'text/javascript', 'application/x-php', 'text/x-php'];
                    $mime = strtolower((string) ($value->getMimeType() ?: ''));

                    if (!in_array($ext, $allowedExt, true) || in_array($mime, $blockedMimes, true)) {
                        $fail('Unsupported study attachment type. Allowed: JPEG, PNG, GIF, WebP, BMP, PDF, DICOM, TXT, or CSV.');
                    }
                },
            ],
            'file_type' => 'nullable|in:image,ecg,dicom,pdf,other',
        ]);

        $upload = $validated['file'];
        $mime = $upload->getMimeType() ?: 'application/octet-stream';
        $fileType = $validated['file_type'] ?? $this->inferType($mime, $upload->getClientOriginalExtension());

        $dir = 'diagnostic_studies/lab_' . ($diagnosticStudy->lab_id ?: $user->lab_id) . '/' . $diagnosticStudy->id;
        $path = $upload->store($dir, 'public');
        FileEncryptionService::encryptStoredFile($path, 'public');

        DiagnosticStudyFile::create([
            'lab_id' => $diagnosticStudy->lab_id ?: $user->lab_id,
            'diagnostic_study_id' => $diagnosticStudy->id,
            'file_type' => $fileType,
            'original_name' => $upload->getClientOriginalName(),
            'disk_path' => $path,
            'mime_type' => $mime,
            'size_bytes' => $upload->getSize(),
            'uploaded_by' => $user->id,
        ]);

        if (in_array($diagnosticStudy->status, ['scheduled', 'arrived'], true)) {
            $diagnosticStudy->update([
                'status' => 'acquired',
                'acquired_at' => $diagnosticStudy->acquired_at ?: now(),
            ]);
        }

        return redirect()
            ->route('diagnostic-studies.show', $diagnosticStudy)
            ->with('success', 'File attached to study.');
    }

    /**
     * Authenticated inline/stream view for the study media viewer.
     */
    public function view(DiagnosticStudy $diagnosticStudy, DiagnosticStudyFile $file)
    {
        $user = auth()->user();
        if (
            !$user->hasPermission('studies.view')
            && !$user->hasPermission('orders.view')
            && !$user->hasPermission('results.enter')
            && !$user->hasPermission('studies.report')
        ) {
            abort(403);
        }

        return $this->streamFile($diagnosticStudy, $file, false);
    }

    /**
     * Authenticated download (attachment disposition).
     */
    public function download(DiagnosticStudy $diagnosticStudy, DiagnosticStudyFile $file)
    {
        $user = auth()->user();
        if (
            !$user->hasPermission('studies.view')
            && !$user->hasPermission('orders.view')
            && !$user->hasPermission('results.enter')
        ) {
            abort(403);
        }

        return $this->streamFile($diagnosticStudy, $file, true);
    }

    /**
     * Public share-token gated stream (referrer portal).
     */
    public function sharedView(string $token, DiagnosticStudyFile $file)
    {
        $study = DiagnosticStudy::where('share_token', $token)->firstOrFail();

        if (!$study->share_expires_at || $study->share_expires_at->isPast()) {
            abort(410, 'This share link has expired.');
        }

        return $this->streamFile($study, $file, false);
    }

    public function destroy(DiagnosticStudy $diagnosticStudy, DiagnosticStudyFile $file)
    {
        $user = auth()->user();
        if (
            !$user->hasPermission('studies.report')
            && !$user->hasPermission('results.amend')
        ) {
            abort(403);
        }

        if ($file->diagnostic_study_id !== $diagnosticStudy->id) {
            abort(404);
        }

        if ($file->disk_path && Storage::disk('public')->exists($file->disk_path)) {
            Storage::disk('public')->delete($file->disk_path);
        }

        $file->delete();

        return redirect()
            ->route('diagnostic-studies.show', $diagnosticStudy)
            ->with('success', 'File removed.');
    }

    protected function streamFile(DiagnosticStudy $diagnosticStudy, DiagnosticStudyFile $file, bool $download): StreamedResponse
    {
        if ((int) $file->diagnostic_study_id !== (int) $diagnosticStudy->id) {
            abort(404);
        }

        if (!$file->disk_path || !Storage::disk('public')->exists($file->disk_path)) {
            abort(404, 'File not found.');
        }

        $absolute = Storage::disk('public')->path($file->disk_path);
        $contents = FileEncryptionService::getDecryptedContents($absolute);
        if ($contents === '' || $contents === null) {
            abort(404, 'File unreadable.');
        }

        $detectedMime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents) ?: null;
        $mime = strtolower($detectedMime ?: ($file->mime_type ?: 'application/octet-stream'));
        $safeInlineMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp', 'application/pdf'];
        $allowInline = !$download && in_array($mime, $safeInlineMimes, true);

        $name = preg_replace('/["\r\n\\\\]/', '_', (string) ($file->original_name ?: basename($file->disk_path)));
        $disposition = ($allowInline ? 'inline' : 'attachment') . '; filename="' . $name . '"';

        return response()->stream(function () use ($contents) {
            echo $contents;
        }, 200, [
            'Content-Type' => $allowInline ? $mime : 'application/octet-stream',
            'Content-Length' => (string) strlen($contents),
            'Content-Disposition' => $disposition,
            'Cache-Control' => 'private, max-age=60',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    protected function inferType(string $mime, string $extension): string
    {
        $extension = strtolower($extension);
        if (str_starts_with($mime, 'image/')) {
            return 'image';
        }
        if ($mime === 'application/pdf' || $extension === 'pdf') {
            return 'pdf';
        }
        if (in_array($extension, ['dcm', 'dicom'], true) || str_contains($mime, 'dicom')) {
            return 'dicom';
        }
        if (in_array($extension, ['ecg', 'xml', 'hl7'], true)) {
            return 'ecg';
        }

        return 'other';
    }
}
