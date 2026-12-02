<?php

namespace App\Scheduling\Tuki;

use Illuminate\Support\Facades\File;
use LogicException;

final class Handbook
{
    private array $books = [];

    public function entries(string $book): array
    {
        if (isset($this->books[$book])) {
            return $this->books[$book];
        }
        if (! in_array($book, ['voice', 'capabilities', 'gecko-facts'], true)) {
            throw new LogicException('Unknown handbook.');
        }
        $entries = [];
        $id = null;
        $sources = [];
        foreach (File::lines(resource_path("scheduling/tuki/$book.md")) as $line) {
            $line = rtrim($line, "\r\n");
            if (preg_match('/^## ([a-z-]+)$/D', $line, $m)) {
                $id = $m[1];
                if (isset($entries[$id])) {
                    throw new LogicException("Duplicate handbook entry: $id");
                }
                $entries[$id] = [];
            } elseif ($id && preg_match('/^- (en|fil|mix) \| (.+)$/Du', $line, $m)) {
                if (isset($entries[$id][$m[1]])) {
                    throw new LogicException("Duplicate handbook translation: $id");
                }
                $entries[$id][$m[1]] = $m[2];
            } elseif ($id && preg_match('/^\[Source\]\((https:\/\/[^ )]+)\)$/D', $line, $m)) {
                $sources[$id] = $m[1];
            }
        }
        foreach ($entries as $id => $entry) {
            if (count($entry) !== 3 || ($book === 'gecko-facts' && empty($sources[$id]))) {
                throw new LogicException("Incomplete handbook entry: $id");
            }
        }

        return $this->books[$book] = $entries;
    }
}
