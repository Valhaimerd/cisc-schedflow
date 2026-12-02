<?php

namespace App\Scheduling\Tuki;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class Attachments
{
    public const TABLE = 'scheduling.tuki_attachments';

    public const MAX_FILES = 4;

    public const MAX_KIB = 8192;

    public function __construct(private AttachmentStorage $storage) {}

    public static function maxKib(): int
    {
        return AttachmentStorage::backend() === 'supabase' ? 4096 : self::MAX_KIB;
    }

    public function upload(string $owner, string $term, string $chat, UploadedFile $file): array
    {
        $name = Str::limit(trim(preg_replace('/[\p{C}]/u', '', $file->getClientOriginalName()) ?? ''), 180, '');
        $type = match (strtolower(pathinfo($name, PATHINFO_EXTENSION))) {
            'pdf' => 'application/pdf',
            'txt' => 'text/plain',
            'csv' => 'text/csv',
            default => null,
        };
        $content = $file->get();
        $valid = $type === 'application/pdf' ? str_starts_with($content, '%PDF-')
            : ($type !== null && mb_check_encoding($content, 'UTF-8') && ! str_contains($content, "\0"));
        if (! $valid || $content === '') {
            throw ValidationException::withMessages(['file' => 'Choose a PDF, UTF-8 TXT or UTF-8 CSV file.']);
        }

        $id = (string) Str::uuid();
        $hash = hash('sha256', $content);
        $attemptedWrite = false;
        try {
            return DB::transaction(function () use ($id, $owner, $term, $chat, $name, $type, $content, $hash, &$attemptedWrite) {
                DB::table('scheduling.tuki_chats')->where(['id' => $chat, 'owner_id' => $owner, 'term_id' => $term])
                    ->lockForUpdate()->first() ?? abort(404);
                $staged = $this->scope($owner, $term, $chat)->whereNull('sent_request');
                $matching = (clone $staged)->where(['name' => $name, 'fingerprint' => $hash])->first();
                if ($matching) {
                    return self::metadata($matching);
                }
                abort_if($staged->count() >= self::MAX_FILES, 422, 'Remove an attachment before adding another. A chat draft can hold four files.');
                $file = ['id' => $id, 'owner_id' => $owner, 'term_id' => $term, 'chat_id' => $chat, 'name' => $name,
                    'media_type' => $type, 'byte_size' => strlen($content), 'fingerprint' => $hash,
                    'expires_at' => AttachmentStorage::databaseNow()->addDays(7), 'created_at' => AttachmentStorage::databaseNow(), 'storage_backend' => AttachmentStorage::backend()];
                $attemptedWrite = true;
                abort_unless($this->storage->put($id, $content), 503, 'The file could not be stored. Try again.');
                DB::table(self::TABLE)->insert($file);

                return self::metadata((object) $file);
            });
        } catch (Throwable $exception) {
            if ($attemptedWrite) {
                try {
                    $this->storage->delete($id);
                } catch (Throwable) {
                    // The hosted retention sweep also covers objects left behind by interrupted uploads.
                }
            }

            throw $exception;
        }
    }

    public function staged(string $owner, string $term, string $chat): array
    {
        return $this->scope($owner, $term, $chat)->whereNull('sent_request')->orderBy('created_at')->orderBy('id')
            ->get()->map(self::metadata(...))->all();
    }

    public function find(string $owner, string $term, string $chat, string $id): object
    {
        return $this->scope($owner, $term, $chat)->where('id', $id)->first() ?? abort(404);
    }

    public function available(string $owner, string $term, string $chat, array $ids): array
    {
        return $this->scope($owner, $term, $chat)->whereIn('id', $ids)->pluck('id')->flip()->all();
    }

    public function forSend(string $owner, string $term, string $chat, array $ids): array
    {
        $files = $this->scope($owner, $term, $chat)->whereIn('id', $ids)->whereNull('sent_request')->get()->keyBy('id');
        abort_unless($files->count() === count($ids), 404, 'An attachment is no longer staged for this chat.');

        return array_map(fn (string $id) => $files[$id], $ids);
    }

    /** The caller holds the chat lock and saves the reply in the same transaction. */
    public function consume(string $owner, string $term, string $chat, string $request, array $ids): array
    {
        $files = $this->forSend($owner, $term, $chat, $ids);
        $this->scope($owner, $term, $chat)->whereIn('id', $ids)->update(['sent_request' => $request]);

        return array_map(self::metadata(...), $files);
    }

    public function remove(string $owner, string $term, string $chat, string $id): void
    {
        DB::transaction(function () use ($owner, $term, $chat, $id) {
            DB::table('scheduling.tuki_chats')->where(['id' => $chat, 'owner_id' => $owner, 'term_id' => $term])
                ->lockForUpdate()->first() ?? abort(404);
            $this->find($owner, $term, $chat, $id);
            $this->erase($id);
        });
    }

    public function purge(): int
    {
        return DB::transaction(function () {
            $ids = DB::table(self::TABLE)->where('storage_backend', AttachmentStorage::backend())
                ->where('expires_at', '<=', AttachmentStorage::databaseNow())->orderBy('expires_at')->orderBy('id')->limit(100)
                ->lock('for update skip locked')->pluck('id')->all();
            abort_unless($this->storage->deleteMany($ids), 503, 'Expired uploads could not be removed.');

            return DB::table(self::TABLE)->whereIn('id', $ids)->delete();
        });
    }

    private function erase(string $id): void
    {
        abort_unless($this->storage->delete($id), 503, 'The attachment could not be removed. Try again.');
        DB::table(self::TABLE)->where('id', $id)->delete();
    }

    private function scope(string $owner, string $term, string $chat)
    {
        return DB::table(self::TABLE)->where(['owner_id' => $owner, 'term_id' => $term, 'chat_id' => $chat,
            'storage_backend' => AttachmentStorage::backend()])->where('expires_at', '>', AttachmentStorage::databaseNow());
    }

    public static function metadata(object $file): array
    {
        return ['id' => $file->id, 'name' => $file->name, 'type' => $file->media_type, 'size' => (int) $file->byte_size];
    }

    public static function path(string $id): string
    {
        return "tuki/attachments/$id";
    }
}
