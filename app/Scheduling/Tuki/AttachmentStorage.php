<?php

namespace App\Scheduling\Tuki;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;

class AttachmentStorage
{
    public const BUCKET = 'tuki-uploads';

    public static function backend(): string
    {
        return config('tuki.storage') === 'supabase' ? 'supabase' : 'local';
    }

    public static function databaseNow(): Carbon
    {
        // Supabase Cron compares timestamps in UTC. Docker preserves its existing disk records.
        return self::backend() === 'supabase' ? now('UTC') : now();
    }

    public function put(string $id, string $content): bool
    {
        if (self::backend() === 'local') {
            return Storage::disk('local')->put(Attachments::path($id), $content);
        }

        try {
            return $this->client()->withBody($this->encrypter()->encryptString($content), 'application/octet-stream')
                ->post(self::BUCKET.'/'.$id)->successful();
        } catch (ConnectionException) {
            return false;
        }
    }

    public function delete(string $id): bool
    {
        return $this->deleteMany([$id]);
    }

    public function deleteMany(array $ids): bool
    {
        if ($ids === []) {
            return true;
        }
        if (self::backend() === 'local') {
            return Storage::disk('local')->delete(array_map(Attachments::path(...), $ids));
        }

        try {
            return $this->client()->delete(self::BUCKET, ['prefixes' => $ids])->successful();
        } catch (ConnectionException) {
            return false;
        }
    }

    public function download(object $file)
    {
        $headers = ['Content-Type' => $file->media_type, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'];
        if (self::backend() === 'local') {
            $disk = Storage::disk('local');
            abort_unless($disk->exists(Attachments::path($file->id)), 404);

            return $disk->download(Attachments::path($file->id), $file->name, $headers);
        }

        $fallback = 'attachment.'.pathinfo($file->name, PATHINFO_EXTENSION);
        $headers['Content-Disposition'] = HeaderUtils::makeDisposition('attachment', $file->name, $fallback);

        return response($this->read($file), 200, $headers);
    }

    public function purgeOrphans(int $limit): void
    {
        // An interrupted database commit may leave the encrypted object without an attachment row.
        $orphans = DB::table('storage.objects')->where('bucket_id', self::BUCKET)->where('created_at', '<=', self::databaseNow()->subDays(7))
            ->whereNotExists(fn ($attachments) => $attachments->from(Attachments::TABLE)
                ->whereRaw('cast(scheduling.tuki_attachments.id as text) = storage.objects.name'))
            ->orderBy('created_at')->limit($limit)->pluck('name');
        $ids = $orphans->filter(fn (string $id) => Str::isUuid($id))->values()->all();
        abort_unless($this->deleteMany($ids), 503, 'Expired uploads could not be removed.');
    }

    public function withLocalPath(object $file, callable $read): array
    {
        if (self::backend() === 'local') {
            $path = Storage::disk('local')->path(Attachments::path($file->id));
            abort_unless(is_file($path) && filesize($path) === (int) $file->byte_size
                && @hash_file('sha256', $path) === $file->fingerprint, 404);

            return $read($path);
        }

        $content = $this->read($file);
        $path = tempnam(sys_get_temp_dir(), 'tuki-');
        abort_if($path === false, 503);
        try {
            abort_unless(file_put_contents($path, $content) === strlen($content), 503);

            return $read($path);
        } finally {
            unlink($path);
        }
    }

    private function read(object $file): string
    {
        try {
            $response = $this->client()->get('authenticated/'.self::BUCKET.'/'.$file->id);
            if (! $response->successful()) {
                $missing = $response->status() === 404 || (string) $response->json('statusCode') === '404';
                abort($missing ? 404 : 503, 'The attachment is unavailable.');
            }
            $content = $this->encrypter()->decryptString($response->body());
        } catch (ConnectionException|DecryptException) {
            abort(503, 'The attachment is temporarily unavailable.');
        }
        abort_unless(strlen($content) === (int) $file->byte_size && hash('sha256', $content) === $file->fingerprint, 503);

        return $content;
    }

    private function encrypter(): Encrypter
    {
        $key = base64_decode(config('tuki.attachment_key') ?? '', strict: true);
        abort_unless(is_string($key) && strlen($key) === 32, 503);

        return new Encrypter($key, 'AES-256-GCM');
    }

    private function client(): PendingRequest
    {
        $url = rtrim(config('scheduling.supabase_url') ?? '', '/');
        $key = config('tuki.storage_key');
        abort_unless(str_starts_with($url, 'https://') && is_string($key) && str_starts_with($key, 'sb_secret_'), 503);

        return Http::baseUrl($url.'/storage/v1/object')->withHeaders(['apikey' => $key])
            ->withoutRedirecting()->connectTimeout(3)->timeout(8);
    }
}
