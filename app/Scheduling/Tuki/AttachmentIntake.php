<?php

namespace App\Scheduling\Tuki;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AttachmentIntake
{
    public function __construct(private Attachments $attachments, private TextIntake $text, private PdfIntake $pdf) {}

    public function process(object $job, callable $onFile): array
    {
        $files = [];
        $caption = DB::table('scheduling.tuki_messages')->where(['chat_id' => $job->chat_id, 'request_id' => $job->request_id, 'role' => 'user'])->value('content');
        $purpose = FileRequest::purpose($caption ?? '');
        foreach (IntakeJobs::fileIds($job) as $id) {
            $file = $this->attachments->find($job->owner_id, $job->term_id, $job->chat_id, $id);
            $path = Storage::disk('local')->path(Attachments::path($id));
            abort_unless(is_file($path) && filesize($path) === (int) $file->byte_size
                && @hash_file('sha256', $path) === $file->fingerprint, 404);
            $files[] = ['attachment' => Attachments::metadata($file), 'fingerprint' => $file->fingerprint, 'purpose' => $purpose,
                'findings' => $this->findings($file, $path)];
            $onFile(count($files));
        }

        return compact('files');
    }

    private function findings(object $file, string $path): array
    {
        return match ($file->media_type) {
            'text/csv' => $this->text->csv($path) + ['extractorVersion' => TextIntake::VERSION],
            'text/plain' => $this->text->text($path) + ['extractorVersion' => TextIntake::VERSION],
            'application/pdf' => $this->cachedPdf($file) ?? $this->pdf->read($path),
            default => ['kind' => 'validated', 'bytes' => (int) $file->byte_size],
        };
    }

    private function cachedPdf(object $file): ?array
    {
        // Reuse recent owner-scoped findings for these exact bytes. The queue already expires its results.
        $jobs = DB::table(IntakeJobs::TABLE)->where(['owner_id' => $file->owner_id, 'status' => 'ready'])
            ->where('expires_at', '>', now())->orderByDesc('updated_at')->limit(8)->cursor();
        foreach ($jobs as $job) {
            foreach (json_decode($job->result, true, flags: JSON_THROW_ON_ERROR)['files'] ?? [] as $prior) {
                $findings = $prior['findings'] ?? [];
                if (($prior['fingerprint'] ?? null) === $file->fingerprint && ($findings['extractorVersion'] ?? null) === PdfIntake::VERSION) {
                    return $findings;
                }
            }
        }

        return null;
    }
}
